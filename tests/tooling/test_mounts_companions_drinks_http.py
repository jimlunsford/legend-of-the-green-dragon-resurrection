"""The editors for mounts, companions and drinks over HTTP, as whoever may open them uses them (maintenance task 81; docs/UI-DESIGN-SPEC.md, "Mounts" and
the sections after it).

- The lists by kind, what each row says, and each press under "More": what it did to the row, to the staff member and to every purse.
- One of them, in lines that open: its page, and a save that writes the boxes that hold something else than what is stored, and nothing more, not even
  in the one text that a mount's buff or a companion's abilities are stored as.
- The modules' settings for one of them, which stand in its page: saved with the row, or neither; changed, turned off, uninstalled and declared anew
  meanwhile; and the drinks', which nobody could change until this task, with what a player then sees at the dwarves' bar, the capital's and the inn.
- Every refusal: what was typed is kept, or the small page with the way back.
- Who may open and press what: staff with each flag alone, and a player with the drinks' own preference, in the player's frame.

The fixtures are test_modules_and_mail_http.py's, and the ways through a page test_world_editors_http.py's: a server on a symlinked copy of the tree,
staff members, a pinned clock. The tables are compared with what they were when a test ends, and put back. A module of this file's stands for a host's:
it declares settings of every type for all three, and keeps what the editors' hooks were asked with.
"""
import html
import json
import re
import threading
import unittest
from concurrent.futures import ThreadPoolExecutor

import test_modules_and_mail_http as staff
import test_world_editors_http as world
from test_account_mail_http import text
from test_anonymous_sessions_http import Forms

ROOT = staff.ROOT
STAFF, OTHER = staff.STAFF, staff.OTHER
RIDER, OWNER, SECOND, HOSTESS, GUEST = 'EditorsRider', 'EditorsOwner', 'EditorsSecond', 'EditorsHostess', 'EditorsGuest'
TABLES = {'mounts': 'mountid', 'companions': 'companionid', 'drinks': 'drinkid'}
NAMES = {'mounts': 'mountname', 'companions': 'name', 'drinks': 'name'}
DRINKS = 'runmodule.php?module=drinks&act=editor&admin=true'
LISTS = {'mounts': 'mounts.php', 'companions': 'companions.php', 'drinks': DRINKS}
TITLES = {'mounts': 'Mounts', 'companions': 'Companions', 'drinks': 'Drinks'}
NEW = {'mounts': 'A New Mount', 'companions': 'A New Companion', 'drinks': 'A New Drink'}
SAVES = {'mounts': 'Save the Mount', 'companions': 'Save the Companion', 'drinks': 'Save the Drink'}
YET = {'mounts': "It isn't for sale yet.", 'companions': "It isn't for hire yet.", 'drinks': "It isn't on tap yet."}
ACTIVE = {'mounts': 'mountactive', 'companions': 'companionactive', 'drinks': 'active'}
MODULES = ('cities', 'darkhorse', 'drinks', 'goldmine', 'racedwarf', 'raceelf', 'racehuman', 'racetroll')
LOOK, NOTHING, MEANWHILE, SAME = world.LOOK, world.NOTHING, world.MEANWHILE, world.SAME
EXPIRED, TAKEN, BUTTONS, GONE, ADDRESS, WRONG = world.EXPIRED, world.TAKEN, world.BUTTONS, world.GONE, world.ADDRESS, world.WRONG
CHOOSE = 'Choose from what stands here.'
WHOLE = 'Use a whole number, 0 or more, with no commas.'
NUMBER = 'Use a number, such as 2 or 1.25, with no commas.'
FORMULA = '(<attack>?(1+((1+floor(<level>/5))/<attack>)):0)'
BUFF = ['name', 'roundmsg', 'wearoff', 'effectmsg', 'effectnodmgmsg', 'effectfailmsg', 'rounds', 'atkmod', 'defmod', 'invulnerable', 'regen', 'minioncount', 'minbadguydamage', 'maxbadguydamage',
        'mingoodguydamage', 'maxgoodguydamage', 'lifetap', 'damageshield', 'badguydmgmod', 'badguyatkmod', 'badguydefmod']
LONG = 'W' * 120
MARKUP = '<b onclick="x">`$Red`0 & "blue"</b>'
HOST = 'resurrectionhostfixture'
CODE = """<?php
function NAME_getmoduleinfo(){
	$sets=['Host Fixture,title','What a host asks,note','sure'=>'Is it sure?,bool|1','many'=>'How many,int,2,9|4','part'=>'What part,floatrange,0,1,0.1|0.5','sort'=>'Which sort,enum,a,First,b,Second & last|b',
		'Its words,title','word'=>array('What %s says,string,20|Hello','it'),'more.words'=>'More of `$them`0,textarea|','kept'=>'Never shown,viewonly|x'];
	if (getsetting('fixture_declares','')==='other') { unset($sets['many']); $sets['late']='What came late,int|3'; }
	if (getsetting('fixture_declares','')==='broken') $sets['bad']='No such type,nonsense|1';
	return ['name'=>'`$Host`0 <i>Fixture</i>','version'=>'1','author'=>'Tests','category'=>'Tests','prefs-mounts'=>$sets,'prefs-companions'=>$sets,'prefs-drinks'=>$sets];
}
function NAME_dohook($hook,$args){
	db_query('INSERT INTO ' . db_prefix('gamelog') . ' (message,category,filed,date,who) VALUES (?,?,0,NOW(),0)', true, [json_encode([$hook, $args]), 'fixturehook']);
	if ($hook==='mountfeatures') $args['features']['`$Shoes`0']='<i>four</i>';
	if ($hook==='alter-companion') $args['attack']+=100;
	return $args;
}
"""
# A mount's owners are a list in its row: the end of that one is no row's.
ROW = re.compile(r"<li class='rz-srow rz-srow-in'>(.*?)</li>(?=<li class='rz-srow|</ul>(?!<p>|</div>))", re.S)


def u(value):
    return html.unescape(value or '')


def flat(value):
    return ' '.join(text(value).split())


def php(values):
    """A flat array as PHP serializes it."""
    def one(value):
        if isinstance(value, bool):
            return f'b:{int(value)};'
        return f'i:{value};' if isinstance(value, int) else f's:{len(value.encode())}:"{value}";'
    return f'a:{len(values)}:{{' + ''.join(one(key) + one(value) for key, value in values.items()) + '}'


def unphp(stored):
    """What php() made, in its order."""
    data, at, found = stored.encode(), stored.index('{') + 1, []
    while data[at:at + 1] != b'}':
        kind, end = chr(data[at]), data.index(b':', at + 2) if data[at:at + 1] == b's' else data.index(b';', at)
        if kind == 's':
            length = int(data[at + 2:end])
            found.append(data[end + 2:end + 2 + length].decode())
            at = end + 4 + length
        else:
            found.append(bool(int(data[at + 2:end])) if kind == 'b' else int(data[at + 2:end]))
            at = end + 1
    return dict(zip(found[::2], found[1::2]))


def listed(body):
    """A list's rows: name, its lines, its state and whether that is a good one, its address, "Edit"'s, the kind it stands under, "More"'s [(words, address)] and what else "More" says."""
    found, kind = [], ''
    for part in re.split(r"(?=<div class='rz-shead'>)", world.main(body)):
        heading = re.match(r"<div class='rz-shead'><h2>([^<]*)</h2>", part)
        kind = u(heading[1]) if heading else kind
        for inner in ROW.findall(part):
            words = re.search(r"\A<a class='rz-srow-text' href=\"([^\"]*)\"><b>([^<]*)</b>(.*?)</a>", inner, re.S)
            state = re.search(r" <span class='rz-state( rz-state-bad)?'>([^<]*)</span>", words[3])
            edit = re.search(r"<div class='rz-srow-acts'><a class=\"button\" href=\"([^\"]*)\" aria-label=\"Edit: ([^\"]*)\">Edit</a>", inner)
            more = re.search(r"<details class='rz-smore'><summary class='button' aria-label=\"More: ([^\"]*)\">More</summary><div>(.*)</div></details></div>\Z", inner, re.S)
            assert {u(words[2])} == {u(edit[2]), u(more[1])}, inner
            presses = re.findall(r'<form method="POST" action="([^"]*)">.*?<button type="submit" class="button( rz-button-danger)?" aria-label="([^"]*)">([^<]*)</button></form>', more[2], re.S)
            for _, danger, about, label in presses:
                assert about == f'{label}: {words[2]}' and bool(danger) == (label == 'Delete'), about
            rest = re.sub(r'<form .*?</form>', '', more[2], flags=re.S)
            found.append({'name': u(words[2]), 'lines': [u(line) for line in re.findall(r'<small>(.*?)</small>', re.sub(r" <span class='rz-state.*?</span>", '', words[3]))], 'state': u(state[2]), 'good': not state[1], 'at': u(words[1]),
                          'edit': u(edit[1]), 'kind': kind, 'more': [(label, u(address)) for address, _, _, label in presses], 'said': flat(re.sub(r'</(?:li|p)>', ' ', rest)), 'rest': rest})
    assert len(found) == world.main(body).count("<li class='rz-srow"), 'a row the pattern does not read'
    return found


def parts(body):
    """The form's lines that open, by their name: (open, what it holds, its id, what is in it)."""
    inner = re.search(r'<form method="POST" action="[^"]*" class="rz-seditor" novalidate>(.*?)</form>', world.main(body), re.S)[1]
    found = re.findall(r"<details class='rz-fold rz-sline' id=\"([^\"]*)\"( open)?><summary><b>([^<]*)</b>(?: <span>([^<]*)</span>)?</summary><div class='rz-sline-in'>(.*?)</div></details>", inner, re.S)
    assert len(found) == inner.count('<details') > 4, 'a line the pattern does not read'
    return {u(name): (bool(opened), u(said), ident, inside) for ident, opened, name, said, inside in found}


