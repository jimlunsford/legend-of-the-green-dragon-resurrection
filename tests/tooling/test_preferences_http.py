"""Preferences (maintenance task 73; docs/UI-DESIGN-SPEC.md, "Preferences"), played over HTTP as a player plays it.

- The page: its parts, what each is set to, the one that stands open, and that opening it changes nothing.
- Each part saved, refused for each of its reasons, sent twice at once, and sent with a field of another part or of nobody's: the
  account before and after, column by column, and every other preference the same.
- About You at 255 letters and one more, of every kind; blocked by the staff.
- The password and the address: each answer; the current password's limits, which are sign-in's; and that a password is on no
  page, kept page, session file, log or debug line.
- One language and more, staff and not, the living and the dead, deleting a character, a module's own preferences.
- What was typed is not on the kept page, the return page or a link; a host's own older template and the safe frame.

The fixtures are test_fight_page_http.py's: its players, its pinned clock and its tree. Mail goes to the capture. A module of this
file's stands for a host's with preferences of its own.
"""
import hashlib
import html
from html.parser import HTMLParser
import json
import re
import unittest

import test_account_recovery_http as recovery
import test_fight_page_http as fights
import test_travel_lodge_pages_http as travel
import test_village_page_http as village
from test_account_mail_http import Client, text

ROOT, PASSWORD = fights.ROOT, fights.PASSWORD
said, plain = fights.said, fights.plain
menu, wayout = travel.menu, travel.wayout
FIXTURE = 'resurrectionprefsfixture'
PAGE, SAVE = 'prefs.php', 'prefs.php?op=save'
EDIT = 'bio.php?op=edit'
VERIFY, CHANGE, HIDE = 'prefs.php?op=verifyemail', 'prefs.php?op=changeemail', 'prefs.php?op=dismissverify'
SAID = '#rz-prefs-said'
# What a page's own visit writes, whatever the page is.
VISIT = {'laston', 'gentime', 'gentimecount', 'gensize', 'allowednavs', 'restorepage', 'lasthit'}
SU_EDIT_COMMENTS, SU_DEBUG_OUTPUT = 16, 8192
EXPIRED = 'That action has expired. Nothing was changed.'
OLD = 'That form is too old to use. Nothing was changed.'
OTHERS = 'That form holds something this part does not take. Nothing was changed.'
WRONG = 'Nothing was changed. The current password you typed is wrong.'
MANY = re.compile(r'\AToo many attempts\. Try again in (\d+) minutes?\.\Z')
FAILED, HELD = 'invalid_credentials', 'signin_throttled'
OFF = 'Password recovery by email is not available on this game. Use Petition for Help to ask an administrator to reset your password.'
# Every preference with a value of its own, none of them the one a form would send for nothing touched.
STORED = {'language': 'en', 'tabconfig': '0', 'emailonmail': '1', 'systemmail': '0', 'dirtyemail': '1', 'timestamp': '1', 'timeformat': 'Y', 'timeoffset': '-3', 'ihavenocheer': 0,
          'nojump': '1', 'verifyprompt': 'kept', 'showFormTabIndex': '2', 'sortby': 'old'}
MODULE = r"""<?php
function NAME_getmoduleinfo(){return ['name'=>'The `^Arena','version'=>'1','author'=>'Tests','category'=>'Tests','prefs'=>[
	'Hidden Things,title','wins'=>'How many wins,int|0',
	'Arena Preferences,title','A word on the arena,note','user_cheer'=>'Cheer for others,bool|1','user_word'=>'Your battle cry,string,30|Onward','seen'=>'Seen,bool|0',
	'Doors,title','check_door'=>'Your door,enum,0,Left,1,Right|0','check_shut'=>'A shut door,bool|0']];}
function NAME_dohook($hook,$args){
	if ($hook==='checkuserpref' && $args['name']==='check_shut') $args['allow'] = false;
	if ($hook==='footer-prefs' && getsetting('fx_prefs_link', 0)) addnav('A?The Arena','runmodule.php?module=NAME');
	return $args;
}
function NAME_run(){ page_header('The Arena'); output('Sand.'); villagenav(); page_footer(); }
"""
DELETED = ["Deleted: your account and what exists only about you: what you put on your page, your saved page, comments and the replies to them, mail sent and received, news lines, module preferences, account mail links, debug log lines, poll votes, "
           "your petitions with the staff's discussion of them, and your account mail log rows older than a day.",
           'Kept without you: what other players and staff rely on. A comment kept for the moderation history shows "Deleted character" as its author. Debug log lines about another account, petitions you '
           'closed, clan and Message of the day texts you wrote and game log lines stay, with your account taken out.',
           'Kept as they are: bans, and the Daily News line that records the deletion and names you.',
           'This cannot be undone: you are signed out, and the character cannot be brought back.']


class Form(HTMLParser):
    """What a browser sends for each form of a page: (address, class, {name: value}), the last field of a name."""

    def __init__(self, body):
        super().__init__()
        self.forms, self.now, self.box, self.list = [], None, None, None
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            self.now = (a.get('action', ''), {})
            self.forms.append(self.now)
        elif self.now is None or 'disabled' in a:
            return
        elif tag == 'input' and 'name' in a:
            if a.get('type') in ('checkbox', 'radio') and 'checked' not in a:
                return
            self.now[1][a['name']] = a.get('value') or ''
        elif tag == 'textarea':
            self.box = [a['name'], '']
        elif tag == 'select':
            self.list = a['name']
        elif tag == 'option' and self.list and ('selected' in a or self.list not in self.now[1]):
            self.now[1][self.list] = a.get('value', '')

    def handle_data(self, data):
        if self.box is not None:
            self.box[1] += data

    def handle_endtag(self, tag):
        if tag == 'form':
            self.now = None
        elif tag == 'select':
            self.list = None
        elif tag == 'textarea' and self.box is not None:
            # A browser drops one line's end after the tag, and sends each line's end as two characters.
            self.now[1][self.box[0]] = re.sub(r'\A\n', '', self.box[1].replace('\r\n', '\n')).replace('\n', '\r\n')
            self.box = None


def parts(body):
    """The page's parts in their order: id => (name, what it is set to, open, its HTML)."""
    found = re.findall(r'<details class="rz-fold rz-prefs-part" id="rz-prefs-([a-z0-9-]+)"( open)?><summary><b>(.*?)</b> <span>(.*?)</span></summary>(.*?)</details>', body, re.S)
    assert len(found) == body.count('<details'), 'a line that is not one of the parts'
    return {name: (plain(title), plain(value), bool(opened), inside) for name, opened, title, value, inside in found}


def line(body):
    """The open part's own line: ('saved' or 'refused', what it says), or None."""
    found = re.findall(r'<div id="rz-prefs-said">(.*?)</div>(?:</div>)?', body, re.S)
    if not found:
        return None
    assert len(found) == 1, found
    kind = 'refused' if 'class="rz-refused" role="alert"' in found[0] else 'saved' if 'class="rz-donenote" role="status"' in found[0] else ''
    return kind, plain(found[0])


def boxes(body):
    """Each box a player types in or picks, by its name: its attributes."""
    found = {}
    for tag, attributes in re.findall(r'<(input|textarea|select)\b([^>]*)>', body):
        values = {name: html.unescape(value) for name, value in re.findall(r'([a-z-]+)="([^"]*)"', attributes)}
        if values.get('type') != 'hidden':
            found[values['name']] = {'tag': tag, **values}
    return found