class MountsCompanionsDrinksHttpTests(staff.StaffPages, unittest.TestCase):
    at, whole, sent, saved = (world.WorldEditorsHttpTests.__dict__[name] for name in ('at', 'whole', 'sent', 'saved'))

    @classmethod
    def setUpClass(cls):
        cls.extra, cls.active, cls.full = None, [], {}
        super().setUpClass()
        try:
            for login, held in ((RIDER, cls.flags['SU_EDIT_MOUNTS']), (OWNER, 0), (SECOND, 0), (HOSTESS, 0), (GUEST, 0)):
                cls.accounts[login] = cls.make_account(login, held, race='Human', specialty='MP', location='Degolburg')
            cls.query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('drinks','canedit',?,'1')", [cls.accounts[HOSTESS]])
            extra = ROOT / 'modules' / (HOST + '.php')
            with extra.open('x') as out:
                out.write(CODE.replace('NAME', HOST))
            cls.extra = extra
            for hook in ('mountfeatures', 'stablelocs', 'camplocs', 'alter-companion'):
                cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,100,'')", [HOST, hook, HOST + '_dohook'])
            cls.active = cls.query('SELECT modulename,active FROM modules WHERE modulename IN (' + ','.join('?' * len(MODULES)) + ')', list(MODULES))
            cls.turn(*MODULES)
            cls.village = (cls.query("SELECT value FROM settings WHERE setting='villagename'") or [{'value': 'Degolburg'}])[0]['value']
            cls.dwarves = (cls.query("SELECT value FROM module_settings WHERE modulename='racedwarf' AND setting='villagename'") or [{'value': 'Qexelcrag'}])[0]['value']
            cls.fill()
            cls.shipped = {table: cls.table(table) for table in TABLES}
            cls.prefs = cls.settings()
            cls.lock = threading.Lock()
        except BaseException:
            cls.tearDownClass()
            raise

    @classmethod
    def cleanup(cls):
        try:
            if cls.extra is not None and cls.extra.exists():
                cls.extra.unlink()
            if cls.db is not None and cls.db.poll() is None:
                for table, ident in cls.full.items():
                    cls.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                    cls.query('DELETE FROM module_objprefs WHERE objtype=? AND objid=?', [table, ident])
                for row in cls.active:
                    cls.query('UPDATE modules SET active=? WHERE modulename=?', [row['active'], row['modulename']])
                for table in ('module_hooks', 'module_objprefs', 'modules'):
                    cls.query(f'DELETE FROM {table} WHERE modulename=?', [HOST])
                for login in (HOSTESS, GUEST, OWNER, SECOND, RIDER):
                    if login in cls.accounts:
                        cls.query('DELETE FROM module_userprefs WHERE userid=?', [cls.accounts[login]])
                cls.query("DELETE FROM settings WHERE setting='fixture_declares'")
                cls.query("DELETE FROM gamelog WHERE category='fixturehook'")
        finally:
            super().cleanup()

    @classmethod
    def fill(cls):
        """One of each with every box filled, and a setting of every module stored for it."""
        buff = {'name': "`$Beast's `^Fury`0", 'roundmsg': 'It <b>bites</b> {badguy}!', 'wearoff': 'It tires of {weapon}.', 'effectmsg': 'Hit for {damage}.', 'effectnodmgmsg': 'Missed.', 'effectfailmsg': 'Failed: 100%.', 'rounds': '15', 'atkmod': '1.3',
                'defmod': '0.9', 'invulnerable': '1', 'regen': '-2', 'minioncount': '3', 'minbadguydamage': '1', 'maxbadguydamage': '4', 'mingoodguydamage': '-3', 'maxgoodguydamage': '-1', 'lifetap': '.5', 'damageshield': '0.25',
                'badguydmgmod': '0.8', 'badguyatkmod': '0.75', 'badguydefmod': '1.1', 'schema': 'mounts', 'activate': 'roundstart,offense'}
        rows = {'mounts': {'mountname': "`&Beast 雪 <i>x</i>", 'mountdesc': 'Two lines.\r\nAnd "more".', 'mountcategory': 'Beasts & birds', 'mountbuff': php(buff), 'mountcostgems': 7, 'mountcostgold': 1234, 'mountactive': 0, 'mountforestfights': -2,
                           'newday': '{weapon} shines.\nSo does {armor}.', 'recharge': 'Full.', 'partrecharge': "Half `%full`0.", 'mountfeedcost': 11, 'mountlocation': cls.village, 'mountdkcost': 3},
                'companions': {'name': "`#Pal O'Reilly 雪 <b>x</b>", 'category': 'Friends & foes', 'description': 'Two lines.\r\nAnd "more".', 'attack': 5, 'attackperlevel': 1, 'defense': 4, 'defenseperlevel': 2, 'maxhitpoints': 0, 'maxhitpointsperlevel': 9,
                               'abilities': php({'magic': '4', 'heal': '3', 'defend': '1', 'fight': '1'}), 'cannotdie': 1, 'cannotbehealed': 1, 'companionlocation': cls.village, 'companionactive': 0, 'companioncostdks': 2, 'companioncostgems': 1, 'companioncostgold': 0,
                               'jointext': "I'm in.\nReally.", 'dyingtext': 'Argh! 100%', 'allowinshades': 1, 'allowinpvp': 1, 'allowintrain': 1},
                'drinks': {'name': "`2O'Reilly 雪", 'active': 0, 'costperlevel': 12, 'hpchance': 3, 'turnchance': 2, 'alwayshp': 1, 'alwaysturn': 1, 'drunkeness': 0, 'harddrink': 1, 'hpmin': -3, 'hpmax': 9, 'hppercent': -7, 'turnmin': -2, 'turnmax': 2,
                           'remarks': 'It pours.`n`n"Drink," says {barkeep}.\nTo {lover}!', 'buffname': '`#Fizz <i>x</i>', 'buffrounds': -1, 'buffroundmsg': 'Fizz & fizz.', 'buffwearoff': 'Flat.', 'buffatkmod': FORMULA, 'buffdefmod': '.9', 'buffdmgmod': '',
                           'buffdmgshield': '0.123456', 'buffeffectfailmsg': 'No {badguy}.', 'buffeffectnodmgmsg': 'Nothing.', 'buffeffectmsg': 'Ouch {damage}.'}}
        for table, row in rows.items():
            cls.query(f"INSERT INTO {table} ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
            cls.full[table] = int(cls.query(f'SELECT MAX({TABLES[table]}) AS n FROM {table}')[0]['n'])
        for table, module, key, value in (('mounts', 'goldmine', 'entermine', '90'), ('mounts', 'goldmine', 'tethermsg', 'It <i>waits</i>.'), ('mounts', 'darkhorse', 'findtavern', '1'), ('mounts', 'cities', 'extratravel', '2'),
                                          ('drinks', 'racedwarf', 'servedkeg', '1'), ('drinks', 'cities', 'servedcapital', '0')):
            cls.query('INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (?,?,?,?,?)', [module, table, key, cls.full[table], value])

    @classmethod
    def host(cls, there=True):
        """The host's module installed and on, or gone with its settings, as an uninstall leaves it."""
        cls.query('DELETE FROM modules WHERE modulename=?', [HOST])
        cls.query('DELETE FROM module_objprefs WHERE modulename=?', [HOST])
        if there:
            cls.query("INSERT INTO modules (modulename,formalname,moduleauthor,category,description,filename,installdate,installedby,filemoddate,infokeys,active,version)"
                      " VALUES (?,'`$Host`0 <i>Fixture</i>','Tests','Tests','',?,NOW(),'Tests',NOW(),'|name|prefs-mounts|prefs-companions|prefs-drinks|',1,'1')", [HOST, HOST + '.php'])

    @classmethod
    def turn(cls, *modules, on=True):
        for module in modules:
            cls.query('UPDATE modules SET active=? WHERE modulename=?', [int(on), module])

    @classmethod
    def table(cls, table):
        """A table's rows by their ID, every column."""
        return {int(row[TABLES[table]]): row for row in cls.query(f'SELECT * FROM {table} ORDER BY {TABLES[table]}')}

    @classmethod
    def settings(cls):
        """Every module's setting for every thing: (module, type, thing, setting) => value."""
        return {(row['modulename'], row['objtype'], int(row['objid']), row['setting']): row['value'] for row in cls.query('SELECT * FROM module_objprefs')}

    def setUp(self):
        self.log_start = self.error_log.stat().st_size
        self.expected_errors = 0
        self.marker = self.log_marker()

    def tearDown(self):
        try:
            for table, was in self.shipped.items():
                now = self.table(table)
                for ident in [i for i, row in now.items() if was.get(i) != row]:
                    self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                for ident in [i for i, row in was.items() if now.get(i) != row]:
                    self.query(f"INSERT INTO {table} ({','.join(was[ident])}) VALUES ({','.join('?' * len(was[ident]))})", list(was[ident].values()))
            now = self.settings()
            for key in {*now, *self.prefs}:
                if now.get(key) != self.prefs.get(key):
                    self.stored(*key[:3], key[3], self.prefs.get(key))
            self.turn(*MODULES)
            self.host(False)
            for name, value in (('fixture_declares', None), ('companionsallowed', '1')):
                self.setting(name, value)
            self.query("UPDATE accounts SET hashorse=0,bufflist='a:0:{}',companions='a:0:{}',gems=0,gold=0,goldinbank=0 WHERE acctid IN (" + ','.join('?' * len(self.accounts)) + ')', list(self.accounts.values()))
        finally:
            with self.error_log.open(errors='replace') as log:
                log.seek(self.log_start)
                lines = [line for line in log.read().splitlines() if line.startswith('[')]
            self.assertEqual(self.expected_errors, len(lines), lines[:5])

    def stored(self, module, table, ident, key, value):
        """A module's setting for a thing, as it is stored, or without a row (None)."""
        self.query('DELETE FROM module_objprefs WHERE modulename=? AND objtype=? AND objid=? AND setting=?', [module, table, ident, key])
        if value is not None:
            self.query('INSERT INTO module_objprefs (modulename,objtype,objid,setting,value) VALUES (?,?,?,?,?)', [module, table, ident, key, value])

    # The way through ------------------------------------------------------------------------------------------------

    def address(self, table, op, ident=0):
        if table == 'drinks':
            return f'runmodule.php?module=drinks&act=editor&op={op}' + (f'&drinkid={ident}' if ident else '') + '&admin=true'
        return f'{LISTS[table]}?op={op}' + (f'&id={ident}' if ident else '')

    def saves(self, table, ident=0):
        return self.address(table, 'save', 0 if table == 'drinks' else ident)

    def edit(self, table, ident, browser):
        return self.at(browser, self.address(table, 'edit', ident))

    def new(self, table, browser):
        return self.at(browser, self.address(table, 'add'))

    def save(self, browser, body, drop=(), **typed):
        """The form with these boxes changed, sent: every hop. A box is named by its field, a module's setting by the two with two underlines between."""
        address, fields = self.sent(body)
        typed = {name.replace('__', '-'): value for name, value in typed.items()}
        self.assertLessEqual(set(typed), set(fields))
        fields.update(typed)
        for name in drop:
            del fields[name]
        return self.follow(browser, address, fields)

    def small(self, hops, status, said, table):
        """A refusal on the small page, with one way on: back to the list."""
        path, got, headers, body = hops[-1]
        self.assertEqual((status, 1), (got, len(hops)), text(body)[:500])
        self.assertEqual('no-store', headers['Cache-Control'])
        heading, message, address, label = staff.SMALL.search(body).groups()
        self.assertEqual(('Not Now', said, 'Back to ' + TITLES[table]), (u(heading), flat(message), flat(re.sub(r'<svg.*?</svg>', '', label, flags=re.S)).split('  ')[0]))
        self.assertEqual(LISTS[table], re.sub(r'[?&]c=[0-9-]+\Z', '', u(address)))
        self.whole(body)

    def refused(self, hops, wrong, heading):
        """A refused save: 400, the page again, the line at the top with a link to each box, why beside each, and the lines that hold them open."""
        self.assertEqual([400], [hop[1] for hop in hops], text(hops[-1][3])[:600])
        body = hops[-1][3]
        self.assertEqual('no-store', hops[-1][2]['Cache-Control'])
        there = world.boxes(body)
        self.assertEqual(wrong, {name: box['wrong'] for name, box in there.items() if box['wrong']})
        self.assertEqual((LOOK, [(there[name]['label'], name) for name in there if name in wrong]), world.refusal(body))
        self.assertEqual((None, heading), (world.done(body), world.title(body)))
        for n, (name, (opened, said, _, inside)) in enumerate(parts(body).items()):
            look = sum(f"id='{box}'" in inside for box in wrong)
            self.assertEqual(opened, look > 0 or n == 0, name)
            self.assertEqual({0: False, 1: said == '1 thing to look at'}.get(look, said == f'{look} things to look at'), look > 0, (name, said))
        self.whole(body)
        return body

    def only(self, table=None, ident=0, columns=None, settings=None):
        """Of the four tables nothing is another than it was but these columns of this row and these settings; the game log has one line for each module."""
        for name in TABLES:
            expected = dict(self.shipped[name])
            if name == table and columns:
                expected[ident] = {**expected[ident], **{column: type(expected[ident][column])(value) if expected[ident][column] is not None else value for column, value in columns.items()}}
            now = self.table(name)
            self.assertEqual({i: r for i, r in expected.items() if now.get(i) != r}, {i: r for i, r in now.items() if expected.get(i) != r})
        settings = settings or {}
        expected = {**self.prefs, **{(module, table, ident, key): value for (module, key), value in settings.items()}}
        self.assertEqual(expected, self.settings())
        self.assertEqual(sorted(f'Changed {module} preferences for {table} {ident}' for module in {module for module, _ in settings}), sorted(self.logged(self.marker)))

    def back(self, table, ident):
        """The row and its settings as they were, and the game log read up to here."""
        row = self.shipped[table][ident]
        self.query(f"UPDATE {table} SET {','.join(f'{column}=?' for column in row)} WHERE {TABLES[table]}=?", [*row.values(), ident])
        for key in {*self.settings(), *self.prefs}:
            if key[1:3] == (table, ident):
                self.stored(*key, self.prefs.get(key))
        self.marker = self.log_marker()

    # What is stored -------------------------------------------------------------------------------------------------

    def shows(self, table, row):
        """What each box of a row's own shows, by its field."""
        if table == 'mounts':
            buff = unphp(row['mountbuff'])
            return {**{key: row[key] for key in ('mountname', 'mountdesc', 'mountcategory', 'mountlocation', 'mountdkcost', 'mountcostgems', 'mountcostgold', 'mountfeedcost', 'mountforestfights', 'newday', 'recharge', 'partrecharge')},
                    **{'buff_' + key: buff.get(key, '') for key in BUFF}}
        if table == 'companions':
            does = unphp(row['abilities'])
            fight, defend = (does[key] not in ('0', False) for key in ('fight', 'defend'))
            return {**{key: value for key, value in row.items() if key not in ('companionid', 'abilities', 'companionactive')}, 'does': {(0, 0): 'neither', (1, 0): 'fights', (0, 1): 'defends', (1, 1): 'both'}[int(fight), int(defend)], 'heal': does['heal'], 'magic': does['magic']}
        return {key: value for key, value in row.items() if key != 'active'}

    DECLARED = {'mounts': {'goldmine-entermine': '0', 'goldmine-dieinmine': '0', 'goldmine-saveplayer': '0', 'goldmine-tethermsg': '', 'goldmine-deathmsg': '', 'goldmine-savemsg': '', 'darkhorse-findtavern': '0', 'cities-extratravel': '0'},
                'companions': {}, 'drinks': {'cities-servedcapital': '1', 'racedwarf-servedkeg': '0'}}

    def sets(self, table, ident):
        """What the modules' settings show for a thing."""
        return {**self.DECLARED[table], **{f'{module}-{key}': value for (module, kind, thing, key), value in self.prefs.items() if (kind, thing) == (table, ident)}}

    def test_every_shipped_thing_opens_and_an_unchanged_save_writes_nothing(self):
        """Each mount, companion and drink the game ships, and one with every box filled: its page, titled by its name, every box with what is stored, a
        module's too, and a save with nothing changed: a 303, and afterwards the four tables the same in every row and column. Until this task such a save
        took a key out of the buff of each of the three mounts that come with the game."""
        browser = self.sign_in()
        for table, rows in self.shipped.items():
            self.assertEqual(4, len(rows))
            for ident, row in rows.items():
                with self.subTest(table=table, thing=ident):
                    body = self.edit(table, ident, browser)
                    self.assertEqual((flat(re.sub('`.', '', row[NAMES[table]].replace('<', '&lt;'))), (LISTS[table], TITLES[table])), (world.title(body), world.way(body)))
                    address, fields = self.sent(body)
                    self.assertEqual(self.saves(table, ident), address)
                    sent = {key: value.replace('\r\n', '\n') for key, value in fields.items() if key not in ('csrf_token', 'action_token')}
                    self.assertEqual({key: str(value).replace('\r\n', '\n') for key, value in {**self.shows(table, row), **self.sets(table, ident)}.items()}, sent)
                    self.assertEqual([SAVES[table]], [flat(button) for button in re.findall(r'<button type=\'submit\'[^>]*>(.*?)</button>', world.main(body))])
                    self.saved(self.save(browser, body), NOTHING, LISTS[table])
                    self.only()
                    # As a browser sends a box of several lines: with the ends its own way.
                    address, fields = self.sent(self.edit(table, ident, browser))
                    self.saved(self.follow(browser, address, {key: value.replace('\r\n', '\n').replace('\n', '\r\n') for key, value in fields.items()}), NOTHING, LISTS[table])
                    self.only()

    def one_at_a_time(self, table, ident, boxes, columns):
        """Each box changed by itself: that box's column, and no other, and the box shows it afterwards."""
        browser = self.sign_in()
        self.assertEqual(set(self.sent(self.edit(table, ident, browser))[1]) - {'csrf_token', 'action_token', TABLES[table]}, {*boxes, *self.DECLARED[table]}, 'every box is changed once')
        for box, value in boxes.items():
            with self.subTest(table=table, thing=ident, box=box):
                hops = self.save(browser, self.edit(table, ident, browser), **{box: value})
                name = value if box == NAMES[table] else self.shipped[table][ident][NAMES[table]]
                self.saved(hops, f"Saved: {re.sub('`.', '', name).strip()}.", LISTS[table])
                self.only(table, ident, columns(box, value))
                self.assertEqual(value.replace('\r\n', '\n'), self.sent(self.edit(table, ident, browser))[1][box])
                self.back(table, ident)

    def test_a_mounts_box_writes_its_own_column_and_of_the_buff_its_own_key(self):
        for ident in (1, self.full['mounts']):
            row = self.shipped['mounts'][ident]
            buff = unphp(row['mountbuff'])
            self.assertIn('activate', buff)
            texts = {'mountname': "Zoë's `$Red`0 <i>Thing</i>", 'mountdesc': 'One.\n"Two" & 雪.', 'mountcategory': '', 'mountlocation': 'all' if ident != 1 else self.village, 'mountdkcost': '2147483647', 'mountcostgems': '1', 'mountcostgold': '2147483647', 'mountfeedcost': '0',
                     'mountforestfights': '-2147483648', 'newday': '', 'recharge': LONG, 'partrecharge': MARKUP}
            numbers = {'name': "`%Nëw'", 'roundmsg': 'A\nB', 'wearoff': MARKUP, 'effectmsg': '', 'effectnodmgmsg': '100%', 'effectfailmsg': '`n', 'rounds': '-1', 'atkmod': '.75', 'defmod': '2', 'invulnerable': '1' if ident == 1 else '', 'regen': '-3.5', 'minioncount': '1000',
                       'minbadguydamage': '-1', 'maxbadguydamage': '9', 'mingoodguydamage': '0', 'maxgoodguydamage': '7', 'lifetap': '1', 'damageshield': '0', 'badguydmgmod': '0.5', 'badguyatkmod': '0', 'badguydefmod': '2147483647'}
            if ident == 1:
                numbers['effectmsg'] = 'Ouch'
                texts['mountcategory'] = 'Ponies'

            def columns(box, value):
                if not box.startswith('buff_'):
                    return {box: value}
                now, key = dict(buff), box[5:]
                if value == '':
                    del now[key]
                else:
                    now[key] = value
                # The words of an effect stay with it, empty ones too.
                if {'regen', 'minioncount', 'lifetap', 'damageshield'} & set(now):
                    now = {**now, **{text_: '' for text_ in ('effectmsg', 'effectnodmgmsg', 'effectfailmsg') if text_ not in now}}
                return {'mountbuff': php(now)}
            self.one_at_a_time('mounts', ident, {**texts, **{'buff_' + key: value for key, value in numbers.items()}}, columns)

    def test_a_companions_box_writes_its_own_column_and_of_its_abilities_its_own(self):
        # The Grizzly Bear stores a "0" where an editor's save stores false: what isn't changed of it stays.
        for ident in (1, 3, self.full['companions']):
            row = self.shipped['companions'][ident]
            does = unphp(row['abilities'])
            boxes = {'name': 'Zoë `$Red`0', 'description': 'A\nB', 'category': '', 'companionlocation': 'all', 'companioncostdks': '127', 'companioncostgems': '9', 'companioncostgold': '2147483647', 'maxhitpoints': '1', 'maxhitpointsperlevel': '3', 'attack': '0',
                     'attackperlevel': '7', 'defense': '0', 'defenseperlevel': '7', 'does': {1: 'defends', 3: 'neither'}.get(ident, 'fights'), 'heal': '30', 'magic': '1', 'jointext': '', 'dyingtext': MARKUP,
                     **{rule: '0' if int(row[rule]) else '1' for rule in ('cannotdie', 'cannotbehealed', 'allowinshades', 'allowinpvp', 'allowintrain')}}
            abilities = {'does': {1: {'fight': False, 'defend': '1'}, 3: {'defend': False}}.get(ident, {'defend': False}), 'heal': {'heal': '30'}, 'magic': {'magic': '1'}}
            self.one_at_a_time('companions', ident, boxes, lambda box, value: {'abilities': php({**does, **abilities[box]})} if box in abilities else {box: value})

    def test_a_drinks_box_writes_its_own_column(self):
        for ident in (3, self.full['drinks']):
            row = self.shipped['drinks'][ident]
            boxes = {'name': 'Zoë `$Red`0', 'costperlevel': '0', 'drunkeness': '100', 'harddrink': '0', 'remarks': 'A\nB <i>{lover}</i>', 'hpchance': '10', 'alwayshp': str(1 - int(row['alwayshp'])), 'hppercent': '25', 'hpmin': '-20', 'hpmax': '20', 'turnchance': '0',
                     'alwaysturn': str(1 - int(row['alwaysturn'])), 'turnmin': '-5', 'turnmax': '5', 'buffname': '', 'buffrounds': '127', 'buffroundmsg': MARKUP, 'buffwearoff': '', 'buffatkmod': '999999.999999', 'buffdefmod': '1.5', 'buffdmgmod': '2',
                     'buffdmgshield': '.5', 'buffeffectfailmsg': '', 'buffeffectnodmgmsg': '', 'buffeffectmsg': LONG}
            self.one_at_a_time('drinks', ident, boxes, lambda box, value: {box: value})

    def test_several_boxes_at_once_and_a_formula_that_stays(self):
        """Two boxes of a mount's buff are one text with both; one of the two formulas the game ships stays while nobody changes it, and is no number to type."""
        browser = self.sign_in()
        buff = {**unphp(self.shipped['mounts'][1]['mountbuff']), 'atkmod': FORMULA}
        self.query('UPDATE mounts SET mountbuff=? WHERE mountid=1', [php(buff)])
        self.shipped['mounts'][1]['mountbuff'], shipped = php(buff), self.shipped['mounts'][1]['mountbuff']
        try:
            body = self.edit('mounts', 1, browser)
            self.assertEqual((FORMULA, 'Pony Attack: hits (by a formula) times as hard, for 20 rounds'), (self.sent(body)[1]['buff_atkmod'], parts(body)['In a Fight'][1]))
            self.saved(self.save(browser, body, buff_rounds='30', buff_defmod='1.5', mountcostgold='5'), 'Saved: Pony.', 'mounts.php')
            self.only('mounts', 1, {'mountcostgold': 5, 'mountbuff': php({**buff, 'rounds': '30', 'defmod': '1.5'})})
            self.refused(self.save(browser, self.edit('mounts', 1, browser), buff_defmod=FORMULA, buff_atkmod=FORMULA + ' '), {'mount-mountbuff-atkmod': NUMBER, 'mount-mountbuff-defmod': NUMBER}, 'Pony')
        finally:
            self.shipped['mounts'][1]['mountbuff'] = shipped
        ident = self.full['drinks']
        self.saved(self.save(browser, self.edit('drinks', ident, browser), buffdmgmod='1.5', costperlevel='3'), "Saved: O'Reilly 雪.", DRINKS)
        self.back('mounts', 1)
        self.only('drinks', ident, {'buffdmgmod': '1.5', 'costperlevel': 3})
        self.refused(self.save(browser, self.edit('drinks', ident, browser), buffdefmod=FORMULA), {'drink-buffdefmod': NUMBER}, "O'Reilly 雪")

    def test_what_cannot_be_read_is_said_and_repaired(self):
        """A mount's buff that is no buff, or that the game refuses for something the form has no box for, has empty boxes and a word on it, and no save goes by it; one it
        refuses for a number shows that number, and keeps what the form has no box for. A companion's abilities the same."""
        browser = self.sign_in()
        for stored in ('garbage', '', 'b:0;', 'a:1:{s:4:"name";a:0:{}}', php({'name': 'Old', 'rounds': '5', 'nonsense': 'x'}), php({'name': 'Old', 'rounds': '5', 'activate': 'never'})):
            self.query('UPDATE mounts SET mountbuff=? WHERE mountid=1', [stored])
            body = self.edit('mounts', 1, browser)
            opened, said, _, inside = parts(body)['In a Fight']
            self.assertEqual("Can't be read", said, stored)
            self.assertIn("What is stored here can't be read, so the boxes are empty, and nobody can buy or ride it. Say how it fights, and save.", text(inside))
            self.refused(self.save(browser, body, mountcostgold='5'), {'mount-mountbuff-rounds': 'Use a whole number from 1 to 100000, with no commas, or -1 for all day.'}, 'Pony')
            self.assertEqual(stored, self.table('mounts')[1]['mountbuff'])
        self.saved(self.save(browser, self.edit('mounts', 1, browser), buff_rounds='5', buff_name='New'), 'Saved: Pony.', 'mounts.php')
        self.assertEqual(php({'name': 'New', 'rounds': '5', 'schema': 'mounts'}), self.table('mounts')[1]['mountbuff'])
        self.query('UPDATE mounts SET mountbuff=? WHERE mountid=1', [php({'name': 'Old', 'rounds': 0, 'atkmod': '-1', 'activate': 'offense'})])
        body = self.edit('mounts', 1, browser)
        self.assertEqual(('0', '-1'), tuple(self.sent(body)[1][name] for name in ('buff_rounds', 'buff_atkmod')))
        self.refused(self.save(browser, body), {'mount-mountbuff-rounds': 'Use a whole number from 1 to 100000, with no commas, or -1 for all day.', 'mount-mountbuff-atkmod': "This can't be below 0."}, 'Pony')
        self.saved(self.save(browser, self.edit('mounts', 1, browser), buff_rounds='5', buff_atkmod='1'), 'Saved: Pony.', 'mounts.php')
        self.assertEqual(php({'name': 'Old', 'rounds': '5', 'atkmod': '1', 'activate': 'offense'}), self.table('mounts')[1]['mountbuff'])
        for stored in ('garbage', php({'fight': '2', 'heal': '0'}), php({'heal': '1', 'nonsense': '1'}), php({'heal': '99', 'magic': '0'})):
            self.query('UPDATE companions SET abilities=? WHERE companionid=1', [stored])
            body = self.edit('companions', 1, browser)
            level = '99' in stored
            wrong = {'companion-heal': CHOOSE, **({} if level else {'companion-does': CHOOSE, 'companion-magic': CHOOSE})}
            self.assertEqual("Can't be read" if not level else 'Heals up to 99 hit points a round', parts(body)['What It Does'][1])
            self.refused(self.save(browser, body), dict(sorted(wrong.items())), 'Mortimer teh javelin man')
            self.saved(self.save(browser, self.edit('companions', 1, browser), does='defends', heal='2', magic='0'), 'Saved: Mortimer teh javelin man.', 'companions.php')
            self.assertEqual({'fight': False, 'defend': '1', 'heal': '2', 'magic': '0'} if not level else {'heal': '2', 'magic': '0', 'defend': '1'}, unphp(self.table('companions')[1]['abilities']))

    def test_both_is_a_choice_only_where_it_is_stored(self):
        browser = self.sign_in()
        self.assertEqual([('neither', 'Neither', False), ('fights', 'Fights', True), ('defends', 'Defends', False)], world.options(self.edit('companions', 1, browser), 'companion-does'))
        body = self.edit('companions', self.full['companions'], browser)
        self.assertEqual([('neither', 'Neither', False), ('fights', 'Fights', False), ('defends', 'Defends', False), ('both', 'Both', True)], world.options(body, 'companion-does'))
        self.assertEqual('Heals up to 3 hit points a round. Casts for 4 hit points of its own. Fights and defends', parts(body)['What It Does'][1])
        self.refused(self.save(browser, self.edit('companions', 1, browser), does='both'), {'companion-does': CHOOSE}, 'Mortimer teh javelin man')
        self.only()

    def test_a_new_one_of_each_kind(self):
        """Added: every box of the row, off until it's turned on, with a module's setting where it was changed and none where it wasn't."""
        browser = self.sign_in()
        typed = {'mounts': {'mountname': 'Donkey', 'mountcostgems': '2', 'buff_name': 'Kick', 'buff_atkmod': '1.1', 'goldmine__entermine': '55', 'darkhorse__findtavern': '1'}, 'companions': {'name': 'Dog', 'maxhitpoints': '3', 'maxhitpointsperlevel': '0', 'attack': '1', 'attackperlevel': '0', 'defense': '1', 'defenseperlevel': '0', 'does': 'fights'},
                 'drinks': {'name': 'Milk', 'costperlevel': '4', 'racedwarf__servedkeg': '1'}}
        rows = {'mounts': {'mountname': 'Donkey', 'mountdesc': '', 'mountcategory': '', 'mountbuff': php({'name': 'Kick', 'rounds': '20', 'atkmod': '1.1', 'schema': 'mounts'}), 'mountcostgems': 2, 'mountcostgold': 0, 'mountactive': 0, 'mountforestfights': 0, 'newday': '',
                           'recharge': '', 'partrecharge': '', 'mountfeedcost': 0, 'mountlocation': 'all', 'mountdkcost': 0},
                'companions': {'name': 'Dog', 'category': '', 'description': '', 'attack': 1, 'attackperlevel': 0, 'defense': 1, 'defenseperlevel': 0, 'maxhitpoints': 3, 'maxhitpointsperlevel': 0, 'abilities': php({'fight': '1', 'heal': '0', 'magic': '0', 'defend': False}),
                               'cannotdie': 0, 'cannotbehealed': 1, 'companionlocation': 'all', 'companionactive': 0, 'companioncostdks': 0, 'companioncostgems': 0, 'companioncostgold': 0, 'jointext': '', 'dyingtext': '', 'allowinshades': 0, 'allowinpvp': 0, 'allowintrain': 0},
                'drinks': {'name': 'Milk', 'active': 0, 'costperlevel': 4, 'hpchance': 0, 'turnchance': 0, 'alwayshp': 0, 'alwaysturn': 0, 'drunkeness': 1, 'harddrink': 0, 'hpmin': 0, 'hpmax': 0, 'hppercent': 0, 'turnmin': 0, 'turnmax': 0, 'remarks': '', 'buffname': '',
                           'buffrounds': 1, 'buffroundmsg': '', 'buffwearoff': '', 'buffatkmod': '0', 'buffdefmod': '0', 'buffdmgmod': '0', 'buffdmgshield': '0', 'buffeffectfailmsg': '', 'buffeffectnodmgmsg': '', 'buffeffectmsg': ''}}
        for table in TABLES:
            with self.subTest(table=table):
                body = self.new(table, browser)
                self.assertEqual((NEW[table], (LISTS[table], TITLES[table])), (world.title(body), world.way(body)))
                self.assertEqual(self.saves(table), self.sent(body)[0])
                # What it starts with, so that a name is all it needs.
                start = {'mounts': {'mountlocation': 'all', 'mountcostgems': '0', 'buff_rounds': '20', 'buff_atkmod': ''}, 'drinks': {'costperlevel': '0', 'drunkeness': '1', 'buffrounds': '1', 'buffatkmod': ''},
                         'companions': {'companionlocation': 'all', 'maxhitpoints': '10', 'maxhitpointsperlevel': '10', 'attack': '1', 'attackperlevel': '0', 'defense': '1', 'defenseperlevel': '0', 'does': 'neither', 'cannotbehealed': '1', 'cannotdie': '0'}}[table]
                self.assertEqual({'': '', **start}, {'': self.sent(body)[1][NAMES[table]], **{name: value for name, value in self.sent(body)[1].items() if name in start}})
                self.assertEqual({name: 'open' for name in list(parts(body))[:1]}, {name: 'open' for name, part in parts(body).items() if part[0]})
                body = self.saved(self.save(browser, body, **typed[table]), f"Added: {rows[table][NAMES[table]]}. {YET[table]}", LISTS[table])
                now = self.table(table)
                [ident] = [i for i in now if i not in self.shipped[table]]
                self.assertEqual({key: str(value) for key, value in rows[table].items()}, {key: str(value) for key, value in now[ident].items() if key != TABLES[table]})
                sets = {(module, table, ident, key): value for module, key, value in ([(*name.split('__'), value) for name, value in typed[table].items() if '__' in name])}
                self.assertEqual({**self.prefs, **sets}, self.settings())
                self.assertEqual(sorted(f'Changed {module} preferences for {table} {ident}' for module in {module for module, *_ in sets}), sorted(self.logged(self.marker)))
                [row] = [row for row in listed(body) if row['at'] == self.address(table, 'edit', ident)]
                self.assertEqual((False, True), (row['good'], 'Delete' in dict(row['more'])))
                self.saved(self.save(browser, self.edit(table, ident, browser)), NOTHING, LISTS[table])
                self.assertEqual(now, self.table(table))
                self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [ident])
                self.query('DELETE FROM module_objprefs WHERE objtype=? AND objid=?', [table, ident])
                self.saved(self.save(browser, self.new(table, browser), **{NAMES[table]: 'By its name'}), f'Added: By its name. {YET[table]}', LISTS[table])
                self.query(f"DELETE FROM {table} WHERE {NAMES[table]}='By its name'")
                self.assertEqual((self.shipped[table], self.prefs), (self.table(table), self.settings()))
                self.marker = self.log_marker()

    # The modules' settings ------------------------------------------------------------------------------------------

    def test_a_modules_setting_is_saved_with_the_row_or_neither(self):
        """One without the other, both, and a wrong one with a right one either way: nothing is saved unless all of it is, and only what was changed."""
        browser = self.sign_in()
        self.saved(self.save(browser, self.edit('mounts', 2, browser), goldmine__entermine='40'), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {}, {('goldmine', 'entermine'): '40'})
        self.back('mounts', 2)
        for sets in ({('goldmine', 'dieinmine'): '7', ('goldmine', 'deathmsg'): '`$Gone`0 <i>x</i>', ('darkhorse', 'findtavern'): '1', ('cities', 'extratravel'): '-4'}, {('darkhorse', 'findtavern'): '1'}):
            self.saved(self.save(browser, self.edit('mounts', 2, browser), mountcostgold='99', **{f'{module}__{key}': value for (module, key), value in sets.items()}), 'Saved: Gelding.', 'mounts.php')
            self.only('mounts', 2, {'mountcostgold': 99}, sets)
            self.back('mounts', 2)
        # What is stored already is changed back, and stays stored as what the module declares.
        ident = self.full['mounts']
        self.saved(self.save(browser, self.edit('mounts', ident, browser), goldmine__entermine='0', cities__extratravel='0'), 'Saved: Beast 雪 <i>x</i>.', 'mounts.php')
        self.only('mounts', ident, {}, {('goldmine', 'entermine'): '0', ('cities', 'extratravel'): '0'})
        self.back('mounts', ident)
        chance = 'Use a whole number from 0 to 100, with no commas.'
        long = 'Too long. It holds 255 characters, and this has 256.'
        for table, thing, right, wrong in (('mounts', 2, {'mountcostgold': '99'}, {'goldmine__entermine': ('101', chance), 'goldmine__savemsg': ('x' * 256, long), 'darkhorse__findtavern': ('2', CHOOSE), 'cities__extratravel': ('two', 'Use a whole number, with no commas.')}),
                                           ('mounts', 2, {'goldmine__entermine': '40', 'darkhorse__findtavern': '1'}, {'mountcostgold': ('-1', WHOLE)}),
                                           ('mounts', 2, {}, {'mountname': (' `$`0 ', 'Give it a name.'), 'goldmine__dieinmine': ('', chance)}),
                                           ('drinks', 2, {'costperlevel': '3'}, {'racedwarf__servedkeg': ('yes', CHOOSE)}), ('drinks', 2, {'racedwarf__servedkeg': '1'}, {'turnmin': ('6', 'Use a whole number from -5 to 5, with no commas.')})):
            with self.subTest(table=table, wrong=wrong):
                prefix = {'mounts': 'mount-', 'drinks': 'drink-'}[table]
                hops = self.save(browser, self.edit(table, thing, browser), **right, **{name: value for name, (value, _) in wrong.items()})
                body = self.refused(hops, {name.replace('__', '-') if '__' in name else prefix + name: why for name, (_, why) in wrong.items()}, self.shipped[table][thing][NAMES[table]])
                self.assertEqual({**{name.replace('__', '-'): value for name, value in right.items()}, **{name.replace('__', '-'): value for name, (value, _) in wrong.items()}},
                                 {name: value for name, value in self.sent(body)[1].items() if name.replace('-', '__') in {**right, **wrong}})
                self.only()

    def test_a_module_that_was_turned_off_uninstalled_or_changed_meanwhile(self):
        """Turned off while the form was open, its settings are saved: they count once it's on. Uninstalled, or with a setting less, the save writes nothing, says
        which module it was, keeps the rest that was typed, and stores it when it's sent again. A setting that somebody changed is told as a box of the row is."""
        browser = self.sign_in()
        body = self.edit('mounts', 2, browser)
        self.turn('goldmine', on=False)
        self.saved(self.save(browser, body, goldmine__entermine='40'), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {}, {('goldmine', 'entermine'): '40'})
        self.back('mounts', 2)
        opened, said, ident, inside = parts(self.edit('mounts', 2, browser))['Gold Mine']
        self.assertEqual((False, 'Turned off. Nothing set', 'module-goldmine'), (opened, said, ident))
        self.assertIn("This module is turned off. What you set here counts once it's on.", text(inside))
        # Staff who don't manage modules may not look into one that is off, as before; the rest of the form is theirs.
        rider = self.sign_in(RIDER)
        body = self.edit('mounts', 2, rider)
        opened, said, _, inside = parts(body)['Gold Mine']
        self.assertEqual((False, 'Turned off', "This module is turned off. Until it's on, only staff who manage modules can change what it has here."), (opened, said, flat(inside)))
        self.small(self.follow(rider, self.sent(body)[0], {**self.sent(body)[1], 'goldmine-entermine': '40'}), 400, TAKEN, 'mounts')
        self.saved(self.save(rider, self.edit('mounts', 2, rider), darkhorse__findtavern='1'), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {}, {('darkhorse', 'findtavern'): '1'})
        self.back('mounts', 2)
        self.turn('goldmine')

        # Uninstalled.
        self.host()
        for table, thing in (('mounts', 2), ('companions', 1), ('drinks', 2), ('mounts', 0)):
            box = {'mounts': 'mountdesc', 'companions': 'description', 'drinks': 'remarks'}[table]
            for typed in ({}, {box: 'Kept words.'}):
                with self.subTest(table=table, thing=thing, typed=typed):
                    body = self.edit(table, thing, browser) if thing else self.new(table, browser)
                    self.host(False)
                    hops = self.save(browser, body, **{f'{HOST}__many': '7'}, **typed, **({} if thing else {'mountname': 'Donkey'}))
                    self.assertEqual([409], [hop[1] for hop in hops], text(hops[-1][3])[:500])
                    went = "What Host <i>Fixture</i> had to set isn't all here any more, and what was typed for it isn't either. "
                    said, links = world.refusal(hops[-1][3])
                    if typed and thing:
                        self.assertEqual((went + MEANWHILE, [(world.boxes(hops[-1][3])[links[0][1]]['label'], links[0][1])]), (said, links))
                    else:
                        self.assertEqual((went + 'Nothing was saved. Save again to keep the rest.', []), (said, links))
                    self.only()
                    self.assertNotIn(HOST, hops[-1][3])
                    if thing:
                        name = self.shipped[table][thing][NAMES[table]]
                        self.saved(self.save(browser, hops[-1][3]), f'Saved: {name}.' if typed else NOTHING, LISTS[table])
                        self.only(table, thing, {box: 'Kept words.'} if typed else {})
                        self.back(table, thing)
                    else:
                        self.saved(self.save(browser, hops[-1][3]), "Added: Donkey. It isn't for sale yet.", 'mounts.php')
                        self.query("DELETE FROM mounts WHERE mountname='Donkey'")
                    self.host()

        # Declared anew: a setting is gone and one came.
        body = self.edit('mounts', 2, browser)
        self.setting('fixture_declares', 'other')
        hops = self.save(browser, body, **{f'{HOST}__many': '7', f'{HOST}__word': 'Bye'})
        self.assertEqual([409], [hop[1] for hop in hops])
        self.assertTrue(world.refusal(hops[-1][3])[0].startswith("What Host <i>Fixture</i> had to set isn't all here any more"))
        self.assertEqual(('Bye', '3'), tuple(self.sent(hops[-1][3])[1][f'{HOST}-{key}'] for key in ('word', 'late')))
        self.saved(self.save(browser, hops[-1][3]), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {}, {(HOST, 'word'): 'Bye'})
        self.back('mounts', 2)
        # A refused form with a module gone is the form without it, and is saved once it's right.
        self.setting('fixture_declares', None)
        body = self.edit('mounts', 2, browser)
        self.setting('fixture_declares', 'other')
        body = self.refused(self.save(browser, body, mountcostgold='x'), {'mount-mountcostgold': WHOLE}, 'Gelding')
        hops = self.save(browser, body, mountcostgold='5')
        self.assertEqual([409], [hop[1] for hop in hops])
        self.saved(self.save(browser, hops[-1][3]), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {'mountcostgold': 5})
        self.back('mounts', 2)
        self.setting('fixture_declares', None)

        # One that came since the form was opened has nothing in it to lose.
        self.host(False)
        body = self.edit('mounts', 2, browser)
        self.host()
        self.saved(self.save(browser, body, mountcostgold='5'), 'Saved: Gelding.', 'mounts.php')
        self.only('mounts', 2, {'mountcostgold': 5})

    def test_a_hosts_module_with_every_type_of_setting(self):
        """What a module declares, as its own settings' page has it: its headings, its note, its labels filled in and without codes, a range, a choice, a text of several
        lines, a setting whose name PHP would change; a stored value its type can't take stays until another is chosen; a type there is none of closes the line."""
        browser = self.sign_in()
        self.host()
        for table, thing in (('mounts', 1), ('companions', 1), ('drinks', 1)):
            with self.subTest(table=table):
                body = self.edit(table, thing, browser)
                opened, said, ident, inside = parts(body)['Host <i>Fixture</i>']
                self.assertEqual((False, 'Nothing set', 'module-' + HOST), (opened, said, ident))
                self.assertEqual(['Host Fixture', 'What a host asks', 'Is it sure?', 'How many', 'What part', 'Which sort', 'Its words', 'What it says', 'More of them'],
                                 [u(a or b or c) for a, b, c in re.findall(r"<h2>([^<]*)</h2>|<p class='rz-snote'>([^<]*)</p>|<label for='[^']*'>([^<]*)</label>", inside)])
                there = world.boxes(body)
                self.assertEqual([('From 2 to 9.'), ('From 0 to 1.'), ''], [there[f'{HOST}-{key}']['help'] for key in ('many', 'part', 'sort')])
                self.assertEqual([('a', 'First', False), ('b', 'Second & last', True)], world.options(body, f'{HOST}-sort'))
                more = f'{HOST}-more-2ewords'
                self.assertRegex(inside, rf"<textarea name='{more}'")
                sets = {'sure': '0', 'many': '9', 'part': '.5', 'sort': 'a', 'word': MARKUP[:20], 'more.words': 'One\nTwo <i>' + LONG}
                address, fields = self.sent(body)
                self.saved(self.follow(browser, address, {**fields, **{f'{HOST}-{key}' if key != 'more.words' else more: value for key, value in sets.items()}}), f"Saved: {self.shipped[table][thing][NAMES[table]]}.", LISTS[table])
                self.only(table, thing, {}, {(HOST, key): value for key, value in sets.items()})
                self.assertEqual('Is it sure? No. How many: 9. and 4 more', parts(self.edit(table, thing, browser))['Host <i>Fixture</i>'][1])
                self.back(table, thing)
                # Stored by another hand, and kept while something else is saved.
                for key, value in (('sort', 'zzz'), ('many', '99')):
                    self.stored(HOST, table, thing, key, value)
                body = self.edit(table, thing, browser)
                self.assertEqual(('zzz', 'zzz (not a valid choice)', True), world.options(body, f'{HOST}-sort')[0])
                self.saved(self.save(browser, body, **{f'{HOST}__word': 'Bye'}), f"Saved: {self.shipped[table][thing][NAMES[table]]}.", LISTS[table])
                self.only(table, thing, {}, {(HOST, 'sort'): 'zzz', (HOST, 'many'): '99', (HOST, 'word'): 'Bye'})
                self.back(table, thing)
                self.setting('fixture_declares', 'broken')
                opened, said, _, inside = parts(self.edit(table, thing, browser))['Host <i>Fixture</i>']
                self.assertEqual((False, "Can't be shown here", "This module declares a setting that this page can't show. The PHP error log says why."), (opened, said, flat(inside)))
                self.expected_errors += 1
                self.setting('fixture_declares', None)

    def test_the_old_addresses_of_the_settings_lead_to_their_line(self):
        """A GET leads to the thing's page, open at the module's line; a form sent there is refused with the way back, and writes nothing."""
        browser = self.sign_in()
        for table, thing, module, name in (('mounts', 1, 'goldmine', 'Gold Mine'), ('mounts', 1, 'cities', 'Multiple Cities'), ('companions', 1, HOST, 'Host <i>Fixture</i>'), ('drinks', 2, 'racedwarf', 'Race - Dwarf'), ('drinks', 2, 'cities', 'Multiple Cities')):
            self.host(table == 'companions')
            for op in ('edit', 'save'):
                with self.subTest(table=table, module=module, op=op):
                    old = f'runmodule.php?module=drinks&act=editor&drinkid={thing}&op={op}&subop=module&editmodule={module}' if table == 'drinks' else f'{LISTS[table]}?op={op}&subop=module&id={thing}&module={module}'
                    hops = self.open(browser, old)
                    page = self.address(table, 'edit', thing) if table != 'drinks' else f'runmodule.php?module=drinks&act=editor&admin=true&op=edit&drinkid={thing}'
                    self.assertEqual([(old, 303), (f'{page}&open={module}#module-{module}', 200)], [hop[:2] for hop in hops])
                    self.whole(hops[-1][3])
                    there = parts(hops[-1][3])
                    self.assertEqual([list(there)[0], name], [part for part, (opened, *_) in there.items() if opened])
                    self.assertEqual('module-' + module, there[name][2])
                    _, fields = self.sent(hops[-1][3])
                    with self.lock:
                        self.allow(old)
                    self.small(self.follow(browser, old, {'csrf_token': fields['csrf_token'], 'action_token': 'f' * 64, 'findtavern': '1', 'servedkeg': '1'}), 409, EXPIRED, table)
                    with self.lock:
                        self.allow(old)
                    self.assertEqual(403, browser.request(old, {'findtavern': '1'})[0])
                    self.only()
        # A module there is none of leads to the page all the same; a thing that is none of the kind to where its page would.
        self.assertEqual([303, 200], [hop[1] for hop in self.open(browser, 'mounts.php?op=edit&subop=module&id=1&module=nonsense')])
        self.assertEqual([303, 200], [hop[1] for hop in self.open(browser, 'mounts.php?op=edit&subop=module&id=1&module=../x')])
        self.small(self.open(browser, 'mounts.php?op=edit&subop=module&id=99999&module=goldmine')[1:], 404, GONE, 'mounts')
        for address in ('mounts.php?op=edit&subop=module&module=goldmine', 'mounts.php?op=edit&subop=other&id=1', 'mounts.php?op=del&subop=module&id=1&module=goldmine', 'mounts.php?op=edit&subop=module&id=1&module[]=x'):
            self.small(self.open(browser, address), 400, ADDRESS, 'mounts')

    # The drinks at three bars ---------------------------------------------------------------------------------------

    def bar(self, address, location):
        """What a player there sees on tap: the names of the rows, and the line where there are none."""
        self.query('UPDATE accounts SET location=?,gold=100000,level=1,alive=1,hitpoints=10 WHERE acctid=?', [location, self.accounts[GUEST]])
        body = self.at(self.sign_in(GUEST), address)
        bar = re.search(r'<div class="rz-bar">(.*)', world.main(body), re.S)[1]
        return [flat(name) for name in re.findall(r'<b>(.*?)</b>', re.search(r'(.*?)(?:You now feel|\Z)', bar, re.S)[1])], 'Nothing is on tap here today.' in bar

    def test_which_drinks_the_two_bars_serve_is_staffs_to_say(self):
        """With Multiple Cities on, the dwarves' bar has nothing on tap and the inn in the capital every drink that is on, as before, until staff change it here: a drink put
        on tap at the one and taken from the other, and back. The inn of a place that is neither serves by neither setting."""
        browser = self.sign_in()
        kegs, inn = 'runmodule.php?module=racedwarf&op=ale', 'inn.php?op=bartender'
        every = ['Ale', 'Habanero Martini', 'Mule Daniels']
        self.assertEqual(([], True), self.bar(kegs, self.dwarves))
        self.assertEqual((every, False), self.bar(inn, self.village))
        self.saved(self.save(browser, self.edit('drinks', 2, browser), racedwarf__servedkeg='1'), 'Saved: Habanero Martini.', DRINKS)
        self.only('drinks', 2, {}, {('racedwarf', 'servedkeg'): '1'})
        self.assertEqual((['Habanero Martini'], False), self.bar(kegs, self.dwarves))
        self.assertEqual((every, False), self.bar(inn, self.village))
        self.marker = self.log_marker()
        # The hostess has the module's own preference and no flag: the settings are hers to change too.
        hostess = self.sign_in(HOSTESS)
        self.saved(self.save(hostess, self.edit('drinks', 2, hostess), cities__servedcapital='0'), 'Saved: Habanero Martini.', DRINKS)
        self.assertEqual((['Ale', 'Mule Daniels'], False), self.bar(inn, self.village))
        self.assertEqual((['Habanero Martini'], False), self.bar(kegs, self.dwarves))
        self.assertEqual(['Changed cities preferences for drinks 2'], self.logged(self.marker))
        self.assertEqual(every, self.bar(inn, 'Romar')[0])
        # A drink that is off is served nowhere, whatever its settings say.
        self.press(browser, 'drinks', 2, 'Stop Serving It')
        self.assertEqual(([], True), self.bar(kegs, self.dwarves))
        self.press(browser, 'drinks', 2, 'Serve It')
        self.saved(self.save(hostess, self.edit('drinks', 2, hostess), racedwarf__servedkeg='0', cities__servedcapital='1'), 'Saved: Habanero Martini.', DRINKS)
        self.assertEqual(([], True), self.bar(kegs, self.dwarves))
        self.assertEqual((every, False), self.bar(inn, self.village))
        self.assertEqual(self.shipped['drinks'], self.table('drinks'))

    # Refusals -------------------------------------------------------------------------------------------------------

    def test_every_refusal_beside_its_box_one_and_all_at_once(self):
        """Each wrong value by itself, then all of them together, on the page of one and a new one's: 400, why beside each box, everything typed kept, nothing written."""
        browser = self.sign_in()
        rounds = 'Use a whole number from 1 to 100000, with no commas, or -1 for all day.'
        sips = 'Use a whole number from 1 to 127, with no commas, or -1 for all day.'
        below, damaged = "This can't be below 0.", "That couldn't be read. Type it again."
        long = lambda most, has: f'Too long. It holds {most:,} letters, and this has {has:,}.'
        bytes_ = lambda most, has: f'Too long. It holds {most:,} bytes, and this has {has:,}.'
        none, needs = ('It would have none at level 1. Give it 1 at least, here or for each level.', 'It would have none at level 1. Give it 1 at least, here or above.'), WHOLE
        wrongs = {
            'mounts': [('mountname', '', 'Give it a name.'), ('mountname', '`$ `0　', 'Give it a name.'), ('mountname', 'é' * 51, long(50, 51)), ('mountdesc', 'é' * 32768, bytes_(65535, 65536)), ('mountcategory', 'x' * 51, long(50, 51)), ('mountlocation', 'Nowhere', CHOOSE),
                       ('mountdkcost', '1,000', WHOLE), ('mountcostgems', '', WHOLE), ('mountcostgold', '2147483648', 'Use a whole number from 0 to 2147483647, with no commas.'), ('mountfeedcost', '1.5', WHOLE), ('mountforestfights', 'one', 'Use a whole number, with no commas.'),
                       ('newday', 'a\0b', damaged), ('buff_name', 'x' * 4097, bytes_(4096, 4097)), ('buff_rounds', '0', rounds), ('buff_rounds', '', rounds), ('buff_rounds', '100001', rounds), ('buff_rounds', '-2', rounds), ('buff_atkmod', '-0.5', below), ('buff_defmod', '1,5', NUMBER),
                       ('buff_invulnerable', '2', CHOOSE), ('buff_regen', 'x', NUMBER), ('buff_minioncount', '1001', 'The most is 1000.'), ('buff_minioncount', '1.5', 'Use a whole number from 0 to 1000, with no commas.'), ('buff_maxbadguydamage', '99999999999', 'The most is 2147483647.'),
                       ('buff_lifetap', '-1', below), ('buff_badguydefmod', 'phpinfo()', NUMBER), ('buff_wearoff', '\udcff', damaged)],
            'companions': [('name', '  ', 'Give it a name.'), ('name', 'x' * 256, long(255, 256)), ('name', '雪' * 100, bytes_(255, 300)), ('description', 'x' * 8193, bytes_(8192, 8193)), ('category', 'x' * 256, long(255, 256)), ('companionlocation', '', CHOOSE),
                           ('companioncostdks', '128', 'Use a whole number from 0 to 127, with no commas.'), ('companioncostgems', '-1', needs), ('attack', '', needs), ('defense', '1e3', needs), ('defenseperlevel', '+1', needs), ('does', 'x', CHOOSE), ('heal', '31', CHOOSE), ('magic', '-1', CHOOSE),
                           ('cannotdie', '2', CHOOSE), ('allowintrain', '', CHOOSE), ('jointext', 'x' * 8193, bytes_(8192, 8193)), ('dyingtext', 'x' * 256, long(255, 256))],
            'drinks': [('name', '`$', 'Give it a name.'), ('name', 'x' * 26, long(25, 26)), ('costperlevel', '-1', WHOLE), ('drunkeness', '101', CHOOSE), ('harddrink', 'x', CHOOSE), ('remarks', 'x' * 6001, long(6000, 6001)), ('hpchance', '11', CHOOSE), ('alwayshp', '2', CHOOSE),
                       ('hppercent', '26', 'Use a whole number from -25 to 25, with no commas.'), ('hpmin', '-21', 'Use a whole number from -20 to 20, with no commas.'), ('turnmax', '6', 'Use a whole number from -5 to 5, with no commas.'), ('buffname', 'x' * 51, long(50, 51)), ('buffrounds', '0', sips),
                       ('buffrounds', '128', sips), ('buffrounds', '', sips), ('buffatkmod', '-1', below), ('buffdefmod', '1.1234567', 'Use a number under 1000000, with 6 places after the point at most.'), ('buffdmgmod', '1000000', 'Use a number under 1000000, with 6 places after the point at most.'),
                       ('buffdmgshield', 'INF', NUMBER), ('buffroundmsg', 'x' * 76, long(75, 76)), ('buffeffectmsg', 'x' * 256, long(255, 256))]}
        ids = {'mounts': lambda box: 'mount-mountbuff-' + box[5:] if box.startswith('buff_') else 'mount-' + box, 'companions': lambda box: 'companion-' + box, 'drinks': lambda box: 'drink-' + box}
        for table, cases in wrongs.items():
            thing = 1
            for box, value, why in cases:
                with self.subTest(table=table, box=box, value=value[:20]):
                    sent = value.encode('utf-8', 'surrogateescape') if '\udcff' in value else value
                    body = self.refused(self.save(browser, self.edit(table, thing, browser), **{box: sent}), {ids[table](box): why}, self.shipped[table][thing][NAMES[table]])
                    self.assertEqual(value.replace('\0', '').replace('\udcff', '?').replace('�', '?'), self.sent(body)[1][box])
            every = {}
            for box, value, why in cases:
                if '\udcff' not in value and '\0' not in value:
                    every.setdefault(box, (value, why))
            for open_it, heading in ((lambda: self.edit(table, thing, browser), self.shipped[table][thing][NAMES[table]]), (lambda: self.new(table, browser), NEW[table])):
                with self.subTest(table=table, page=heading):
                    more = {'companions': {'maxhitpoints': '0', 'maxhitpointsperlevel': '0', 'attackperlevel': '1'}, 'drinks': {'turnmin': '1', 'hpmax': '3'}}.get(table, {})
                    order = list(self.sent(open_it())[1])
                    expected = {**{box: why for box, (_, why) in every.items()}, **({'maxhitpoints': none[0], 'maxhitpointsperlevel': none[1]} if table == 'companions' else {})}
                    body = self.refused(self.save(browser, open_it(), **{box: value for box, (value, _) in every.items()}, **more), {ids[table](box): expected[box] for box in order if box in expected}, heading)
                    self.assertEqual({**{box: value for box, (value, _) in every.items()}, **more}, {box: value for box, value in self.sent(body)[1].items() if box in every or box in more})
                    # The same form, put right, is good: what was typed stays, and nothing was used up.
                    right = {box: 'Right' if box == NAMES[table] else str(self.shows(table, self.shipped[table][thing]).get(box)) for box in every}
                    hops = self.save(browser, body, **right, **({'maxhitpoints': '1'} if table == 'companions' else {}))
                    self.assertEqual(303, hops[0][1], text(hops[-1][3])[:500])
                    self.query(f"DELETE FROM {table} WHERE {NAMES[table]}='Right' AND {TABLES[table]}<>?", [thing])
                    self.back(table, thing)
            self.only()

    def test_what_two_boxes_say_together(self):
        """A companion without hit points at level 1, and a drink whose fewest is above its most: each of the two says what the other is, beside what is wrong by itself."""
        browser = self.sign_in()
        self.refused(self.save(browser, self.edit('companions', 1, browser), maxhitpoints='0', maxhitpointsperlevel='0', name=''),
                     {'companion-name': 'Give it a name.', 'companion-maxhitpoints': 'It would have none at level 1. Give it 1 at least, here or for each level.', 'companion-maxhitpointsperlevel': 'It would have none at level 1. Give it 1 at least, here or above.'}, 'Mortimer teh javelin man')
        for typed in ({'maxhitpoints': '1', 'maxhitpointsperlevel': '0'}, {'maxhitpoints': '0', 'maxhitpointsperlevel': '1'}):
            self.saved(self.save(browser, self.edit('companions', 1, browser), **typed), 'Saved: Mortimer teh javelin man.', 'companions.php')
            self.only('companions', 1, typed)
            self.back('companions', 1)
        self.refused(self.save(browser, self.edit('drinks', 3, browser), hpmin='5', turnmax='-1', name=''), {
            'drink-name': 'Give it a name.', 'drink-hpmin': 'This can\'t be above "Most hit points", which is -1.', 'drink-hpmax': 'This can\'t be below "Fewest hit points", which is 5.',
            'drink-turnmin': 'This can\'t be above "Most forest fights", which is -1.', 'drink-turnmax': 'This can\'t be below "Fewest forest fights", which is 1.'}, 'Mule Daniels')
        self.only()

    def test_a_thing_changed_meanwhile_keeps_what_was_typed(self):
        """Somebody else changed the same box, another one, a module's setting, or all of them: 409, what is stored now beside each box that differs, the line that holds
        it open, a fresh form; sent again it stands. A drink was saved over another's change until this task."""
        browser = self.sign_in()
        cases = {'mounts': (2, 'mountcostgold', 'mount-mountcostgold', 'mountcategory', 'mount-mountcategory', ('goldmine', 'entermine', '40', '50')), 'companions': (1, 'companioncostgold', 'companion-companioncostgold', 'category', 'companion-category', None),
                 'drinks': (2, 'costperlevel', 'drink-costperlevel', 'buffname', 'drink-buffname', ('racedwarf', 'servedkeg', '1', '1'))}
        for table, (thing, box, ident, other, other_ident, setting) in cases.items():
            name = self.shipped[table][thing][NAMES[table]]
            with self.subTest(table=table):
                # The same box.
                body = self.edit(table, thing, browser)
                self.query(f'UPDATE {table} SET {box}=77 WHERE {TABLES[table]}=?', [thing])
                hops = self.save(browser, body, **{box: '88'})
                self.assertEqual([409], [hop[1] for hop in hops])
                self.assertEqual((MEANWHILE, [(world.boxes(hops[-1][3])[ident]['label'], ident)]), world.refusal(hops[-1][3]))
                self.assertEqual(('Stored now: 77', '88'), (world.boxes(hops[-1][3])[ident]['why'], self.sent(hops[-1][3])[1][box]))
                self.assertTrue(next(opened for opened, _, _, inside in parts(hops[-1][3]).values() if f"id='{ident}'" in inside))
                self.whole(hops[-1][3])
                self.only(table, thing, {box: 77})
                self.saved(self.save(browser, hops[-1][3]), f'Saved: {name}.', LISTS[table])
                self.only(table, thing, {box: 88})
                self.back(table, thing)
                # Another one: it would be put back as it was, and is told.
                body = self.edit(table, thing, browser)
                self.query(f"UPDATE {table} SET {other}='' WHERE {TABLES[table]}=?", [thing])
                hops = self.save(browser, body, **{box: '88'})
                self.assertEqual([name for name in world.boxes(hops[-1][3]) if name in (ident, other_ident)], [to for _, to in world.refusal(hops[-1][3])[1]], 'in the order of the page')
                self.assertEqual('Stored now: nothing', world.boxes(hops[-1][3])[other_ident]['why'])
                self.saved(self.save(browser, hops[-1][3], **{other: ''}), f'Saved: {name}.', LISTS[table])
                self.only(table, thing, {box: 88, other: ''})
                self.back(table, thing)
                # What they stored is what was typed.
                body = self.edit(table, thing, browser)
                self.query(f'UPDATE {table} SET {box}=88 WHERE {TABLES[table]}=?', [thing])
                hops = self.save(browser, body, **{box: '88'})
                self.assertEqual((409, (SAME, [])), (hops[-1][1], world.refusal(hops[-1][3])))
                self.saved(self.save(browser, hops[-1][3]), NOTHING, LISTS[table])
                self.back(table, thing)
                if setting is None:
                    continue
                # A module's setting alone, with a box of the row typed, and with both.
                module, key, theirs, mine = setting
                body = self.edit(table, thing, browser)
                self.stored(module, table, thing, key, theirs)
                hops = self.save(browser, body, **{box: '88'})
                self.assertEqual([ident, f'{module}-{key}'], [to for _, to in world.refusal(hops[-1][3])[1]])
                self.assertEqual('Stored now: ' + ('Yes' if theirs == '1' else theirs), world.boxes(hops[-1][3])[f'{module}-{key}']['why'])
                self.assertEqual(self.shipped[table], self.table(table))
                self.saved(self.save(browser, hops[-1][3], **{f'{module}__{key}': mine}), f'Saved: {name}.', LISTS[table])
                self.only(table, thing, {box: 88}, {(module, key): mine} if mine != theirs else {}) if mine != theirs else self.assertEqual('88', str(self.table(table)[thing][box]))
                self.assertEqual(mine, self.settings()[module, table, thing, key])
                self.back(table, thing)

    def test_a_refused_value_does_not_hide_a_change_made_meanwhile(self):
        browser = self.sign_in()
        body = self.refused(self.save(browser, self.edit('mounts', 2, browser), mountcostgold='x'), {'mount-mountcostgold': WHOLE}, 'Gelding')
        self.stored('goldmine', 'mounts', 2, 'entermine', '9')
        self.query("UPDATE mounts SET mountcostgems=9 WHERE mountid=2")
        hops = self.save(browser, body, mountcostgold='5')
        self.assertEqual((409, ['mount-mountcostgems', 'mount-mountcostgold', 'goldmine-entermine']), (hops[-1][1], [to for _, to in world.refusal(hops[-1][3])[1]]))

    def test_a_form_that_is_used_missing_or_somebody_elses(self):
        """Twice, twice at once, without a token, with another's, after a sign-out: the small page with the way back, and one write."""
        browser = self.sign_in()
        for table, thing in (('mounts', 1), ('companions', 1), ('drinks', 1)):
            box = NAMES[table]
            with self.subTest(table=table):
                for open_it in (lambda: self.edit(table, thing, browser), lambda: self.new(table, browser)):
                    more = {'maxhitpoints': '1', 'maxhitpointsperlevel': '1', 'attack': '1', 'attackperlevel': '1', 'defense': '1', 'defenseperlevel': '1'} if table == 'companions' else {}
                    address, fields = self.sent(open_it())
                    fields.update({box: 'Twice', **more})
                    self.assertEqual(303, browser.request(address, fields)[0])
                    before = self.table(table)
                    self.small(self.follow(browser, address, fields), 409, EXPIRED, table)
                    self.assertEqual(before, self.table(table))
                    address, fields = self.sent(open_it())
                    fields.update({box: 'At once', **more})
                    with ThreadPoolExecutor(2) as pool:
                        answers = sorted(pool.map(lambda _: browser.request(address, fields)[0], range(2)))
                    self.assertIn(answers, ([303, 409], [302, 303]))
                    self.assertLessEqual(len(self.table(table)) - len(before), 1)
                    for change in ({'action_token': 'f' * 64}, {'action_token': ''}, None):
                        address, fields = self.sent(open_it())
                        if change is None:
                            del fields['action_token']
                        before = self.table(table)
                        self.small(self.follow(browser, address, {**fields, **more, **(change or {}), box: 'Forged'}), 409, EXPIRED, table)
                        self.assertEqual(before, self.table(table))
                other = self.sign_in(OTHER)
                address, theirs = self.sent(self.edit(table, thing, other))
                _, mine = self.sent(self.edit(table, thing, browser))
                self.small(self.follow(browser, address, {**theirs, 'csrf_token': mine['csrf_token'], box: 'Theirs'}), 409, EXPIRED, table)
                address, fields = self.sent(self.edit(table, thing, browser))
                self.assertEqual(403, self.follow(browser, address, {**fields, 'csrf_token': '0' * 64, box: 'Forged'})[-1][1])
                address, fields = self.sent(self.edit(table, thing, browser))
                later = self.sign_in()
                with self.lock:
                    self.allow(address)
                self.assertEqual(403, self.follow(later, address, {**fields, box: 'After'})[-1][1])
                self.assertEqual([], [row for row in self.table(table).values() if row[box] in ('Forged', 'Theirs', 'After')])
                browser = later

    def test_what_is_gone_what_is_not_there_and_a_failure(self):
        """404 for a thing that is gone, 400 for an address and a field there is not, 405 for a GET where a form is needed, 500 with one entry in the log and nothing
        written, the row's and its modules' settings alike: the small page with the way back."""
        browser = self.sign_in()
        for table, thing in (('mounts', 1), ('companions', 1), ('drinks', 1)):
            box, key = NAMES[table], 'drinkid' if table == 'drinks' else 'id'
            with self.subTest(table=table):
                self.small(self.open(browser, self.address(table, 'edit', 32000)), 404, GONE, table)
                base = 'runmodule.php?module=drinks&act=editor' if table == 'drinks' else LISTS[table] + '?x=1'
                for address in (f'{base}&op=nonsense', f'{base}&op[]=edit', f'{base}&op=edit&{key}=-1', f'{base}&op=edit&{key}=1x', f'{base}&op=edit&{key}=1%20OR%201=1', f'{base}&op=del', f'{base}&op=edit&{key}=4294967296', f'{base}&op=edit&{key}=1&open[]=x'):
                    self.small(self.open(browser, address), 400, ADDRESS, table)
                for op in ('save', 'del', 'activate', 'deactivate', *{'mounts': ['give'], 'companions': ['take']}.get(table, [])):
                    self.small(self.open(browser, self.address(table, op, thing)), 405, BUTTONS, table)
                for name, value in ((ACTIVE[table], '1'), ('mountbuff', 'x'), ('abilities', 'x'), ('showFormTabIndex', '1'), ('5', 'x'), ('goldmine-forged', '1'), ('nonsense-entermine', '1'), ('objid', '2')):
                    address, fields = self.sent(self.edit(table, thing, browser))
                    self.small(self.follow(browser, address, {**fields, name: value, box: 'Forged'}), 400, TAKEN, table)
                for name in (box, *{'mounts': ['goldmine-entermine'], 'drinks': ['racedwarf-servedkeg']}.get(table, [])):
                    address, fields = self.sent(self.edit(table, thing, browser))
                    del fields[name]
                    self.small(self.follow(browser, address, fields), 400, TAKEN, table)
                    address, fields = self.sent(self.edit(table, thing, browser))
                    fields[name + '[]'] = fields.pop(name)
                    self.small(self.follow(browser, address, fields), 400, TAKEN, table)
                self.only()
                self.query(f"ALTER TABLE {table} ADD CONSTRAINT editors_fixture CHECK ({box}<>'Refused')")
                try:
                    more = {'maxhitpoints': '1', 'maxhitpointsperlevel': '1', 'attack': '1', 'attackperlevel': '1', 'defense': '1', 'defenseperlevel': '1'} if table == 'companions' else {}
                    for open_it in (lambda: self.edit(table, thing, browser), lambda: self.new(table, browser)):
                        self.small(self.save(browser, open_it(), **{box: 'Refused'}, **more), 500, WRONG, table)
                        self.expected_errors += 1
                        self.only()
                finally:
                    self.query(f'ALTER TABLE {table} DROP CONSTRAINT editors_fixture')
                if table != 'companions':
                    # The row could be written and the setting can't: neither is.
                    setting = {'mounts': 'goldmine__tethermsg', 'drinks': 'racedwarf__servedkeg'}[table]
                    refused = {'mounts': 'Refused', 'drinks': '1'}[table]
                    self.query(f"ALTER TABLE module_objprefs ADD CONSTRAINT editors_fixture CHECK (NOT (objtype='{table}' AND setting='{setting.split('__')[1]}' AND objid<>{self.full[table]} AND value='{refused}'))")
                    try:
                        for open_it in (lambda: self.edit(table, thing, browser), lambda: self.new(table, browser)):
                            self.small(self.save(browser, open_it(), **{box: 'Half', setting: refused}), 500, WRONG, table)
                            self.expected_errors += 1
                            self.only()
                    finally:
                        self.query('ALTER TABLE module_objprefs DROP CONSTRAINT editors_fixture')
                body = self.edit(table, thing, browser)
                self.query(f'UPDATE {table} SET {ACTIVE[table]}=0 WHERE {TABLES[table]}=?', [thing])
                question = self.press(browser, table, thing, 'Delete')
                self.query(f'DELETE FROM {table} WHERE {TABLES[table]}=?', [thing])
                gone = self.shipped[table][thing]
                for body_, part, typed in ((body, 'op=save', {box: 'Gone'}), (question, 'op=del', {})):
                    address, fields = self.sent(body_, part)
                    with self.lock:
                        self.allow(address)
                    self.small(self.follow(browser, address, {**fields, **typed}), 404, GONE, table)
                self.query(f"INSERT INTO {table} ({','.join(gone)}) VALUES ({','.join('?' * len(gone))})", list(gone.values()))

    # The presses ----------------------------------------------------------------------------------------------------

    def press(self, browser, table, thing, label, status=200):
        """A press under a row's "More": the last page."""
        body = self.at(browser, LISTS[table])
        [address] = [to for row in listed(body) if row['at'] == self.address(table, 'edit', thing) for words, to in row['more'] if words == label]
        action, fields = self.sent(body, address)
        hops = self.follow(browser, action, fields)
        self.assertEqual(status, hops[-1][1], text(hops[-1][3])[:500])
        self.whole(hops[-1][3])
        self.pressed = (action, fields, hops)
        return hops[-1][3]

    def test_turning_one_on_and_off_says_so_by_name(self):
        browser = self.sign_in()
        for table, on, off, states, said in (('mounts', 'Sell It', 'Stop Selling', ('For sale', 'Not for sale'), ('Pony is for sale now.', "Pony isn't for sale any more.")),
                                             ('companions', 'Hire It Out', 'Stop Hiring It Out', ('For hire', 'Not for hire'), ('Mortimer teh javelin man is for hire now.', "Mortimer teh javelin man isn't for hire any more.")),
                                             ('drinks', 'Serve It', 'Stop Serving It', ('On tap', 'Off'), ('Ale is on tap now.', "Ale isn't on tap any more."))):
            with self.subTest(table=table):
                for label, line, active, state in ((off, said[1], 0, states[1]), (on, said[0], 1, states[0])):
                    body = self.press(browser, table, 1, label)
                    self.assertEqual([303, 200], [hop[1] for hop in self.pressed[2]])
                    self.assertEqual((line, LISTS[table]), (world.done(body), self.pressed[2][-1][0]))
                    self.only(table, 1, {ACTIVE[table]: active})
                    [row] = [row for row in listed(body) if row['at'] == self.address(table, 'edit', 1)]
                    self.assertEqual((state, bool(active)), (row['state'], row['good']))
                    self.assertEqual({'mounts': ['Give Me One'], 'companions': ['Take It Along'], 'drinks': []}[table] + ([off] if active else [on]) + ([] if active and table != 'drinks' else ['Delete']), [words for words, _ in row['more']])
                    # The form was for the row as it was: used, and too old.
                    with self.lock:
                        self.allow(self.pressed[0])
                    self.small(self.follow(browser, *self.pressed[:2]), 409, EXPIRED, table)
                body = self.at(browser, LISTS[table])
                action, fields = self.sent(body, self.address(table, 'deactivate', 1))
                self.query(f"UPDATE {table} SET {NAMES[table]}='Other' WHERE {TABLES[table]}=1")
                self.small(self.follow(browser, action, fields), 409, EXPIRED, table)
                self.only(table, 1, {NAMES[table]: 'Other'})
                self.back(table, 1)
                action, fields = self.sent(self.at(browser, LISTS[table]), self.address(table, 'deactivate', 1))
                self.small(self.follow(browser, action, {**fields, 'forged': '1'}), 400, TAKEN, table)
                self.only()

    def purses(self):
        """Every account's mount, gems and gold."""
        return {int(row['acctid']): (int(row['hashorse']), int(row['gems']), int(row['gold']), int(row['goldinbank'])) for row in self.query('SELECT acctid,hashorse,gems,gold,goldinbank FROM accounts')}

    def test_a_mounts_delete_pays_each_owner_its_price_once(self):
        """With nobody, one, two and the staff member's own: the question says what each gets, and then every gem and gold piece of every account is what it was but for that. With an
        owner more since the question, twice, and twice at once, nobody is paid again."""
        browser = self.sign_in()
        price = '7 gems and 1,234 gold to the bank'
        thing = self.full['mounts']
        keeps = "An owner keeps the mount's buff until it wears off or the next new day."
        rows = {'mounts': self.shipped['mounts'][thing]}
        for owners, line in (((), 'Nobody owns it.'), ((OWNER,), f'Its 1 owner loses it and gets its full price back: {price}.'), ((OWNER, SECOND), f'Each of its 2 owners loses it and gets its full price back: {price}.'),
                             ((STAFF,), f'Its 1 owner loses it and gets its full price back: {price}.'), ((STAFF, OWNER, SECOND), f'Each of its 3 owners loses it and gets its full price back: {price}.')):
            with self.subTest(owners=owners):
                for n, login in enumerate((STAFF, OWNER, SECOND)):
                    self.query('UPDATE accounts SET hashorse=?,gems=?,gold=?,goldinbank=? WHERE acctid=?', [thing if login in owners else 1 if login == SECOND else 0, 5 + n, 50 + n, 500 + n, self.accounts[login]])
                browser = self.sign_in()
                body = self.press(browser, 'mounts', thing, 'Delete')
                before = self.purses()
                self.assertEqual(('Mounts', ('mounts.php', 'Mounts')), (world.title(body), world.way(body)))
                question = staff.QUESTION.search(body)[1]
                self.assertEqual(['Delete Beast 雪 <i>x</i>?', 'Beasts & birds', 'It is deleted for good, with its settings for modules.', line, *([keeps] if owners else [])],
                                 [' '.join(u(re.sub(r'<[^>]*>', '', part)).split()) for part in re.findall(r'<(?:h2|p)\b[^>]*>(.*?)</(?:h2|p)>', question, re.S)])
                self.assertEqual(('Delete the mount', 'mounts.php'), (text(re.search(r'<button [^>]*>(.*?)</button>', question)[1]), u(re.search(r'<a class=\'button\' href="([^"]*)">Cancel</a>', question)[1])))
                self.only()
                action, fields = self.sent(body, 'op=del')
                self.saved(self.follow(browser, action, fields), 'Deleted: Beast 雪 <i>x</i>.', 'mounts.php')
                paid = {self.accounts[login] for login in owners}
                self.assertEqual({i: (0, gems + 7, gold, bank + 1234) if i in paid else (horse, gems, gold, bank) for i, (horse, gems, gold, bank) in before.items()}, self.purses())
                self.assertEqual({i: r for i, r in self.shipped['mounts'].items() if i != thing}, self.table('mounts'))
                self.assertEqual({key: value for key, value in self.prefs.items() if key[1:3] != ('mounts', thing)}, self.settings())
                after = self.purses()
                with self.lock:
                    self.allow(action)
                self.small(self.follow(browser, action, fields), 404, GONE, 'mounts')
                self.assertEqual(after, self.purses())
                row = rows['mounts']
                self.query(f"INSERT INTO mounts ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
                for key, value in self.prefs.items():
                    if key[1:3] == ('mounts', thing):
                        self.stored(*key, value)
        # An owner more, and one fewer, since the question.
        for login, horse in ((OWNER, thing), (OWNER, 0)):
            self.query('UPDATE accounts SET hashorse=? WHERE acctid=?', [thing - horse, self.accounts[login]])
            body = self.press(browser, 'mounts', thing, 'Delete')
            self.query('UPDATE accounts SET hashorse=? WHERE acctid=?', [horse, self.accounts[login]])
            before = self.purses()
            self.small(self.follow(browser, *self.sent(body, 'op=del')), 409, EXPIRED, 'mounts')
            self.assertEqual((before, self.shipped['mounts']), (self.purses(), self.table('mounts')))
        # Twice at once.
        self.query('UPDATE accounts SET hashorse=? WHERE acctid IN (?,?)', [thing, self.accounts[OWNER], self.accounts[SECOND]])
        body = self.press(browser, 'mounts', thing, 'Delete')
        before = self.purses()
        action, fields = self.sent(body, 'op=del')
        with ThreadPoolExecutor(2) as pool:
            answers = sorted(pool.map(lambda _: browser.request(action, fields)[0], range(2)))
        self.assertIn(answers, ([303, 404], [303, 409], [302, 303]))
        paid = {self.accounts[OWNER], self.accounts[SECOND]}
        self.assertEqual({i: (0, gems + 7, gold, bank + 1234) if i in paid else (horse, gems, gold, bank) for i, (horse, gems, gold, bank) in before.items()}, self.purses())

    def test_a_companions_and_a_drinks_delete(self):
        """Titled by the name, with the line it had; a companion's only once it's off, a drink's whether it is on tap or not; a wrong answer and an old form delete nothing."""
        browser = self.sign_in()
        for table, thing, name, kind, line, button in (('companions', self.full['companions'], "Pal O'Reilly 雪 <b>x</b>", ['Friends & foes'], 'It is deleted for good, with its settings for modules: nobody can hire it again. Players who have it as a companion now keep it.', 'Delete the companion'),
                                                       ('drinks', self.full['drinks'], "O'Reilly 雪", [], 'It is deleted for good, with its settings for modules: the inn no longer serves it.', 'Delete the drink'),
                                                       ('drinks', 1, 'Ale', [], 'It is deleted for good, with its settings for modules: the inn no longer serves it.', 'Delete the drink')):
            with self.subTest(table=table, thing=thing):
                body = self.press(browser, table, thing, 'Delete')
                question = staff.QUESTION.search(body)[1]
                self.assertEqual([f'Delete {name}?', *kind, line], [part for part in (' '.join(u(re.sub(r'<[^>]*>', '', part)).split()) for part in re.findall(r'<(?:h2|p)\b[^>]*>(.*?)</(?:h2|p)>', question, re.S)) if part])
                self.assertEqual(button, text(re.search(r'<button [^>]*>(.*?)</button>', question)[1]))
                action, fields = self.sent(body, 'op=del')
                hops = self.follow(browser, action, {**fields, 'confirmed': 'yes'})
                self.assertEqual((400, 'That answer is not one the question offered. Nothing was changed.'), (hops[-1][1], flat(staff.SMALL.search(hops[-1][3])[2])))
                body = self.press(browser, table, thing, 'Delete')
                self.query(f'UPDATE {table} SET {ACTIVE[table]}=1-{ACTIVE[table]} WHERE {TABLES[table]}=?', [thing])
                self.small(self.follow(browser, *self.sent(body, 'op=del')), 409, EXPIRED, table)
                self.back(table, thing)
                before = self.table(table)
                body = self.press(browser, table, thing, 'Delete')
                action, fields = self.sent(body, 'op=del')
                self.saved(self.follow(browser, action, fields), f'Deleted: {name}.', LISTS[table])
                self.assertEqual({i: r for i, r in before.items() if i != thing}, self.table(table))
                self.assertEqual({key: value for key, value in self.prefs.items() if key[1:3] != (table, thing)}, self.settings())
                row = self.shipped[table][thing]
                self.query(f"INSERT INTO {table} ({','.join(row)}) VALUES ({','.join('?' * len(row))})", list(row.values()))
                self.back(table, thing)
        self.assertNotIn('Delete', [words for row in listed(self.at(browser, 'companions.php')) if row['good'] for words, _ in row['more']])

    def mine(self):
        """The staff member's mount, buffs, companions and purse."""
        [row] = self.query('SELECT hashorse,bufflist,companions,gems,gold,goldinbank FROM accounts WHERE acctid=?', [self.accounts[STAFF]])
        return row

    def test_give_me_one_says_what_came_and_what_went(self):
        """With no mount, with another, with the same one, with one whose row is gone, and with one whose buff the game refuses."""
        browser = self.sign_in()
        purse = {key: self.mine()[key] for key in ('gems', 'gold', 'goldinbank')}
        full = 'Beast 雪 <i>x</i>'
        for thing, line in ((3, 'You have the Stallion now.'), (1, 'You have the Pony now. Your Stallion is gone.'), (1, 'You have the Pony now.'), (self.full['mounts'], f'You have the {full} now. Your Pony is gone.')):
            with self.subTest(thing=thing, line=line):
                body = self.press(browser, 'mounts', thing, 'Give Me One')
                self.assertEqual(([303, 200], line), ([hop[1] for hop in self.pressed[2]], world.done(body)))
                now = self.mine()
                self.assertEqual((str(thing), purse), (str(now['hashorse']), {key: now[key] for key in purse}))
                buff = unphp(self.shipped['mounts'][thing]['mountbuff'])
                self.assertIn(f's:5:"mount";a:', now['bufflist'])
                self.assertIn(f's:4:"name";s:{len(buff["name"].encode())}:"{buff["name"]}"', now['bufflist'])
                self.small(self.follow(browser, *self.pressed[:2]), 409, EXPIRED, 'mounts')
                self.only()
        self.query('UPDATE accounts SET hashorse=99 WHERE acctid=?', [self.accounts[STAFF]])
        self.assertEqual('You have the Gelding now.', world.done(self.press(browser, 'mounts', 2, 'Give Me One')))
        before = self.mine()
        self.query("UPDATE mounts SET mountbuff='garbage' WHERE mountid=1")
        self.press(browser, 'mounts', 1, 'Give Me One', 500)
        self.small(self.pressed[2], 500, WRONG, 'mounts')
        self.expected_errors += 1
        self.assertEqual(before, self.mine())

    def test_take_it_along_says_who_comes(self):
        """With nobody along, with the same one again, with another where one is all a player may have, and where two are; and with one the game refuses."""
        browser = self.sign_in()
        along = lambda: re.findall(r's:\d+:"([^"]*)";a:\d+:\{s:11:"companionid"', self.mine()['companions'])
        purse = {key: self.mine()[key] for key in ('hashorse', 'bufflist', 'gems', 'gold', 'goldinbank')}
        for thing, line, there in ((2, 'Florenz comes along with you now.', ['Florenz']), (2, 'Florenz comes along with you now.', ['Florenz']),
                                   (1, "Mortimer teh javelin man can't come along: you have as many companions as a player may have. Nothing was changed.", ['Florenz'])):
            body = self.press(browser, 'companions', thing, 'Take It Along')
            self.assertEqual(([303, 200], line, there), ([hop[1] for hop in self.pressed[2]], world.done(body), along()))
            self.small(self.follow(browser, *self.pressed[:2]), 409, EXPIRED, 'companions')
        self.setting('companionsallowed', '2')
        self.assertEqual('Mortimer teh javelin man comes along with you now.', world.done(self.press(browser, 'companions', 1, 'Take It Along')))
        self.assertEqual(['Florenz', 'Mortimer teh javelin man'], along())
        self.assertIn('s:12:"maxhitpoints";i:25;', self.mine()['companions'])
        before = self.mine()
        self.assertEqual(purse, {key: before[key] for key in purse})
        for column, value in (('abilities', 'garbage'), ('maxhitpoints', 0)):
            self.query(f"UPDATE companions SET {column}=?,maxhitpointsperlevel=0 WHERE companionid=3", [value])
            self.press(browser, 'companions', 3, 'Take It Along', 500)
            self.small(self.pressed[2], 500, WRONG, 'companions')
            self.expected_errors += 1
            self.assertEqual(before, self.mine())

    # The lists and the hooks ----------------------------------------------------------------------------------------

    def test_what_the_lists_say(self):
        """The kinds and the rows in the order they had, and each row's words: the price, forest fights, owners, the state, a place there isn't, what "More" has."""
        browser = self.sign_in()
        body = self.at(browser, 'mounts.php')
        self.assertEqual(('Mounts', True), (world.title(body), '<a class="button rz-button-primary rz-titleact" href="mounts.php?op=add">Add One</a>' in body))
        self.assertEqual([('Beasts & birds', 'Beast 雪 <i>x</i>', ['7 gems and 1,234 gold, 2 fewer forest fights a day. No owner.'], 'Not for sale', 'Travel: 2, Darkhorse: 1.'), ('Horses', 'Pony', ['6 gems, 1 more forest fight a day. No owner.'], 'For sale', 'Travel: 0, Darkhorse: 0.'),
                          ('Horses', 'Gelding', ['10 gems, 2 more forest fights a day. No owner.'], 'For sale', 'Travel: 0, Darkhorse: 0.'), ('Horses', 'Stallion', ['16 gems, 3 more forest fights a day. No owner.'], 'For sale', 'Travel: 0, Darkhorse: 0.')],
                         [(row['kind'], row['name'], row['lines'], row['state'], row['said']) for row in listed(body)])
        self.assertIn('To delete one, stop selling it first. Anyone who owns it then gets the whole price back.', text(body))
        self.assertNotIn('This page', text(body))
        self.query("UPDATE mounts SET mountname=' `$ ',mountcostgems=0,mountforestfights=0,mountlocation='Atlantis',mountcategory='' WHERE mountid=1")
        self.query('UPDATE mounts SET mountcostgems=1,mountforestfights=-1 WHERE mountid=2')
        self.query('UPDATE mounts SET mountcostgems=0,mountcostgold=1000 WHERE mountid=3')
        owners = [STAFF, OTHER, OWNER, SECOND, HOSTESS, GUEST, RIDER]
        self.query('UPDATE accounts SET hashorse=3 WHERE acctid IN (' + ','.join('?' * 7) + ')', [self.accounts[login] for login in owners])
        self.query('UPDATE accounts SET hashorse=2 WHERE acctid=?', [self.accounts[OWNER]])
        rows = {row['at'].split('id=')[1]: row for row in listed(self.at(browser, 'mounts.php'))}
        self.assertEqual(('No Kind', 'No name', ['Free. No owner.', 'Available nowhere: Atlantis is not a place in this game.']), tuple(rows['1'][key] for key in ('kind', 'name', 'lines')))
        self.assertEqual((['1 gem, 1 fewer forest fight a day. 1 owner.'], 'Its owner: Farmboy EditorsOwner Travel: 0, Darkhorse: 0.'), (rows['2']['lines'], rows['2']['said']))
        first = sorted((login for login in owners if login != OWNER), key=str.lower)
        self.assertEqual((['1,000 gold, 3 more forest fights a day. 6 owners.'], 'Its owners: ' + ' '.join(f'Farmboy {login}' for login in first[:5]) + ' and 1 more Travel: 0, Darkhorse: 0.'), (rows['3']['lines'], rows['3']['said']))
        self.assertEqual([f'user.php?op=edit&userid={self.accounts[login]}' for login in first[:5]], [u(to) for to in re.findall(r'<li><a href="([^"]*)">', rows['3']['rest'])])
        # The address with every owner stays allowed from the list, and answers as before.
        status, headers, xml = browser.request('mounts.php?op=xml&id=3')
        self.assertEqual((200, 6), (status, xml.count('<name name=')))
        self.assertTrue(headers['Content-Type'].startswith('text/xml'))
        # Who may not open accounts reads the names without a link.
        rider = self.sign_in(RIDER)
        rows = {row['at'].split('id=')[1]: row for row in listed(self.at(rider, 'mounts.php'))}
        self.assertNotIn('<a ', rows['3']['rest'])
        self.assertIn('Farmboy EditorsHostess', rows['3']['said'])
        for number, words in ((1234, '1,234 owners'),):
            self.assertIn(words, self.php_eval("chdir(getenv('ROOT')); define('RESURRECTION_ENTRY', true); function sprintf_translate(...$a){ return sprintf(...$a); } echo sprintf_translate('%s owners', number_format(" + str(number) + "));"))
        body = self.at(browser, 'companions.php')
        self.assertEqual([('Friends & foes', "Pal O'Reilly 雪 <b>x</b>", ['1 gem.'], 'Not for hire'), ('Healer', 'Florenz', ['3 gems and 1,000 gold.'], 'For hire'), ('Knight', 'Mortimer teh javelin man', ['4 gems and 573 gold.'], 'For hire'), ('Wild Beasts', 'Grizzly Bear', ['4 gems and 600 gold.'], 'For hire')],
                         [(row['kind'], row['name'], row['lines'], row['state']) for row in listed(body)])
        self.turn('cities', 'racedwarf', on=False)
        self.assertEqual(['4 gems and 600 gold.', f'Available nowhere: {self.dwarves} is not a place in this game.'], next(row['lines'] for row in listed(self.at(browser, 'companions.php')) if row['name'] == 'Grizzly Bear'))
        body = self.at(browser, DRINKS)
        self.assertEqual([('', 'Ale', ['10 gold a level, 33 of 100 drunk.'], 'On tap'), ('', 'Habanero Martini', ['15 gold a level, 50 of 100 drunk. Hard drink.'], 'On tap'), ('', 'Mule Daniels', ['25 gold a level, 50 of 100 drunk. Hard drink.'], 'On tap'),
                          ('', "O'Reilly 雪", ['12 gold a level, 0 of 100 drunk. Hard drink.'], 'Off')], [(row['kind'], row['name'], row['lines'], row['state']) for row in listed(body)])
        self.assertIn('>Drinks</', re.search(r'<nav class="rz-staffnav".*?</nav>', body, re.S)[0])
        self.assertNotIn('Drink Editor', body)
        for table, none in (('mounts', 'There are no mounts.'), ('companions', 'There are no companions.'), ('drinks', 'There are no drinks.')):
            self.query(f'DELETE FROM {table}')
            body = self.at(browser, LISTS[table])
            self.assertEqual((none, []), (flat(world.main(body)), listed(body)))

    def test_what_each_line_holds(self):
        """The lines of each page, in their order, each with what it holds in words, the first alone open."""
        browser = self.sign_in()
        said = lambda table, thing: {name: part[1] for name, part in parts(self.edit(table, thing, browser)).items()}
        self.assertEqual({'The Mount': 'Pony, Horses, sold everywhere', 'Price': '6 gems, and 20 gold a level to feed', 'Each New Day': '1 more forest fight. 3 of 3 written', 'In a Fight': 'Pony Attack: hits 1.2 times as hard, for 20 rounds', 'What It Says': '1 of 5 written',
                          'Dark Horse Tavern': 'Can this mount find the tavern: No', 'Gold Mine': 'Nothing set', 'Multiple Cities': 'How many free travels does this mount give? 0'}, said('mounts', 1))
        self.assertEqual({'The Mount': f'Beast 雪 <i>x</i>, Beasts & birds, sold in {self.village}', 'Price': '7 gems and 1,234 gold from 3 dragon kills on, and 11 gold a level to feed', 'Each New Day': '2 fewer forest fights. 3 of 3 written',
                          'In a Fight': "Beast's Fury: can't be hurt, hits 1.3 times as hard, defends 0.9 times as well, loses 2 hit points a round, 3 extra blows a round, gets back 0.5 of the damage done, turns back 0.25 of the damage taken, the foe does 0.8 times the damage, "
                                        'the foe hits 0.75 times as hard, the foe defends 1.1 times as well, for 15 rounds', 'What It Says': '5 of 5 written', 'Dark Horse Tavern': 'Can this mount find the tavern: Yes',
                          'Gold Mine': 'Chance of entering mine: 90. Message when mount is tethered: It <i>waits</i>.', 'Multiple Cities': 'How many free travels does this mount give? 2'}, said('mounts', self.full['mounts']))
        self.assertEqual({'The Companion': f'Florenz, Healer, for hire in {self.village}', 'Price': '3 gems and 1,000 gold', 'Strength': '15 hit points and 10 a level, 1 attack and 1 a level, 5 defense and 5 a level', 'What It Does': 'Heals up to 2 hit points a round',
                          'Rules': "Can die, can be healed, goes to the Shades, doesn't fight players, doesn't fight masters", 'What It Says': '2 of 2 written'}, said('companions', 2))
        self.assertEqual({'The Drink': '10 gold a level, 33 of 100 drunk', 'Hit Points': '2 times in 3, heals 10%', 'Forest Fights': '1 time in 3, 1 more', 'In a Fight': 'Buzz: hits 1.25 times as hard, for 10 rounds', 'What It Says': '2 of 5 written',
                          'Multiple Cities': 'Is this drink served in the capital? Yes', 'Race - Dwarf': 'Is this drink served in the dwarven inn? No'}, said('drinks', 1))
        self.assertEqual(['15 gold a level, 50 of 100 drunk. Hard drink', 'Every time, hurts up to 5 or heals up to 15', 'Every time, up to 1 fewer or 1 more', 'Hot Hands: hits 1.1 times as hard, defends 0.9 times as well, does 1.5 times the damage, for 12 rounds'], list(said('drinks', 2).values())[:4])
        self.assertEqual(['2 times in 5, hurts 1 to 10', '3 times in 5, 1 to 3 more', 'Mulekick: does 1.3 times the damage, turns back 1.3 of the damage taken, for 15 rounds', '5 of 5 written'], list(said('drinks', 3).values())[1:5])
        self.assertEqual(['Every time, hurts 7%', 'Every time, up to 2 fewer or 2 more', 'Fizz <i>x</i>: hits (by a formula) times as hard, defends 0.9 times as well, turns back 0.123456 of the damage taken, all day'], list(said('drinks', self.full['drinks']).values())[1:4])
        for table in TABLES:
            for body in (self.edit(table, 1, browser), self.new(table, browser)):
                self.assertEqual([True] + [False] * (len(parts(body)) - 1), [part[0] for part in parts(body).values()])
                there = world.boxes(body)
                self.assertEqual(len(there), len({box['label'] for box in there.values()}), 'one label each')
                self.assertEqual([], [name for name, box in there.items() if not box['help'] and name.split('-')[0] in ('mount', 'companion', 'drink')])

    def test_a_place_there_is_not_stays_until_another_is_chosen(self):
        browser = self.sign_in()
        for table, column, ident in (('mounts', 'mountlocation', 'mount-mountlocation'), ('companions', 'companionlocation', 'companion-companionlocation')):
            for place, named in (('Atlantis', 'Atlantis'), ('', '(no place)')):
                self.query(f'UPDATE {table} SET {column}=? WHERE {TABLES[table]}=1', [place])
                body = self.edit(table, 1, browser)
                self.assertEqual((place, f'Available nowhere: {named} is not a place in this game', True), world.options(body, ident)[0])
                self.assertEqual(f'Stored as {named}, which no player can reach here: choose a place this game has. Saving keeps it until you do.', world.boxes(body)[ident]['help'])
                self.saved(self.save(browser, body), NOTHING, LISTS[table])
                self.assertEqual(place, self.table(table)[1][column])
                self.saved(self.save(browser, self.edit(table, 1, browser), **{column: 'all'}), f'Saved: {self.shipped[table][1][NAMES[table]]}.', LISTS[table])
                self.assertEqual('all', self.table(table)[1][column])

    def test_the_hooks_are_asked_as_before(self):
        """mountfeatures once for each mount with its number and its forest fights, stablelocs and camplocs with the village, and alter-companion with the companion at the
        staff member's level; what a module adds to a mount's features is said in its row as text, and what it changes of a companion comes along."""
        browser = self.sign_in()
        self.host()

        def asked(address):
            marker = self.log_marker()
            body = self.at(browser, address)
            return body, [json.loads(row['message']) for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='fixturehook' ORDER BY logid", [marker])]
        body, hooks = asked('mounts.php')
        features = [args for hook, args in hooks if hook == 'mountfeatures']
        self.assertEqual([{'id': str(ident), 'features': {'FF': str(self.shipped['mounts'][ident]['mountforestfights'])}} for ident in (self.full['mounts'], 1, 2, 3)],
                         [{'id': str(args['id']), 'features': {key: str(value) for key, value in args['features'].items() if key == 'FF'}} for args in features])
        self.assertEqual([['id', 'features']] * 4, [list(args) for args in features])
        self.assertEqual('Travel: 0, Darkhorse: 0, Shoes: <i>four</i>.', next(row['said'] for row in [{**row, 'said': ' '.join(u(re.sub(r'<[^>]*>', ' ', row['rest'])).split())} for row in listed(body)] if row['name'] == 'Pony'))
        places = [args for hook, args in hooks if hook == 'stablelocs']
        self.assertTrue(places and all(args[self.village].endswith(self.village) for args in places))
        self.assertTrue([args for hook, args in asked('companions.php')[1] if hook == 'camplocs'])
        self.assertTrue([args for hook, args in asked('mounts.php?op=edit&id=1')[1] if hook == 'stablelocs'])
        marker = self.log_marker()
        self.press(browser, 'companions', 1, 'Take It Along')
        [args] = [json.loads(row['message'])[1] for row in self.query("SELECT message FROM gamelog WHERE logid>? AND category='fixturehook' AND message LIKE '%alter-companion%'", [marker])]
        row = self.shipped['companions'][1]
        self.assertEqual({**{key: str(value) for key, value in row.items()}, 'attack': '7', 'defense': '3', 'maxhitpoints': '40', 'hitpoints': '40'}, {key: str(value) for key, value in args.items()})
        self.assertIn('s:6:"attack";i:107;', self.mine()['companions'])

    def test_what_was_saved_is_what_players_meet(self):
        """The stables, the camp and the bar have a thing as it was saved, and what a player owns already stays what it is."""
        browser = self.sign_in()
        self.query('UPDATE accounts SET hashorse=1,gems=100,gold=100000,location=?,level=1 WHERE acctid=?', [self.village, self.accounts[OWNER]])
        self.saved(self.save(browser, self.edit('mounts', 3, browser), mountname='Charger', mountcostgems='3', mountforestfights='-1', buff_rounds='7'), 'Saved: Charger.', 'mounts.php')
        self.saved(self.save(browser, self.edit('companions', 2, browser), name='Florence', companioncostgold='5', maxhitpoints='100'), 'Saved: Florence.', 'companions.php')
        player = self.sign_in(OWNER)
        body = text(self.at(player, 'stables.php'))
        self.assertIn('Charger', body)
        self.assertIn('1 fewer forest fight a day. Fights beside you for 7 rounds.', ' '.join(body.split()))
        body = ' '.join(text(self.at(player, 'mercenarycamp.php')).split())
        self.assertRegex(body, r'Florence.*?Healer\. .*?110')
        self.assertEqual('1', str(self.query('SELECT hashorse FROM accounts WHERE acctid=?', [self.accounts[OWNER]])[0]['hashorse']))
        for table, thing in (('mounts', 3), ('companions', 2)):
            self.back(table, thing)

    def test_a_mount_with_an_effect_and_no_words_for_it_lets_its_owner_fight(self):
        """Hit points a round, extra blows, hit points for damage done and damage turned back, each with nothing written for it: until this task the yard answered such a mount's owner "Training unavailable." and the first round in the forest was
        the page of an error. The three texts are stored with it, empty."""
        was = self.query('SELECT level,experience,hitpoints,maxhitpoints,attack,defense,alive,badguy,seenmaster,specialinc,turns,gems,gold FROM accounts WHERE acctid=?', [self.accounts[STAFF]])[0]
        self.addCleanup(self.query, 'UPDATE accounts SET ' + ','.join(f'{column}=?' for column in was) + ' WHERE acctid=?', [*was.values(), self.accounts[STAFF]])
        for effect in ({'regen': '2'}, {'minioncount': '2', 'maxbadguydamage': '3'}, {'lifetap': '0.5'}, {'damageshield': '0.5'}):
            with self.subTest(effect=effect):
                browser = self.sign_in()
                self.saved(self.save(browser, self.edit('mounts', 1, browser), buff_rounds='-1', **{'buff_' + key: value for key, value in effect.items()}), 'Saved: Pony.', 'mounts.php')
                buff = unphp(self.table('mounts')[1]['mountbuff'])
                self.assertEqual({'rounds': '-1', **effect, 'effectmsg': '', 'effectnodmgmsg': '', 'effectfailmsg': ''}, {key: buff[key] for key in ('rounds', *effect, 'effectmsg', 'effectnodmgmsg', 'effectfailmsg')})
                self.press(browser, 'mounts', 1, 'Give Me One')
                self.query("UPDATE accounts SET level=5,experience=100000,hitpoints=400,maxhitpoints=500,attack=1,defense=30,alive=1,badguy='',seenmaster=0,specialinc='' WHERE acctid=?", [self.accounts[STAFF]])
                body = self.at(browser, 'train.php')
                self.assertNotIn('unavailable', body)
                action, fields = self.sent(body, 'train.php?op=challenge')
                body = self.follow(browser, action, fields)[-1][3]
                for turn in range(3):
                    forms = Forms()
                    forms.feed(body)
                    action, fields = next((action, fields) for action, fields in forms.forms if 'op=fight' in action)
                    hops = self.follow(browser, action, fields)
                    self.assertEqual(200, hops[-1][1], text(hops[-1][3])[:300])
                    body = hops[-1][3]
                    if 'op=fight' not in body:
                        break
                self.assertIn('s:5:"mount"', self.query('SELECT bufflist FROM accounts WHERE acctid=?', [self.accounts[STAFF]])[0]['bufflist'])
                self.back('mounts', 1)

    # Who may, and the frames ----------------------------------------------------------------------------------------

    def test_who_may_open_and_press_what(self):
        """Each flag alone, and the drinks' own preference: the pages it opens and the presses it may make are the ones it had, the settings of a drink among them. The
        megauser's flag has the accounts' with it (common.php)."""
        pages = {table: [LISTS[table], self.address(table, 'edit', 1), self.address(table, 'add')] for table in TABLES}
        settings = {'mounts': 'mounts.php?op=edit&subop=module&id=1&module=goldmine', 'companions': 'companions.php?op=edit&subop=module&id=1&module=goldmine', 'drinks': 'runmodule.php?module=drinks&act=editor&drinkid=1&op=edit&subop=module&editmodule=racedwarf'}
        presses = {table: [self.address(table, op, 1) for op in ('save', 'del', 'activate', 'deactivate', *{'mounts': ['give'], 'companions': ['take']}.get(table, []))] + [settings[table].replace('op=edit', 'op=save')] for table in TABLES}
        prefer = lambda value: self.query("UPDATE module_userprefs SET value=? WHERE modulename='drinks' AND setting='canedit' AND userid=?", [value, self.accounts[HOSTESS]])
        try:
            for flag, prefers, opens in (('SU_EDIT_MOUNTS', '0', ('mounts', 'companions')), ('SU_EDIT_USERS', '0', ('drinks',)), (None, '1', ('drinks',)), (None, '0', ()), ('SU_EDIT_CREATURES', '0', ()), ('SU_EDIT_EQUIPMENT', '0', ()), ('SU_MANAGE_MODULES', '0', ()),
                                         ('SU_EDIT_CONFIG', '0', ()), ('SU_MEGAUSER', '0', ('drinks',)), ('SU_EDIT_MOUNTS', '1', ('mounts', 'companions', 'drinks'))):
                self.query('UPDATE accounts SET superuser=? WHERE acctid=?', [self.flags[flag] if flag else 0, self.accounts[HOSTESS]])
                prefer(prefers)
                browser = self.sign_in(HOSTESS)
                with self.subTest(flag=flag, prefers=prefers):
                    for table in TABLES:
                        for address in (*pages[table], settings[table]):
                            hops = self.open(browser, address)
                            self.assertEqual(200 if table in opens else 403, hops[-1][1], address)
                            if table not in opens:
                                self.assertEqual('This action is not authorized.', hops[-1][3], address)
                        for address in presses[table]:
                            with self.lock:
                                self.allow(address, HOSTESS)
                            status, _, body = browser.request(address, {NAMES[table]: 'Forged', 'confirmed': '1', 'servedkeg': '1', 'racedwarf-servedkeg': '1'})
                            if table in opens:
                                self.assertIn(status, (400, 403), address)
                                self.assertNotIn('This action is not authorized.', body)
                            else:
                                self.assertEqual((403, 'This action is not authorized.'), (status, body), address)
        finally:
            prefer('1')
            self.query('UPDATE accounts SET superuser=0 WHERE acctid=?', [self.accounts[HOSTESS]])
        self.only()

    def test_a_player_who_may_edit_drinks_has_whole_pages_in_their_own_frame(self):
        """No staff flag: the player's frame, with the staff's styles, the way out among its links, and everything the editor does."""
        browser = self.sign_in(HOSTESS)
        body = self.at(browser, DRINKS)
        self.assertNotIn('rz-staffnav', body)
        self.assertEqual(1, len(re.findall(r'<link rel="stylesheet" href="assets/ui/staff\.css\?v=[^"]+">', body)))
        self.assertLess(body.index('staff.css'), body.index('<body'))
        self.assertIn('>Add One</a>', world.main(body))
        self.assertIn('href="village.php', body)
        self.assertEqual(4, len(listed(body)))
        body = self.at(browser, self.address('drinks', 'edit', 1))
        self.assertEqual(('Ale', 1, 0), (world.title(body), body.count('assets/ui/staff.css'), body.count('This page')))
        # The way out is the list, once, and the village stays among the links.
        way = lambda body: (re.sub(r'&c=[-0-9]+', '', world.way(body)[0]), world.way(body)[1])
        self.assertEqual((DRINKS, 'Drinks'), way(body))
        there = r'href="runmodule\.php\?module=drinks&amp;act=editor&amp;admin=true[^"]*"'
        self.assertEqual((1, 1), (len(re.findall(r'<a class="rz-wayout" ' + there, body)), len(re.findall(r'<div class="rz-navout"><a ' + there, body))))
        self.assertIn('href="village.php', body)
        self.assertEqual((DRINKS, 'Drinks'), way(self.press(browser, 'drinks', 1, 'Delete')))
        body = self.at(browser, self.address('drinks', 'edit', 1))
        body = self.refused(self.save(browser, body, costperlevel='x', name=''), {'drink-name': 'Give it a name.', 'drink-costperlevel': WHOLE}, 'Ale')
        self.assertEqual(1, body.count('assets/ui/staff.css'))
        self.saved(self.save(browser, body, costperlevel='11', name='Ale', racedwarf__servedkeg='1'), 'Saved: Ale.', DRINKS)
        self.only('drinks', 1, {'costperlevel': 11}, {('racedwarf', 'servedkeg'): '1'})
        self.assertEqual(200, self.pressed_all(browser))
        address, fields = self.sent(self.edit('drinks', 1, browser))
        self.query("UPDATE module_userprefs SET value='0' WHERE modulename='drinks' AND setting='canedit' AND userid=?", [self.accounts[HOSTESS]])
        try:
            self.assertEqual((403, 'This action is not authorized.'), browser.request(address, {**fields, 'costperlevel': '1'})[::2])
        finally:
            self.query("UPDATE module_userprefs SET value='1' WHERE modulename='drinks' AND setting='canedit' AND userid=?", [self.accounts[HOSTESS]])

    def pressed_all(self, browser):
        """A drink turned off and on, and asked about, in the frame the browser has."""
        self.assertEqual("Ale isn't on tap any more.", world.done(self.press(browser, 'drinks', 1, 'Stop Serving It')))
        self.assertEqual('Ale is on tap now.', world.done(self.press(browser, 'drinks', 1, 'Serve It')))
        body = self.press(browser, 'drinks', 1, 'Delete')
        self.assertIn('Delete Ale?', text(body))
        self.assertEqual(1, body.count('assets/ui/staff.css'))
        return self.pressed[2][-1][1]

    def test_an_older_template_and_the_safe_frame_have_whole_pages(self):
        """With a host's own copy of an older template, and with one that is refused: the first press, the way out, every box, a refused save and a done one, for staff and
        for the player with the drinks' preference."""
        for frame in (lambda: self.older_template('wayout|staff|pagenav', 5), self.safe_frame):
            with frame():
                for login, tables in ((STAFF, TABLES), (HOSTESS, ('drinks',))):
                    browser = self.sign_in(login)
                    for table in tables:
                        with self.subTest(login=login, table=table):
                            body = self.at(browser, LISTS[table])
                            self.assertIn('>Add One</a>', body)
                            self.assertEqual(4, len(listed(body)))
                            body = self.edit(table, 1, browser)
                            self.assertIn(html.escape(LISTS[table]), body)
                            self.assertGreater(len(world.boxes(body)), 20)
                            self.refused(self.save(browser, body, **{NAMES[table]: ''}), {{'mounts': 'mount-mountname', 'companions': 'companion-name', 'drinks': 'drink-name'}[table]: 'Give it a name.'}, self.shipped[table][1][NAMES[table]])
                            self.saved(self.save(browser, self.edit(table, 1, browser)), NOTHING, LISTS[table])


if __name__ == '__main__':
    unittest.main()