class PreferencesHttpTests(unittest.TestCase):
    maxDiff = None
    for _name in ('php_eval', 'account', 'allow', 'sign_in', 'setting', 'put_clock', 'ask', 'query', 'game', 'serialized', 'read', 'put', 'player', 'row', 'show', 'everything', 'older_template'):
        locals()[_name] = fights.FightPageHttpTests.__dict__[_name]
    template = village.VillagePageHttpTests.__dict__['template']
    query_search = recovery.AccountRecoveryHttpTests.__dict__['query_search']
    mail_on = recovery.AccountRecoveryHttpTests.__dict__['on']
    for _name in ('get', 'allowed', 'together', 'logs'):
        locals()[_name] = travel.TravelLodgePagesHttpTests.__dict__[_name]
    del _name

    @classmethod
    def setUpClass(cls):
        fights.FightPageHttpTests.__dict__['setUpClass'].__func__(cls)
        cls.host = ROOT / 'modules' / (FIXTURE + '.php')
        with cls.host.open('x') as out:
            out.write(MODULE.replace('NAME', FIXTURE))
        cls.query("INSERT INTO modules (modulename,active,version,infokeys,formalname) VALUES (?,0,'1','|prefs|','The Arena')", [FIXTURE])
        for hook in ('checkuserpref', 'footer-prefs'):
            cls.query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES (?,?,?,0,'')", [FIXTURE, hook, FIXTURE + '_dohook'])
        cls.failures = cls.query('SELECT date,post,ip,acctid,id FROM faillog ORDER BY eventid')

    @classmethod
    def tearDownClass(cls):
        try:
            cls.host.unlink()
            cls.query('DELETE FROM module_hooks WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM modules WHERE modulename=?', [FIXTURE])
            cls.query('DELETE FROM faillog')
            for row in cls.failures:
                cls.query('INSERT INTO faillog (date,post,ip,acctid,id) VALUES (?,?,?,?,?)', list(row.values()))
        finally:
            fights.FightPageHttpTests.__dict__['tearDownClass'].__func__(cls)

    def setUp(self):
        fights.FightPageHttpTests.__dict__['setUp'](self)
        self.query('DELETE FROM faillog')
        for name, value in {'villagename': 'Degolburg', 'selfdelete': 0, 'serverlanguages': 'en,English', 'defaultlanguage': 'en', 'account_mail': 0, 'requireemail': 0, 'blockdupeemail': 0,
                            'signin_fail_pair': 5, 'signin_fail_address': 20, 'signin_fail_account': 50}.items():
            self.setting(name, value)
        self.mail.clear()
        self.mail.answer(0)

    def tearDown(self):
        self.query('DELETE FROM account_tokens')
        self.query('DELETE FROM account_mail_log')
        self.query('DELETE FROM faillog')
        fights.FightPageHttpTests.__dict__['tearDown'](self)

    # Fixtures -------------------------------------------------------------------------------------------------------

    def me(self, login, stored=None, **fields):
        """A signed-in player with these preferences stored, and the one that any page of the game puts there where it is not."""
        client = self.player(login, **{'name': login, 'title': '', 'bio': 'I came for the gold.', 'biotime': '2026-01-02 03:04:05', **fields})
        self.put(client.acctid, prefs=self.serialized({'ihavenocheer': 0, **(stored or {})}))
        return client

    def page(self, answer, status=200, title=None):
        """A whole page, as test_fight_page_http.py has it, and each id on it once."""
        body = fights.FightPageHttpTests.__dict__['page'](self, answer, status, title)
        ids = re.findall(r'<[^>]* id=["\']([^"\']*)["\']', body)
        self.assertEqual(sorted(set(ids)), sorted(ids))
        return body

    def open(self, client, status=200):
        """Preferences, from its link."""
        self.allow(client.acctid, PAGE)
        return self.page(client.request(PAGE), status, 'Preferences')

    def form(self, body, address, part=None):
        """What the page's form for `address` sends when nothing is touched, `part` its own part's."""
        found = [(action, fields) for action, fields in Form(body).forms if action.split('#')[0] == address and fields.get('part') == part]
        self.assertEqual(1, len(found), (address, part, [action for action, _ in Form(body).forms]))
        return found[0][0].split('#')[0], dict(found[0][1])

    def send(self, client, part, body=None, **values):
        """A part's form, as a browser sends it with these boxes filled: its answer."""
        address, fields = self.form(body or self.open(client), SAVE, part)
        return client.request(address, {**fields, **values})

    # What a player says of themselves is saved by Edit Your Page since maintenance task 98 (bio.php?op=edit, lib/player_page.php), by the rules it had here.

    def edit(self, client, **values):
        """Edit Your Page's form, as a browser sends it with these boxes filled: its answer."""
        found = [fields for action, fields in Form(self.page(client.request(EDIT), 200, 'Edit Your Page')).forms if action == EDIT + '#rz-page-why']
        self.assertEqual(1, len(found))
        return client.request(EDIT, {**found[0], **values})

    def edited(self, client, answer):
        """Saved: the player's own page says so, once, and nothing of the page that was left is changed."""
        status, headers, body = answer
        self.assertEqual((303, f'bio.php?char={client.acctid}#rz-feed-at'), (status, headers.get('Location')), text(body)[:900])
        body = self.page(client.request(f'bio.php?char={client.acctid}'), 200)
        self.assertIn('Your page is saved.', said(body))
        return body

    def unedited(self, answer, status, words):
        """Edit Your Page again, at this status, with the reason under the words' own box and what was typed in it: (the page, the box's text)."""
        body = self.page(answer, status, 'Edit Your Page')
        self.assertIn('no-store', answer[1]['Cache-Control'])
        self.assertEqual([('rz-page-why', words)], [(at, html.unescape(why)) for at, why in re.findall(r"<p class='rz-bet-why' id='([^']*)'>([^<]*)</p>", body)])
        self.assertRegex(body, r"<textarea class='input' id='rz-page-words' name='words' rows='4' aria-invalid='true' aria-describedby='rz-page-why rz-page-words-help'>")
        self.assertEqual(1, body.count("aria-invalid='true'"))
        return body, next(fields for action, fields in Form(body).forms if action == EDIT + '#rz-page-why')['words']

    def typed(self, client):
        """The words as Edit Your Page's box shows them."""
        return next(fields for action, fields in Form(self.page(client.request(EDIT), 200, 'Edit Your Page')).forms if action == EDIT + '#rz-page-why')['words']

    def change(self, client, body=None, **values):
        address, fields = self.form(body or self.open(client), CHANGE)
        return client.request(address, {**fields, **values})

    def saves(self, client, answer, part, words):
        """This answer goes back to the page, which stands open at the part with these words; a reload has them no more."""
        status, headers, body = answer
        self.assertEqual((303, PAGE + SAID), (status, headers.get('Location')), line(body) or text(body)[:800])
        body = self.page(client.request(PAGE), 200, 'Preferences')
        self.assertEqual(('saved', words), line(body))
        self.assertEqual([part], [name for name, found in parts(body).items() if found[2]])
        self.assertIn('rz-prefs-said', parts(body)[part][3])
        self.assertEqual(PAGE, self.row(client)['restorepage'])
        kept = self.query('SELECT output FROM accounts_output WHERE acctid=?', [client.acctid])[0]['output']
        self.assertNotIn('rz-donenote', kept)
        return body

    def refused(self, answer, status, part, words):
        """The page again, at this status, open at the part, which says why at its top."""
        body = self.page(answer, status, 'Preferences')
        self.assertEqual(('refused', words), line(body), said(body)[:1500])
        self.assertEqual([part], [name for name, found in parts(body).items() if found[2]])
        self.assertRegex(parts(body)[part][3], r'\A<div class="rz-prefs-in"><div id="rz-prefs-said"><div class="rz-refused" role="alert">')
        self.assertIn('no-store', answer[1]['Cache-Control'])
        return body

    def told(self, body, field):
        """The box a refusal is about, and it alone, is marked, and is described by the reason."""
        marked = [name for name, box in boxes(body).items() if box.get('aria-invalid') == 'true']
        self.assertEqual([field] if field else [], marked)
        if field:
            self.assertEqual('rz-prefs-said', boxes(body)[field]['aria-describedby'].split()[0])

    def state(self, client):
        """The account, column by column, but for what a visit writes, and everything else a press here could write."""
        row = {key: value for key, value in self.row(client).items() if key not in VISIT}
        row['prefs'] = self.read(row['prefs'])
        rest = self.everything(client)
        # How many are online is the front page's own count, taken as a sign-in opens it.
        rest['settings'] = [found for found in rest['settings'] if not found['setting'].startswith('OnlineCount')]
        return row, rest['prefs'], rest['settings'], rest['news'], rest['mail'], rest['log'], self.query('SELECT purpose,tokenhash,used FROM account_tokens ORDER BY tokenid'), self.fails()

    def fails(self):
        return self.query('SELECT post,ip,acctid,id FROM faillog ORDER BY eventid')

    def changed(self, before, after):
        """The columns that differ, and the preferences."""
        columns = {key for key in before[0] if before[0][key] != after[0][key]} - {'prefs'}
        was, now = before[0]['prefs'], after[0]['prefs']
        return columns, {key: now.get(key) for key in {*was, *now} if (key in was, was.get(key)) != (key in now, now.get(key))}

    # The page -------------------------------------------------------------------------------------------------------

    def test_the_page_and_its_parts(self):
        me = self.me('Parts')
        body = self.open(me)
        self.assertEqual({'about': ('About You', 'What others read on your page', True), 'talk': ('Talk', 'Times show as 1h, 42m', False), 'mail': ('Mail', 'No email when a letter comes', False),
                          'email': ('Email Address', 'parts@example.org', False), 'password': ('Password', 'At least 12 characters', False), 'language': ('Language', 'English', False)},
                         {name: found[:3] for name, found in parts(body).items()})
        self.assertEqual(['about', 'talk', 'mail', 'email', 'password', 'language'], list(parts(body)))
        self.assertIsNone(line(body))
        # No menu, no picture, and the village beside the title.
        self.assertEqual([], menu(body))
        self.assertNotIn('<nav class="rz-nav"', body)
        self.assertNotIn('class="rz-scene', body)
        self.assertEqual('Degolburg', wayout(body))
        # Each form is a part's own, with one gold button, and every box has its label. About You has none: what others read on the page is edited there.
        for name, found in parts(body).items():
            if name == 'about':
                self.assertEqual((0, 0), (found[3].count('<form '), found[3].count('<input') + found[3].count('<textarea')))
                continue
            self.assertEqual(1, found[3].count('<form '), name)
            self.assertEqual(['Change My Address' if name == 'email' else 'Save'], [plain(label) for label in re.findall(r'<button type="submit" class="button rz-button-primary[^>]*>(.*?)</button>', found[3])], name)
        for name, box in boxes(body[body.index('<h1'):body.index('</main>')]).items():
            if box.get('type') in ('checkbox', 'radio'):
                self.assertRegex(body, r'<label class="rz-prefs-row"><input type="' + box['type'] + r'" name="' + name + r'"[^>]*><span>[^<]+</span>', name)
            else:
                self.assertEqual(1, body.count('<label for="' + box['id'] + '">'), name)
        self.assertNotIn('bio', boxes(body))
        self.assertEqual([(EDIT, 'Edit Your Page'), (f'bio.php?char={me.acctid}', 'See Your Page')], [(html.unescape(link), plain(words)) for link, words in re.findall(r'<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>', parts(body)['about'][3])])
        edit = self.page(me.request(EDIT), 200, 'Edit Your Page')
        self.assertNotRegex(re.search(r"<textarea[^>]*name='words'[^>]*>", edit)[0], 'maxlength')
        self.assertEqual('I came for the gold.', self.typed(me))
        self.assertIn('255 letters at most.', said(edit))
        self.assertEqual({'currentpassword': 'current-password', 'pass1': 'new-password', 'pass2': 'new-password', 'emailpassword': 'current-password', 'newemail': 'email'},
                         {name: boxes(body)[name]['autocomplete'] for name in ('currentpassword', 'pass1', 'pass2', 'emailpassword', 'newemail')})
        # What the page allows: its forms and the village. The player's own page and Edit Your Page are papers since maintenance task 98, which no page allows.
        self.assertEqual(sorted(['village.php', SAVE, CHANGE]), self.allowed(me))
        for address in (f'bio.php?char={me.acctid}', f'bio.php?char={me.acctid}&ret=prefs.php'):
            back = self.page(me.request(address))
            self.assertEqual('badnav.php', re.sub(r'\?c=.*', '', re.search(r'<a class="rz-wayout" href="([^"]+)"', back)[1]))
        self.page(me.request('badnav.php'), 200, 'Preferences')

    def test_opening_the_page_changes_nothing(self):
        cases = {'Never': {}, 'Every': STORED, 'Offset': {'timeoffset': 2.5, 'ihavenocheer': 0}}
        for name, stored in cases.items():
            with self.subTest(name):
                me = self.me('Open' + name, stored)
                before = self.state(me)
                self.open(me)
                for address in (SAVE, 'prefs.php?op=anything'):
                    self.get(me, address, 'Preferences')
                self.assertEqual(before, self.state(me))

    def test_a_link_a_module_adds_keeps_its_menu(self):
        me = self.me('ModuleLink')
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        self.setting('fx_prefs_link', 1)
        body = self.open(me)
        self.assertIn('<nav class="rz-nav"', body)
        self.assertIn(f'runmodule.php?module={FIXTURE}', self.allowed(me))

    # Saving ---------------------------------------------------------------------------------------------------------

    def test_each_part_is_saved_by_itself(self):
        cases = [('talk', {'timestamp': '2', 'timeformat': 'H:i', 'timeoffset': '5.5', 'nojump': '0'}, set(), {'timestamp': '2', 'timeformat': 'H:i', 'timeoffset': '5.5', 'nojump': '0'}, 'How you see talk is saved.'),
                 ('talk', {'timeoffset': ''}, set(), {'timeoffset': 0}, 'How you see talk is saved.'),
                 ('mail', {'emailonmail': '0', 'systemmail': '1', 'dirtyemail': '0'}, set(), {'emailonmail': '0', 'systemmail': '1', 'dirtyemail': '0'}, 'What comes with your mail is saved.'),
                 ('mail', {'systemmail': '1'}, set(), {'systemmail': '1'}, 'What comes with your mail is saved.'),
                 ('language', {'ihavenocheer': '1'}, set(), {'ihavenocheer': '1'}, 'Your language is saved.'),
                 ('staff', {'tabconfig': '1'}, set(), {'tabconfig': '1'}, 'Your staff pages are saved.')]
        for number, (part, values, columns, preferences, words) in enumerate(cases):
            with self.subTest(part, values=values):
                me = self.me(f'Saves{number}', STORED, superuser=SU_EDIT_COMMENTS)
                self.open(me)
                before = self.state(me)
                body = self.saves(me, self.send(me, part, **values), part, words)
                self.assertEqual((columns, preferences), self.changed(before, self.state(me)))
                # Saved again as it stands, nothing changes, and a type stays what it was.
                after = self.state(me)
                self.saves(me, self.send(me, part, body), part, words)
                self.assertEqual(after, self.state(me))
                # A reload of the page sends nothing: About You stands open again, with no line.
                body = self.open(me)
                self.assertEqual((None, ['about']), (line(body), [name for name, found in parts(body).items() if found[2]]))
        # A player's own words, on Edit Your Page: a line's end is a space, and what is typed as HTML is text.
        me = self.me('SavesWords', STORED)
        self.open(me)
        before = self.state(me)
        self.edited(me, self.edit(me, words='Two\r\nlines of <b>mine</b> & `@green`0.'))
        self.assertEqual(({'bio', 'biotime'}, {}), self.changed(before, self.state(me)))
        self.assertEqual('Two lines of <b>mine</b> & `@green`0.', self.row(me)['bio'])
        after = self.state(me)
        self.edited(me, self.edit(me))
        self.assertEqual(after, self.state(me))
        self.edited(me, self.edit(me, words=''))
        self.assertEqual('', self.row(me)['bio'])

    def test_what_is_not_a_parts_own_form_changes_nothing(self):
        me, other = self.me('Mine', STORED, superuser=SU_EDIT_COMMENTS), self.me('Theirs', STORED, superuser=SU_EDIT_COMMENTS)
        theirs = self.open(other)
        good = {'talk': {'timestamp': '0'}, 'mail': {'emailonmail': '0'}, 'password': {'currentpassword': PASSWORD, 'pass1': 'Another synthetic one', 'pass2': 'Another synthetic one'},
                'language': {'ihavenocheer': '1'}, 'staff': {'tabconfig': '1'}}
        strangers = {'talk': 'bio', 'mail': 'pass1', 'password': 'emailonmail', 'language': 'tabconfig', 'staff': 'language'}
        for part, values in good.items():
            body = self.open(me)
            address, fields = self.form(body, SAVE, part)
            before = self.state(me)
            for field in (strangers[part], 'superuser', 'verifyprompt', 'sortby', 'email', 'oldvalues'):
                with self.subTest(part, field=field):
                    self.allow(me.acctid, SAVE)
                    self.refused(me.request(address, {**fields, **values, field: '1'}), 400, part, OTHERS)
                    self.assertEqual(before, self.state(me))
            with self.subTest(part, case='names no part, as an older page'):
                self.allow(me.acctid, SAVE)
                answer = self.page(me.request(address, {key: value for key, value in {**fields, **values}.items() if key != 'part'}), 409, 'Preferences')
                self.assertIn(OLD, said(answer))
                self.assertIn('href="prefs.php', answer)
                for unknown in ('', 'nobody', 'email', 'delete', 'module', 'about'):
                    self.allow(me.acctid, SAVE)
                    self.assertIn(OLD, said(self.page(me.request(address, {**fields, **values, 'part': unknown}), 409, 'Preferences')))
            with self.subTest(part, case="another player's form, no token, a GET"):
                stolen = self.form(theirs, SAVE, part)[1]
                for sent, status in (({**stolen, **values}, 403), ({**fields, **values, 'csrf_token': ''}, 403), ({**fields, **values, 'action_token': stolen['action_token']}, 409),
                                     ({**fields, **values, 'action_token': ''}, 409)):
                    self.allow(me.acctid, SAVE)
                    self.assertEqual(status, me.request(address, sent)[0])
                self.allow(me.acctid, SAVE + '&' + '&'.join(values))
                self.assertEqual(200, me.request(SAVE + '&' + '&'.join(values))[0])
            self.assertEqual(before, self.state(me))
        # An empty request, and one with an array, are none either.
        before = self.state(me)
        for fields, status in (({}, 403), ({**self.form(self.open(me), SAVE, 'talk')[1], 'timestamp[]': '1'}, 400)):
            self.allow(me.acctid, SAVE)
            self.assertEqual(status, me.request(SAVE, fields)[0])
        self.assertEqual(before, self.state(me))

    def test_two_presses_at_once_do_one_thing(self):
        self.query('UPDATE modules SET active=0 WHERE modulename=?', [FIXTURE])
        for part, values, words in (('talk', {'timestamp': '0'}, 'How you see talk is saved.'), ('mail', {'emailonmail': '0'}, 'What comes with your mail is saved.'),
                                    ('language', {'ihavenocheer': '1'}, 'Your language is saved.'), ('staff', {'tabconfig': '1'}, 'Your staff pages are saved.')):
            with self.subTest(part):
                me = self.me('Twice' + part, STORED, superuser=SU_EDIT_COMMENTS)
                address, fields = self.form(self.open(me), SAVE, part)
                before = self.state(me)
                request = (address, {**fields, **values})
                answers = self.together(me, request, request)
                self.assertEqual([(303, PAGE + SAID)] * 2, [(status, headers.get('Location')) for status, headers, _ in answers])
                self.saves(me, answers[0], part, words)
                columns, preferences = self.changed(before, self.state(me))
                self.assertEqual((set(), values), (columns, preferences))
                # The same form once the page has been seen is a used one, and keeps what was typed.
                after = self.state(me)
                self.allow(me.acctid, SAVE)
                body = self.refused(me.request(*request), 409, part, EXPIRED)
                self.assertEqual({**self.form(body, SAVE, part)[1], **values}, self.form(body, SAVE, part)[1])
                self.assertEqual(after, self.state(me))
        # Edit Your Page's Save: two presses at once save the words once, and both are told so; the used form with other words is refused, and keeps them.
        me = self.me('TwiceWords', STORED)
        fields = next(fields for action, fields in Form(self.page(me.request(EDIT), 200)).forms if action == EDIT + '#rz-page-why')
        before = self.state(me)
        answers = self.together(me, (EDIT, {**fields, 'words': 'Pressed twice.'}), (EDIT, {**fields, 'words': 'Pressed twice.'}))
        self.assertEqual([(303, f'bio.php?char={me.acctid}#rz-feed-at')] * 2, [(status, headers.get('Location')) for status, headers, _ in answers])
        self.assertEqual(({'bio', 'biotime'}, {}), self.changed(before, self.state(me)))
        after = self.state(me)
        status, _, body = me.request(EDIT, {**fields, 'words': 'Pressed again.'})
        self.assertEqual((409, True, 'Pressed again.'), (status, 'That action has expired. Nothing was changed.' in said(body), next(found for action, found in Form(body).forms if action == EDIT + '#rz-page-why')['words']))
        self.assertEqual(after, self.state(me))

    # About You: a player's own words, on Edit Your Page --------------------------------------------------------------

    def test_about_you_is_counted_in_letters(self):
        family = '\U0001F468\u200d\U0001F469\u200d\U0001F467'  # five characters, one letter
        flag = '\U0001F1E9\U0001F1EA'
        cases = {'plain': 'a', 'accented': 'é', 'emoji': '\U0001F409', 'with line ends': '\r\n', 'a mark before an accented letter': None}
        me = self.me('Letters')
        for name, letter in cases.items():
            with self.subTest(name):
                # The mark before an accented letter is written twice as it is stored, so it takes two places.
                fits = letter * 255 if letter else '`' + 'é' * 253
                stored = ' ' * 255 if letter == '\r\n' else fits if letter else '``' + 'é' * 253
                self.assertEqual(255, len(stored))
                self.edited(me, self.edit(me, words=fits))
                self.assertEqual(stored, self.row(me)['bio'])
                before = self.state(me)
                _, box = self.unedited(self.edit(me, words=fits + 'é'), 400, 'Your words are 1 letter too long. Shorten them and save again. Nothing was saved.')
                self.assertEqual(fits + 'é', box)
                self.unedited(self.edit(me, words=fits + 'xyz'), 400, 'Your words are 3 letters too long. Shorten them and save again. Nothing was saved.')
                self.assertEqual(before, self.state(me))
        for name, words, over in (('marks count', '`@' + 'a' * 254, 1), ('HTML counts as it is typed', '<b>' + 'a' * 253, 1), ('a family is one letter', 'a' * 251 + family, 1), ('two families', 'a' * 250 + family * 2, 1),
                                  ('flags', 'a' * 254 + flag * 3, 3), ('an accent of its own', 'a' * 254 + 'e\u0301', 1), ('a row of emoji', 'a' * 255 + '\u2122\U0001F600\u203c\ufe0f' * 400, 1200), ('many', 'a' * 5255, 5000)):
            with self.subTest(name):
                words_over = 'Your words are 1 letter too long.' if over == 1 else f'Your words are {over:,} letters too long.'
                self.unedited(self.edit(me, words=words), 400, words_over + ' Shorten them and save again. Nothing was saved.')
        # What cannot be read is refused, and what can comes back as it was.
        before = self.state(me)
        _, box = self.unedited(self.edit(me, words=b'caf\xe9 au lait'), 400, "Your words couldn't be read. Nothing was saved.")
        self.assertIn('au lait', box)
        self.assertEqual(before, self.state(me))
        # Marks, HTML and a first empty line stand in the box as they are stored.
        for words in ('`^Gold `0& <i>glory</i> "quoted" \'too\'', '</textarea><script>alert(1)</script>'):
            self.edited(me, self.edit(me, words=words))
            self.assertEqual((words, words), (self.row(me)['bio'], self.typed(me)))

    def test_a_mark_that_is_no_colors_is_stored_twice_and_no_more(self):
        me = self.me('Marks')
        for typed, stored in (('5`n of `@them`0', '5``n of `@them`0'), ('``x`', '```x`'), ('``@ and `', '```@ and `'), ('`é' + 'a' * 252, '``é' + 'a' * 252)):
            with self.subTest(typed):
                self.edited(me, self.edit(me, words=typed))
                self.assertEqual((stored, typed), (self.row(me)['bio'], self.typed(me)))
                # Sent back as they stand, nothing changes, though they are as long as may be.
                self.put(me.acctid, biotime='2026-01-02 03:04:05')
                before = self.state(me)
                self.edited(me, self.edit(me))
                self.assertEqual(before, self.state(me))
        # What the staff or an older game stored otherwise stays, too, until it is changed.
        self.put(me.acctid, bio='`iOld words`i')
        before = self.state(me)
        self.edited(me, self.edit(me))
        self.assertEqual(before, self.state(me))

    def test_about_you_blocked_by_the_staff(self):
        blocked = 'You cannot modify your bio. It has been blocked by the administrators!'
        me = self.me('Blocked')
        fields = next(fields for action, fields in Form(self.page(me.request(EDIT), 200)).forms if action == EDIT + '#rz-page-why')
        self.open(me)
        self.put(me.acctid, bio='`iBlocked for inappropriate usage`i', biotime='9999-12-31 23:59:59')
        before = self.state(me)
        # Preferences keeps both links, and Edit Your Page has the two sentences in the box's place.
        self.assertIn('See Your Page', parts(self.open(me))['about'][3])
        body = self.page(me.request(EDIT), 200, 'Edit Your Page')
        self.assertIn("<p class='rz-blocked'>" + blocked + '</p>', body)
        self.assertNotIn("name='words'", body)
        # A form from before the block saves nothing, and the two sentences are said once; used, it is the same.
        for _ in range(2):
            status, _, body = me.request(EDIT, {**fields, 'words': 'New words.'})
            self.page((status, {}, body), 409, 'Edit Your Page')
            self.assertEqual(1, said(body).count(blocked))
            self.assertEqual(before, self.state(me))
        # Every other part is saved as ever.
        self.edited(me, self.edit(me, motto='Still mine.'))
        self.assertEqual(before, self.state(me))
        self.assertEqual('Still mine.', self.query('SELECT motto FROM account_pages WHERE acctid=?', [me.acctid])[0]['motto'])
        self.query('DELETE FROM account_pages WHERE acctid=?', [me.acctid])
        self.saves(me, self.send(me, 'mail', emailonmail='1'), 'mail', 'What comes with your mail is saved.')
        self.assertEqual((set(), {'emailonmail': '1', 'systemmail': '0', 'dirtyemail': '0'}), self.changed(before, self.state(me)))

    # Talk, mail, language, the staff's ----------------------------------------------------------------------------------

    def test_talk_says_how_it_is_set(self):
        def read(page, hours=0):
            """What `page()` gives, and the years it may show with the clock moved `hours`: the year before the page and the year after it, which differ where a year
            turns in between."""
            year = lambda: self.game(f"echo date('Y', time() + (int)({float(hours)} * 3600));").strip()
            before = year()
            body = page()
            return body, {before, year()}

        for number, (stored, line_) in enumerate([({}, 'Times show as 1h, 42m'), ({'timestamp': '2'}, 'Times show as 1h, 42m'), ({'timestamp': '1', 'timeformat': 'Y'}, 'Times show as {}'),
                                                  ({'timestamp': 0}, 'No times'), ({'timestamp': '1', 'timeformat': ''}, 'No times')]):
            with self.subTest(stored):
                me = self.me(f'Talk{number}', stored)
                body, years = read(lambda: self.open(me))
                self.assertIn(parts(body)['talk'][1], [line_.format(year) for year in years])
        me = self.me('TalkRows', {'timestamp': '1', 'timeformat': 'Y', 'nojump': '1'})
        body, years = read(lambda: self.open(me))
        body = parts(body)['talk'][3]
        year = re.search(r'Now it gives (\d{4})\.', plain(body))[1]
        self.assertIn(year, years)
        self.assertEqual([('2', '', 'How long ago 1h, 42m'), ('1', ' checked', f'The time {year}'), ('0', '', 'Nothing')],
                         [(value, checked, plain(rest)) for value, checked, rest in re.findall(r'<input type="radio" name="timestamp" value="(\d)"( checked)?>(.*?)</label>', body)])
        self.assertIn(f'Now it gives {year}. The usual one is [m/d h:ia].', plain(body))
        self.assertRegex(plain(body), r"It's \d+:\d\d [ap]m on the server and \d+:\d\d [ap]m for you\. The times of your letters follow it too\.")
        self.assertIn('<input type="checkbox" name="nojump" value="1" checked>', body)
        # The hours move it: two years and some days on.
        me = self.me('TalkHours', {'timestamp': '1', 'timeformat': 'Y', 'timeoffset': str(24 * 740)})
        body, years = read(lambda: self.open(me), 24 * 740)
        self.assertIn(parts(body)['talk'][1], [f'Times show as {year}' for year in years])
        # Hours that are none: refused at their box, with every box as it was filled.
        me = self.me('TalkSoon', STORED)
        self.open(me)
        before = self.state(me)
        for hours in ('soon', '1e9', '--2', '5 pm'):
            with self.subTest(hours=hours):
                body, years = read(lambda: self.refused(self.send(me, 'talk', timeoffset=hours, timeformat='<i>H', timestamp='0', nojump='0'), 400, 'talk',
                                                        'Hours have to be a number, such as 2 or -5. Nothing was saved.'), STORED['timeoffset'])
                self.told(body, 'timeoffset')
                sent = self.form(body, SAVE, 'talk')[1]
                self.assertEqual((hours, '<i>H', '0', '0'), (sent['timeoffset'], sent['timeformat'], sent['timestamp'], sent['nojump']))
                self.assertIn(parts(body)['talk'][1], [f'Times show as {year}' for year in years], 'what it is set to is what is stored')
        for field, value in (('timestamp', '9'), ('nojump', 'yes')):
            self.refused(self.send(me, 'talk', **{field: value}), 400, 'talk', 'Your preferences were not saved: a value is not valid. Nothing was changed.')
        address, fields = self.form(self.open(me), SAVE, 'talk')
        self.refused(me.request(address, {**fields, 'timeformat': b'\xff'}), 400, 'talk', "What you typed couldn't be read. Nothing was saved.")
        self.assertEqual(before, self.state(me))

    def test_mail_says_how_it_is_set(self):
        for number, (stored, line_) in enumerate([({}, 'No email when a letter comes'), ({'emailonmail': '1'}, 'An email when a player writes to you'), ({'emailonmail': '1', 'systemmail': '1'}, 'An email for every letter'),
                                                  ({'emailonmail': '0', 'systemmail': '1'}, 'No email when a letter comes')]):
            with self.subTest(stored):
                body = self.open(self.me(f'Mail{number}', stored))
                self.assertEqual(line_, parts(body)['mail'][1])
                sent = self.form(body, SAVE, 'mail')[1]
                self.assertEqual({**{'emailonmail': '0', 'systemmail': '0', 'dirtyemail': '0'}, **stored}, {key: sent[key] for key in ('emailonmail', 'systemmail', 'dirtyemail')})
                self.assertNotIn('verified address', parts(body)['mail'][3])
        self.mail_on()
        self.assertIn('Emails go to a verified address only.', plain(parts(self.open(self.me('MailOn')))['mail'][3]))

    def test_one_language_and_three(self):
        me = self.me('Tongue')
        body = self.open(me)
        self.assertEqual('English', parts(body)['language'][1])
        self.assertNotIn('<select', parts(body)['language'][3])
        self.assertIn('Such as "egg nog" for "ale" in December.', plain(parts(body)['language'][3]))
        address, fields = self.form(body, SAVE, 'language')
        before = self.state(me)
        # With one language there is no list, and one that is sent all the same is not taken unless it is offered.
        self.refused(me.request(address, {**fields, 'language': 'de'}), 400, 'language', 'This game does not offer that language. Nothing was saved.')
        self.assertEqual(before, self.state(me))
        self.setting('serverlanguages', 'en,English,de,Deutsch,fr,Français')
        body = self.open(me)
        self.assertEqual([('en', ' selected', 'English'), ('de', '', 'Deutsch'), ('fr', '', 'Français')], re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', parts(body)['language'][3]))
        body = self.saves(me, self.send(me, 'language', body, language='de'), 'language', 'Your language is saved.')
        self.assertEqual((set(), {'language': 'de'}), self.changed(before, self.state(me)))
        self.assertEqual('Deutsch', parts(body)['language'][1])
        before = self.state(me)
        for language in ('it', '', "en' OR 1=1 -- "):
            body = self.refused(self.send(me, 'language', language=language, ihavenocheer='1'), 400, 'language', 'This game does not offer that language. Nothing was saved.')
            self.told(body, 'language')
            self.assertRegex(parts(body)['language'][3], r'<input type="checkbox" name="ihavenocheer" value="1" checked')
        self.assertEqual(before, self.state(me))
        # The host takes the player's language off the list: it stays theirs until they pick another, and the list is there for it.
        self.setting('serverlanguages', 'en,English')
        body = self.open(me)
        self.assertEqual([('en', '', 'English'), ('de', ' selected', 'de')], re.findall(r'<option value="([^"]*)"( selected)?>([^<]*)</option>', parts(body)['language'][3]))
        self.saves(me, self.send(me, 'language', body, ihavenocheer='1'), 'language', 'Your language is saved.')
        self.assertEqual((set(), {'ihavenocheer': '1'}), self.changed(before, self.state(me)))
        self.saves(me, self.send(me, 'language', language='en'), 'language', 'Your language is saved.')
        self.assertEqual('en', self.read(self.row(me)['prefs'])['language'])

    def test_the_staffs_part_is_the_staffs(self):
        me, staff = self.me('NotStaff', {'tabconfig': '0'}), self.me('IsStaff', superuser=SU_EDIT_COMMENTS)
        self.assertNotIn('staff', parts(self.open(me)))
        body = self.open(staff)
        self.assertEqual(('Staff Pages', 'Long forms show in tabs'), parts(body)['staff'][:2])
        self.assertEqual(['language', 'staff'], list(parts(body))[-2:])
        self.assertEqual('1', self.form(body, SAVE, 'staff')[1]['tabconfig'])
        self.assertEqual('Long forms show whole', parts(self.saves(staff, self.send(staff, 'staff', body, tabconfig='0'), 'staff', 'Your staff pages are saved.'))['staff'][1])
        # The debug output's flag alone is no staff page, and the part is not there to be sent.
        self.put(staff.acctid, superuser=SU_DEBUG_OUTPUT)
        self.assertNotIn('staff', parts(self.open(staff)))
        before = self.state(me)
        self.allow(me.acctid, SAVE)
        self.assertIn(OLD, said(self.page(me.request(SAVE, {**self.form(self.open(me), SAVE, 'talk')[1], 'part': 'staff', 'tabconfig': '1'}), 409, 'Preferences')))
        self.assertEqual(before, self.state(me))

    def test_a_modules_preferences_stand_in_parts_of_their_own(self):
        self.query('UPDATE modules SET active=1 WHERE modulename=?', [FIXTURE])
        self.setting('selfdelete', 1)
        me = self.me('Arena')
        self.query('INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (?,?,?,?)', [FIXTURE, 'user_word', me.acctid, 'For <gold>'])
        body = self.open(me)
        found = parts(body)
        self.assertEqual([('Arena Preferences', 'The Arena'), ('Doors', 'The Arena'), ('Delete Character', 'Gone for good')], [value[:2] for value in found.values()][-3:])
        arena, doors = [value[3] for value in found.values()][-3:-1]
        self.assertIn('A word on the arena', arena)
        self.assertIn(f"<select name='{FIXTURE}___user_cheer'", arena)
        self.assertIn('value="For &lt;gold&gt;"', arena)
        self.assertIn(f"<select name='{FIXTURE}___check_door'", doors)
        for hidden in ('Hidden Things', '___wins', '___seen', '___check_shut'):
            self.assertNotIn(hidden, body)
        # What it sends is refused as it was: no module's preference is saved from here yet.
        before = self.state(me)
        sent = next(fields for action, fields in Form(arena).forms)
        for fields, status, words in ((sent, 400, 'Unsupported user preference descriptor.'), ({**sent, FIXTURE + '___wins': '9'}, 400, 'Unsupported user preference descriptor.'),
                                      ({'csrf_token': sent['csrf_token'], 'part': 'module', FIXTURE + '___wins': '9'}, 400, 'Invalid preference namespace.'),
                                      ({'csrf_token': sent['csrf_token'], 'part': 'module', FIXTURE + '___user_none': '9'}, 400, 'Unknown user preference.'),
                                      ({'csrf_token': sent['csrf_token'], 'part': 'module', 'nomodule___user_none': '9'}, 403, 'Preference module unavailable.')):
            self.allow(me.acctid, SAVE)
            self.assertIn(words, said(self.page(me.request(SAVE, fields), status, 'Preferences')))
            self.assertEqual(before, self.state(me))
        # The game's own parts are saved beside it, and take none of its fields.
        self.saves(me, self.send(me, 'mail', emailonmail='1'), 'mail', 'What comes with your mail is saved.')
        before = self.state(me)
        self.assertIn('Unsupported user preference descriptor.', said(self.page(self.send(me, 'mail', **{'emailonmail': '0', FIXTURE + '___user_cheer': '0'}), 400, 'Preferences')))
        self.assertEqual(before, self.state(me))

    # The password ---------------------------------------------------------------------------------------------------

    def test_the_password_is_refused_for_one_reason(self):
        me = self.me('Reasons')
        new = 'A new synthetic one'
        body = self.open(me)
        before = self.state(me)
        for case, (current, one, two, words, field) in {
                'the current one is missing': ('', new, new, 'Nothing was changed. Type your current password too.', 'currentpassword'),
                'nothing typed': ('', '', '', 'Nothing was changed. Type your current password too.', 'currentpassword'),
                'the two differ': (PASSWORD, new, new + '.', "Nothing was changed. The two new passwords aren't the same.", 'pass2'),
                'too short': (PASSWORD, 'Eleven long', 'Eleven long', 'Nothing was changed. Too short. Use at least 12 characters. A short sentence works.', 'pass1'),
                'too long': (PASSWORD, 'x' * 73, 'x' * 73, 'Nothing was changed. Too long. Use a shorter one.', 'pass1')}.items():
            with self.subTest(case):
                body = self.refused(self.send(me, 'password', currentpassword=current, pass1=one, pass2=two), 400, 'password', words)
                self.told(body, field)
                self.assertEqual({''}, {self.form(body, SAVE, 'password')[1][name] for name in ('currentpassword', 'pass1', 'pass2')})
                self.assertEqual(before, self.state(me), 'and none of these is a failed sign-in')
        body = self.refused(self.send(me, 'password', currentpassword='Not the synthetic one', pass1=new, pass2=new), 400, 'password', WRONG)
        self.told(body, 'currentpassword')
        self.assertEqual(before[:-1], self.state(me)[:-1])
        self.assertEqual([FAILED], [row['post'] for row in self.fails()])

    def test_a_changed_password_ends_every_other_session_and_keeps_this_one(self):
        me = self.me('Changes')
        old = self.open(me)
        # Another place under the same sign-in: the session's file under another name.
        name = next(cookie.value for cookie in me.jar if cookie.name == 'PHPSESSID')
        other = Client(self.port)
        copy = self.sessions / ('sess_' + 'b' * len(name))
        copy.write_bytes((self.sessions / ('sess_' + name)).read_bytes())
        copy.chmod(0o666)
        there = {'Cookie': 'PHPSESSID=' + 'b' * len(name)}
        self.allow(me.acctid, 'news.php')
        self.assertEqual(200, other.request('news.php', None, there)[0])
        before = self.state(me)
        old = self.open(me)
        body = self.saves(me, self.send(me, 'password', old, currentpassword=PASSWORD, pass1='A new synthetic one', pass2='A new synthetic one'), 'password',
                          "Your password is changed. You're signed out everywhere else.")
        after = self.state(me)
        self.assertEqual(({'password', 'authversion'}, {}), self.changed(before, after))
        self.assertEqual(int(before[0]['authversion']) + 1, int(after[0]['authversion']))
        self.assertEqual([], self.fails(), 'a right one counts for nothing')
        self.assertNotEqual(name, next(cookie.value for cookie in me.jar if cookie.name == 'PHPSESSID'))
        # The other place is signed out; this one goes on, and a form from before the change is of no use to it.
        self.allow(me.acctid, 'news.php')
        status, headers, _ = other.request('news.php', None, there)
        self.assertEqual((303, 'index.php?op=timeout'), (status, headers.get('Location')))
        self.saves(me, self.send(me, 'mail', emailonmail='1'), 'mail', 'What comes with your mail is saved.')
        self.allow(me.acctid, SAVE)
        self.assertEqual(403, me.request(*self.form(old, SAVE, 'mail'))[0])
        # The new password signs in, and the old one does not.
        self.assertEqual((303, 'index.php'), self.sign_in('Changes', PASSWORD)[1:])
        self.assertEqual((303, 'village.php'), self.sign_in('Changes', 'A new synthetic one')[1:])

    def test_two_presses_of_the_password_form_change_it_once_and_count_once(self):
        me = self.me('PressedTwice')
        address, fields = self.form(self.open(me), SAVE, 'password')
        wrong = (address, {**fields, 'currentpassword': 'Not the synthetic one', 'pass1': 'A new synthetic one', 'pass2': 'A new synthetic one'})
        before = self.state(me)
        self.assertEqual([400, 409], [status for status, _, _ in self.together(me, wrong, wrong)])
        self.assertEqual([FAILED], [row['post'] for row in self.fails()])
        self.assertEqual(before[:-1], self.state(me)[:-1])
        address, fields = self.form(self.open(me), SAVE, 'password')
        right = (address, {**fields, 'currentpassword': PASSWORD, 'pass1': 'A new synthetic one', 'pass2': 'A new synthetic one'})
        answers = self.together(me, right, right)
        self.assertIn((303, PAGE + SAID), [(status, headers.get('Location')) for status, headers, _ in answers])
        self.assertEqual(int(before[0]['authversion']) + 1, int(self.row(me)['authversion']))
        self.assertEqual((303, 'village.php'), self.sign_in('PressedTwice', 'A new synthetic one')[1:])

    def test_a_password_that_was_typed_is_nowhere(self):
        self.mail_on()
        me = self.me('Nowhere', superuser=SU_DEBUG_OUTPUT)
        typed = {name: f'zq{name}Typed synthetic' for name in ('Wrong', 'New', 'Again', 'Short', 'Long', 'Mail', 'Held')}
        typed['Short'], typed['Long'] = 'zqShortTy', 'zqLongTyped' * 8
        seen = []

        def look(answer):
            status, headers, body = answer
            seen.append((status, headers.get('Location')))
            places = {'the page': body, 'its headers': str(headers), 'the kept page': json.dumps(self.query('SELECT output FROM accounts_output')), 'the account': json.dumps(self.row(me)),
                      'a session file': ' '.join(file.read_text(errors='replace') for file in self.sessions.iterdir()), 'the error log': self.error_log.read_text(errors='replace'),
                      'the server': (self.sessions.parent / 'server.out').read_text(errors='replace'), 'a mail': ' '.join(self.mail.raw())}
            for place, held in places.items():
                for password in (*typed.values(), PASSWORD):
                    self.assertFalse(password in held, f'{password} in {place}')
        for current, one, two in ((typed['Wrong'], typed['New'], typed['New']), (typed['Wrong'], typed['New'], typed['Again']), (PASSWORD, typed['Short'], typed['Short']), (PASSWORD, typed['Long'], typed['Long']),
                                  ('', typed['New'], typed['New'])):
            look(self.send(me, 'password', currentpassword=current, pass1=one, pass2=two))
        for address, password in (('nowhere-new@example.org', typed['Mail']), ('nowhere', PASSWORD), ('nowhere-new@example.org', PASSWORD)):
            look(self.change(me, newemail=address, emailpassword=password))
        # A form that is used, too old, of another part, and one with a field too many.
        for part, extra in (('password', {'bio': 'x'}), ('talk', {}), ('mail', {'pass1': typed['New']})):
            address, fields = self.form(self.open(me), SAVE, part)
            for sent in ({**fields, **extra, 'currentpassword': typed['Wrong'], 'pass1': typed['New'], 'pass2': typed['New']}, {'csrf_token': fields['csrf_token'], 'currentpassword': typed['Wrong'], 'pass1': typed['New']},
                         {**fields, 'action_token': 'x', 'currentpassword': typed['Wrong']}):
                self.allow(me.acctid, SAVE)
                look(me.request(address, sent))
        for _ in range(3):
            look(self.send(me, 'password', currentpassword=typed['Held'], pass1=typed['New'], pass2=typed['New']))
        look(self.send(me, 'password', currentpassword=typed['Held'], pass1=typed['New'], pass2=typed['New']))
        self.assertEqual(429, seen[-1][0])
        self.query('DELETE FROM faillog')
        look(self.send(me, 'password', currentpassword=PASSWORD, pass1=typed['New'], pass2=typed['New']))
        self.assertEqual((303, PAGE + SAID), seen[-1])
        look(me.request(PAGE))
        self.assertEqual({200, 303, 400, 409, 429}, {status for status, _ in seen})
        self.assertEqual({}, self.query_search([*typed.values(), PASSWORD]) or {}, 'every table')

    # The current password's limits --------------------------------------------------------------------------------------

    def key(self, login):
        return hashlib.sha256(b'signin:' + login.lower().encode()).hexdigest()[:32]

    def fail_elsewhere(self, count, login, address=lambda n: '127.0.0.1', ago=0):
        stamp = self.game(f"echo date('Y-m-d H:i:s', time()-{ago});").strip()
        for n in range(count):
            self.query('INSERT INTO faillog (date,post,ip,acctid,id) VALUES (?,?,?,?,?)', [stamp, FAILED, address(n), 0, self.key(login)])

    def held(self, answer, part, least, most):
        """Over a limit: the sentence, the wait and its header."""
        status, headers, body = answer
        self.assertEqual(429, status, said(body)[:600])
        found = MANY.match(line(body)[1])
        self.assertIsNotNone(found, line(body))
        self.assertTrue(least <= int(found[1]) <= most, found[0])
        self.assertEqual(str(int(found[1]) * 60), headers['Retry-After'])
        return self.refused(answer, 429, part, found[0])

    def try_password(self, client, current='Not the synthetic one'):
        return self.send(client, 'password', currentpassword=current, pass1='A new synthetic one', pass2='A new synthetic one')

    def try_address(self, client, current='Not the synthetic one', address='limits-new@example.org'):
        return self.change(client, newemail=address, emailpassword=current)

    def test_a_wrong_current_password_counts_as_a_failed_sign_in(self):
        for mail in (False, True):
            with self.subTest(account_mail=mail):
                if mail:
                    self.mail_on()
                login = 'Counted' + ('On' if mail else 'Off')
                me = self.me(login)
                self.query('DELETE FROM faillog')
                before = self.state(me)
                row = {'post': FAILED, 'ip': '127.0.0.1', 'acctid': '0', 'id': self.key(login)}
                # Across the two forms and the sign-in page: five for this name from this address.
                self.refused(self.try_password(me), 400, 'password', WRONG)
                self.refused(self.try_address(me), 400, 'email', 'Address change rejected. Check your current password.')
                self.refused(self.try_address(me, address='' if not mail else 'not an address'), 400, 'email', 'Address change rejected. Check your current password.')
                self.assertEqual([row] * 3, [{key: str(value) for key, value in found.items()} for found in self.fails()])
                self.assertEqual((303, 'index.php'), self.sign_in(login, 'Not the synthetic one')[1:])
                # A right one between them counts for nothing and clears nothing.
                self.refused(self.try_address(me, PASSWORD, f'{login.lower()}@example.org'), 400, 'email', 'That is already your address.')
                self.assertEqual(4, len(self.fails()))
                self.refused(self.try_password(me), 400, 'password', WRONG)
                # The sixth, right as it is, is not checked, in either form and at the sign-in page; each is a row that counts for nothing.
                self.held(self.try_password(me, PASSWORD), 'password', 14, 15)
                body = self.held(self.try_address(me, PASSWORD), 'email', 14, 15)
                self.assertEqual('limits-new@example.org', self.form(body, CHANGE)[1]['newemail'])
                self.told(body, '')
                self.assertEqual((303, 'index.php'), self.sign_in(login, PASSWORD)[1:])
                self.assertEqual([FAILED] * 5 + [HELD] * 3, [found['post'] for found in self.fails()])
                self.assertEqual({self.key(login)}, {found['id'] for found in self.fails()})
                self.assertEqual(before[:-1], self.state(me)[:-1])
                self.assertEqual([], self.query('SELECT eventid FROM account_mail_log'), 'no try of a change of address was counted')
                # A box left empty is no try, and what else is wrong with the form is said before the password is asked about.
                self.refused(self.send(me, 'password', currentpassword='', pass1='A new synthetic one', pass2='A new synthetic one'), 400, 'password', 'Nothing was changed. Type your current password too.')
                self.assertEqual(8, len(self.fails()))
                # After the window the right one is good again.
                self.query('UPDATE faillog SET date=DATE_SUB(date, INTERVAL 16 MINUTE)')
                self.saves(me, self.try_password(me, PASSWORD), 'password', "Your password is changed. You're signed out everywhere else.")
                self.assertEqual(8, len(self.fails()))

    def test_the_other_two_limits(self):
        me = self.me('Address')
        # Twenty from this address, whatever the name.
        self.fail_elsewhere(19, 'SomebodyElse')
        self.refused(self.try_password(me), 400, 'password', WRONG)
        self.held(self.try_password(me, PASSWORD), 'password', 14, 15)
        self.held(self.try_address(me, PASSWORD), 'email', 14, 15)
        self.query('DELETE FROM faillog')
        # Fifty for this name in an hour, from every address, and not one fewer.
        self.fail_elsewhere(49, 'Address', lambda n: f'198.51.100.{n}', 1200)
        self.refused(self.try_address(me), 400, 'email', 'Address change rejected. Check your current password.')
        self.held(self.try_address(me, PASSWORD), 'email', 39, 40)
        self.held(self.try_password(me, PASSWORD), 'password', 39, 40)
        self.assertEqual(('address@example.org', '1'), (self.row(me)['emailaddress'], str(self.row(me)['loggedin'])))
        # The hour over, and another name's failures do not hold this one.
        self.query('UPDATE faillog SET date=DATE_SUB(date, INTERVAL 61 MINUTE)')
        self.fail_elsewhere(50, 'SomebodyElse', lambda n: f'198.51.100.{n}')
        self.saves(me, self.try_address(me, PASSWORD), 'email', 'Your email address has been changed. It is not verified.')

    # The address ----------------------------------------------------------------------------------------------------

    def test_the_address_while_account_mail_is_off(self):
        me = self.me('MailOff')
        self.me('MailTaken')
        body = self.open(me)
        inside = parts(body)['email'][3]
        self.assertEqual('mailoff@example.org', parts(body)['email'][1])
        self.assertIn(OFF, plain(inside))
        self.assertIn('The change takes effect at once.', plain(inside))
        self.assertNotIn('Verify', inside)
        self.setting('blockdupeemail', 1)
        before = self.state(me)
        for address, status, words, field in (('nobody', 400, 'That is not a valid email address.', 'newemail'), ('MAILOFF@example.org', 400, 'That is already your address.', 'newemail'),
                                              ('mailtaken@example.org', 400, 'That address cannot be used.', 'newemail')):
            with self.subTest(address):
                body = self.refused(self.try_address(me, PASSWORD, address), status, 'email', words)
                self.told(body, field)
                self.assertEqual((address, ''), (self.form(body, CHANGE)[1]['newemail'], self.form(body, CHANGE)[1]['emailpassword']))
                self.assertEqual(before, self.state(me))
        body = self.saves(me, self.try_address(me, PASSWORD, ' mailoff-new@example.org '), 'email', 'Your email address has been changed. It is not verified.')
        self.assertEqual('mailoff-new@example.org', parts(body)['email'][1])
        self.assertEqual(({'emailaddress', 'emailverified'}, {}), self.changed(before, self.state(me)))
        self.setting('requireemail', 1)
        self.told(self.refused(self.try_address(me, PASSWORD, ''), 400, 'email', 'This game requires an email address.'), 'newemail')
        self.setting('requireemail', 0)
        body = self.saves(me, self.try_address(me, PASSWORD, ''), 'email', 'Your email address has been removed.')
        self.assertEqual(('None', ''), (parts(body)['email'][1], self.row(me)['emailaddress']))
        self.refused(self.try_address(me, PASSWORD, ''), 400, 'email', 'That is already your address.')
        # Three changes a day: two were counted, the taken one among them.
        self.saves(me, self.try_address(me, PASSWORD, 'mailoff-3@example.org'), 'email', 'Your email address has been changed. It is not verified.')
        body = self.refused(self.try_address(me, PASSWORD, 'mailoff-4@example.org'), 429, 'email', 'Too many address changes were asked for this account. Try again later.')
        self.assertEqual('mailoff-4@example.org', self.form(body, CHANGE)[1]['newemail'])
        # What only account mail does, asked for by a form that is not on the page.
        self.allow(me.acctid, VERIFY)
        self.refused(me.request(VERIFY, {'csrf_token': self.form(body, CHANGE)[1]['csrf_token']}), 409, 'email', EXPIRED)
        self.assertEqual([], self.mail.raw())

    def test_the_address_while_account_mail_is_on(self):
        self.mail_on()
        me = self.me('MailLinks')
        self.put(me.acctid, emailverified='')
        body = self.open(me)
        inside = parts(body)['email'][3]
        self.assertEqual('maillinks@example.org, not verified', parts(body)['email'][1])
        self.assertIn('Password recovery by email works only for a verified address.', plain(inside))
        self.assertIn('The address changes only when you open the link mailed to the new address and confirm it.', plain(inside))
        # Verify is the gold one while there is something to verify.
        self.assertEqual([('button rz-button-primary', 'Verify'), ('button', 'Change My Address')], re.findall(r'<button type="submit" class="([^"]*)"[^>]*>(.*?)</button>', inside))
        before = self.state(me)
        request = self.form(body, VERIFY)
        answers = self.together(me, request, request)
        self.assertEqual([303, 303], [status for status, _, _ in answers])
        body = self.saves(me, answers[0], 'email', 'A link to confirm your address is on its way to it. It works for 24 hours. Check your spam folder too.')
        self.assertEqual(1, len(self.mail.raw()), 'two presses at once send one')
        self.assertEqual((set(), {}), self.changed(before, self.state(me)))
        # Used, over its limit, refused by the mail, and verified meanwhile.
        self.allow(me.acctid, VERIFY)
        self.refused(me.request(*request), 409, 'email', EXPIRED)
        self.mail.answer(1)
        self.refused(me.request(*self.form(self.open(me), VERIFY)), 500, 'email', 'The mail could not be sent. Try again later.')
        self.mail.answer(0)
        self.saves(me, me.request(*self.form(self.open(me), VERIFY)), 'email', 'A link to confirm your address is on its way to it. It works for 24 hours. Check your spam folder too.')
        self.refused(me.request(*self.form(self.open(me), VERIFY)), 429, 'email', 'Too many links were sent for this account. Try again later.')
        late = self.form(self.open(me), VERIFY)
        self.query('UPDATE accounts SET emailverified=emailaddress WHERE acctid=?', [me.acctid])
        self.allow(me.acctid, VERIFY)
        body = self.refused(me.request(*late), 409, 'email', 'Your address is already verified.')
        self.assertEqual('maillinks@example.org, verified', parts(body)['email'][1])
        inside = parts(body)['email'][3]
        self.assertIn('A notice goes to your current address.', plain(inside))
        self.assertEqual([('button rz-button-primary', 'Change My Address')], re.findall(r'<button type="submit" class="([^"]*)"[^>]*>(.*?)</button>', inside))
        # Turned off between the page and the press.
        self.put(me.acctid, emailverified='')
        late = self.form(self.open(me), VERIFY)
        self.setting('account_mail', 0)
        self.allow(me.acctid, VERIFY)
        self.refused(me.request(*late), 409, 'email', 'Email verification is not available on this game.')
        self.setting('account_mail', 1)

    def test_a_change_of_address_while_account_mail_is_on(self):
        self.mail_on()
        self.setting('blockdupeemail', 1)
        me = self.me('MailChange')
        self.me('MailOther')
        before = self.state(me)
        for address, words in (('', 'That is not a valid email address.'), ('nobody@', 'That is not a valid email address.'), ('mailchange@example.org', 'That is already your address.'),
                               ('mailother@example.org', 'That address cannot be used.')):
            body = self.refused(self.try_address(me, PASSWORD, address), 400, 'email', words)
            self.told(body, 'newemail')
            self.assertEqual(address, self.form(body, CHANGE)[1]['newemail'])
        self.assertEqual((before, []), (self.state(me), self.mail.raw()))
        request = self.form(self.open(me), CHANGE)
        request = (request[0], {**request[1], 'newemail': 'mailchange-new@example.org', 'emailpassword': PASSWORD})
        answers = self.together(me, request, request)
        self.assertEqual([303, 303], [status for status, _, _ in answers])
        body = self.saves(me, answers[0], 'email', 'A link to confirm the new address is on its way to it. Your address changes only when you open the link and confirm it.')
        self.assertEqual(['mailchange-new@example.org', 'mailchange@example.org'], [message['To'] for message in self.mail.messages()], 'one link, and one notice')
        self.assertIn('A change of address is waiting: open the link mailed to the new address to confirm it.', plain(parts(body)['email'][3]))
        self.assertNotIn('mailchange-new', body)
        self.assertEqual((set(), {}), self.changed(before, self.state(me)))
        self.mail.answer(1)
        body = self.refused(self.try_address(me, PASSWORD, 'mailchange-3@example.org'), 500, 'email', 'The mail could not be sent. Try again later.')
        self.assertEqual('mailchange-3@example.org', self.form(body, CHANGE)[1]['newemail'])
        self.mail.answer(0)
        self.refused(self.try_address(me, PASSWORD, 'mailchange-4@example.org'), 429, 'email', 'Too many address changes were asked for this account. Try again later.')
        # An account with no address has none to verify.
        me = self.me('MailNone')
        self.put(me.acctid, emailaddress='', emailverified='')
        body = self.open(me)
        self.assertEqual('None', parts(body)['email'][1])
        self.assertNotIn('Verify', parts(body)['email'][3])

    def test_hiding_the_reminder_from_another_page_comes_back_to_preferences(self):
        self.mail_on()
        me = self.me('Reminder', STORED | {'verifyprompt': 'another address'})
        self.put(me.acctid, emailverified='')
        square = self.show(me, 'village.php')
        self.assertIn('rz-verify-prompt', square)
        fields = next(fields for action, fields in Form(square).forms if action == HIDE)
        before = self.state(me)
        self.saves(me, me.request(HIDE, fields), 'email', 'The reminder is hidden until your address changes.')
        self.assertEqual((set(), {'verifyprompt': hashlib.sha256(b'reminder@example.org').hexdigest()}), self.changed(before, self.state(me)))
        self.assertNotIn('rz-verify-prompt', self.show(me, 'village.php'))
        before = self.state(me)
        for sent, status in (({**fields, 'bio': 'x'}, 400), ({}, 403), (None, 403)):
            self.allow(me.acctid, HIDE)
            self.assertEqual(status, me.request(HIDE, sent)[0])
        self.assertEqual(before, self.state(me))

    # Deleting a character -----------------------------------------------------------------------------------------------

    def test_deleting_is_there_where_the_host_allows_it_and_for_the_living(self):
        me = self.me('Living')
        self.assertNotIn('delete', parts(self.open(me)))
        address = f'prefs.php?op=suicide&userid={me.acctid}'
        # Not allowed: its address saves nothing and asks nothing.
        token = self.form(self.open(me), SAVE, 'talk')[1]['csrf_token']
        before = self.state(me)
        self.allow(me.acctid, address)
        self.assertIn(OLD, said(self.page(me.request(address, {'csrf_token': token, 'confirmed': '1'}), 409, 'Preferences')))
        self.assertEqual(before, self.state(me))
        self.setting('selfdelete', 1)
        body = self.open(me)
        self.assertEqual(('Delete Character', 'Gone for good'), parts(body)['delete'][:2])
        self.assertEqual('delete', list(parts(body))[-1])
        self.assertEqual('Delete Character', plain(re.sub(r'<input[^>]*>', '', parts(body)['delete'][3])))
        self.assertIn('class="button rz-button-danger"', parts(body)['delete'][3])
        self.put(me.acctid, alive=0, hitpoints=0)
        body = self.open(me)
        self.assertNotIn('delete', parts(body))
        self.assertEqual('The Shades', wayout(body))
        self.assertEqual([], menu(body))
        self.assertIn('shades.php', self.allowed(me))
        # The dead save their preferences as the living do.
        self.saves(me, self.send(me, 'mail', emailonmail='1'), 'mail', 'What comes with your mail is saved.')

    def test_the_question(self):
        self.setting('selfdelete', 1)
        for number, (kills, level, words) in enumerate([(0, 1, 'Level 1, no dragon kills. This is for good.'), (1, 8, 'Level 8, 1 dragon kill. This is for good.'), (12, 15, 'Level 15, 12 dragon kills. This is for good.')]):
            with self.subTest(kills=kills):
                me = self.me(f'Goes{number}', dragonkills=kills, level=level, dragonpoints=self.serialized(['ff'] * kills), name=f'`^Yeoman`0 Goes{number}')
                address = f'prefs.php?op=suicide&userid={me.acctid}'
                body = self.open(me)
                before = self.state(me)
                body = self.page(me.request(*self.form(body, address)), 200, 'Preferences')
                card = re.search(r"<section class='rz-ask rz-staff-question'.*?</section>", body, re.S)[0]
                self.assertEqual(f'Delete Yeoman Goes{number}?', plain(re.search(r'<h2[^>]*>(.*?)</h2>', card)[1]))
                self.assertEqual([words, 'Goes: your character, what you said and the replies to it, your mail and your news.', 'Stays: the news line that says you left, and what the staff must keep, with your name taken out.'],
                                 [plain(found) for found in re.findall(r'<p>(.*?)</p>', card, re.S)])
                self.assertRegex(card, r"<button type='submit' class='button rz-button-danger'>Delete My Character</button> <a class='button' href=\"prefs\.php\">Keep Playing</a>")
                fold = re.search(r'</section>\s*<div class="rz-folds rz-prefs-exactly"><details class="rz-fold"><summary><b>(.*?)</b></summary>(.*?)</details>', body, re.S)
                self.assertEqual('Exactly what goes and what stays', fold[1])
                self.assertEqual(DELETED, [plain(found) for found in re.findall(r'<p>(.*?)</p>', fold[2], re.S)])
                self.assertEqual('Preferences', wayout(body))
                self.assertEqual([], menu(body))
                self.assertNotIn('class="rz-scene', body)
                self.assertEqual(before, self.state(me))
                # Keep Playing and the way out lead back; the answer deletes, once.
                body = self.page(me.request('prefs.php'), 200, 'Preferences')
                sent = self.form(self.page(me.request(*self.form(body, address)), 200, 'Preferences'), address)
                self.assertEqual('1', sent[1]['confirmed'])
                self.assertIn('That answer is not one the question offered.', said(self.page(me.request(sent[0], {**sent[1], 'confirmed': '2'}), 400)))
                self.assertEqual(before, self.state(me))
                sent = self.form(self.page(me.request(*self.form(self.open(me), address)), 200), address)
                status, headers, _ = me.request(*sent)
                self.assertEqual((303, 'index.php'), (status, headers.get('Location')))
                self.assertEqual([], self.query('SELECT acctid FROM accounts WHERE acctid=?', [me.acctid]))

    # What is kept ---------------------------------------------------------------------------------------------------

    def test_what_was_typed_is_not_kept_and_the_kept_page_still_works(self):
        me = self.me('Kept', STORED)
        kept = lambda: self.query('SELECT output FROM accounts_output WHERE acctid=?', [me.acctid])[0]['output']  # noqa: E731
        for part, values, status in (('about', {'words': 'zqtyped' + 'x' * 300}, 400), ('talk', {'timeoffset': 'zqtyped', 'timeformat': 'zqtyped'}, 400)):
            with self.subTest(part):
                body = self.open(me)
                page = kept()
                sent = self.edit(me, **values) if part == 'about' else self.send(me, part, body, **values)
                self.assertEqual(status, sent[0])
                self.assertIn('zqtyped', sent[2])
                row = self.row(me)
                self.assertEqual((page, 'prefs.php'), (kept(), row['restorepage']))
                self.assertNotIn('zqtyped', json.dumps(row) + ' '.join(file.read_text(errors='replace') for file in self.sessions.iterdir()))
                # Asked for again, the page the form was on comes back, its forms and its links good.
                again = self.page(me.request('badnav.php'), 200, 'Preferences')
                self.assertNotIn('zqtyped', again)
                self.saves(me, self.send(me, 'mail', again, emailonmail='0'), 'mail', 'What comes with your mail is saved.')
                body = self.open(me)
                self.assertEqual(400, self.send(me, 'talk', body, timeoffset='zqtyped')[0])
                again = self.page(me.request('badnav.php'), 200, 'Preferences')
                way = html.unescape(re.search(r'<a class="rz-wayout" href="([^"]+)"', again)[1])
                self.assertEqual(200, me.request(way)[0])
        # Refused over and over, the page allows no more than its own links and the kept page's.
        body = self.open(me)
        counts = []
        for _ in range(5):
            answer = self.send(me, 'talk', body, timeoffset='zqtyped')
            body = self.refused(answer, 400, 'talk', 'Hours have to be a number, such as 2 or -5. Nothing was saved.')
            counts.append(len(self.read(self.row(me)['allowednavs'])))
        self.assertEqual(1, len(set(counts[1:])), counts)
        self.put(me.acctid, emailaddress='kept@example.org')
        answer = self.try_address(me, PASSWORD, 'zqtyped')
        self.assertIn('value="zqtyped"', answer[2])
        self.assertNotIn('zqtyped', kept() + json.dumps(self.row(me)))

    def test_an_older_template_and_the_safe_frame_give_whole_pages(self):
        with self.older_template('formalert|wayout|next|small', 1):
            me = self.me('OlderCopy')
            self.setting('selfdelete', 1)
            self.assertEqual('about', next(name for name, found in parts(self.open(me)).items() if found[2]))
            self.refused(self.try_password(me), 400, 'password', WRONG)
            self.saves(me, self.send(me, 'mail', emailonmail='1'), 'mail', 'What comes with your mail is saved.')
            address = f'prefs.php?op=suicide&userid={me.acctid}'
            self.assertIn('Keep Playing', self.page(me.request(*self.form(self.open(me), address)), 200, 'Preferences'))
        # A template the game refuses: the safe frame, whole, with the credits; the refusal is logged, and nothing else is.
        self.setting('selfdelete', 0)
        with self.template('<!--!header--><html><!--!footer--></html>'):
            me = self.me('SafeFrame')
            body = self.open(me)
            self.assertEqual(['about', 'talk', 'mail', 'email', 'password', 'language'], list(parts(body)))
            self.assertEqual('Degolburg', wayout(body))
            self.unedited(self.edit(me, words='x' * 256), 400, 'Your words are 1 letter too long. Shorten them and save again. Nothing was saved.')
            self.edited(me, self.edit(me, words='Fits.'))
            self.refused(self.send(me, 'talk', timeoffset='x'), 400, 'talk', 'Hours have to be a number, such as 2 or -5. Nothing was saved.')
        self.assertEqual([], [line for line in self.error_log.read_text().splitlines() if 'the safe frame is used' not in line])
        self.error_log.write_text('')


if __name__ == '__main__':
    unittest.main()
