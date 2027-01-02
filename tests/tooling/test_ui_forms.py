"""Forms, buttons and tables in the Resurrection UI (Phase 5 task 9, docs/history/phase-5/PHASE5-TASK9-FORMS-20261031.md).

Static: runs wherever the suite runs (Baseline integrity too). It checks that

- no page or bundled module prints presentation inline (<font>, bgcolor=, style=) except the allow-listed places, each
  with its reason (until Phase 5 task 15 resurrection_presentation() in lib/output.php and showform()'s tab script
  kept 1.1.2's markup for the old skins; the skins are gone, and so are those places);
- every input the hand-fixed pages print, and every one showform() prints, has a bound label;
- showform()'s tabs in the Resurrection template carry no inline event handler, and assets/ui/showform.js does the work;
- the stylesheet draws buttons, inputs, tabs and tables as docs/UI-DESIGN-SPEC.md says.

The rendered pages (one primary per form, the tabs' aria-selected) are checked
in tests/unit/FormsRenderTest.php.
"""
from pathlib import Path
import importlib.util
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
CSS = ROOT / 'assets' / 'ui' / 'resurrection.css'
SCRIPT = ROOT / 'assets' / 'ui' / 'showform.js'
INLINE = re.compile(r'<font|bgcolor=|style=', re.I)
# Not game pages: Composer's packages and the tests. (The 1.1.2 skins were skipped too, until task 15 removed them.)
SKIPPED = ('vendor', 'tests', '.git')

# Each place inline presentation may stay, with why. (file, text on the line, reason)
ALLOWED = [
    ('lib/installer/installer_sqlstatements.php', "'Gypsy Bandit'",
     "data: the Gypsy Bandit's stored creature script, which CreatureAi::supported() recognizes by its SHA-256; the "
     "pickpocket's output is printed by lib/extended-battle.php, which uses classes"),
    # The about page's module list was 1.1.2's table until maintenance task 72.
    # The safe frame's bar parts drew their fill width inline until Phase 6 task 3; they use rz-fill-N classes now.
]

# The pages task 9 fixes by hand: every input they print has a bound label (<label for> or a wrapping <label>). The
# commentary's player form only (talkform(); its Add box is labelled in viewcommentary()): the moderation controls in
# viewcommentary() are an operator's, listed for task 11.
HAND_FIXED = [('create.php', None), ('bank.php', None), ('lib/bank_page.php', None), ('prefs.php', None), ('lib/commentary.php', 'talkform'),
              ('lib/mail/case_write.php', None), ('lib/mail/case_address.php', None), ('lib/petition/petition_default.php', None),
              ('lib/inn/inn_room.php', None), ('healer.php', None), ('lib/equipment_authority.php', None)]
# Operator controls inside a hand-fixed page, left for task 11 (admin and editor forms) with the others it lists. Task 11
# labelled the last one (talkform()'s section chooser, in moderate.php's list of every place); the admin pages are checked
# in test_ui_popups_admin.py.
OPERATOR = {}
# Controls that need no label of their own: buttons say what they do, hidden inputs show nothing.
UNLABELLED_TYPES = {'hidden', 'submit', 'button', 'reset', 'image'}

# Phase 6 task 8 (S5): the pages whose inputs the readiness review found unlabelled, and the pages whose radio buttons and
# checkboxes were 20px targets. Maintenance task 26 added Deimos' Haberdashery's gold box, which 2.6 left unlabelled.
S5_LABELLED = ['list.php', 'modules/cedrikspotions.php', 'modules/dag/run.php', 'modules/dag/table.php',
               'modules/dag/misc_functions.php', 'modules/haberdasher.php', 'modules/dag/bounty_pages.php', 'lib/translation_pages.php']
# Since maintenance task 50 sign-up's Female and Male are in the template's signuppick part. The companion editor's went with task 81: each of its
# questions is a list to choose from (S5_LISTS).
S5_CHOICES = ['templates/resurrection.htm', 'src/Ui/SafeFrame.php', 'modules/cedrikspotions.php', 'lib/motd_pages.php', 'lib/staff_parts.php']
S5_LISTS = ['companions.php', 'lib/companion_pages.php', 'mounts.php', 'lib/mount_pages.php', 'modules/drinks/misc_functions.php', 'lib/drink_pages.php', 'lib/mount_companion_editor.php',
            # Maintenance task 82b: the bounties' two choices of an order's direction are gone, and nothing is drawn here any more.
            'modules/dag/misc_functions.php']
# The small links that are 44px tap targets: the envelope that writes to a player (maintenance task 57: in the row of every list
# of players, and a button on a player's page; until then an icon with the class rz-tap on both), and the module list's links:
# the one to the modules' source, and each "Download" on a module's row, with the class rz-tap (maintenance task 72; until then
# each in an rz-tap-wrap span of 1.1.2's table). File => (links, how).
S5_TAP_LINKS = {'lib/player_row.php': (1, 'envelope'), 'lib/player_page.php': (1, 'button'), 'lib/about/about_listmodules.php': (1, 'tap'),
                'lib/help_view.php': (1, 'tap')}
# The lines of running text among them, whose links sit in a sentence (each file => the line's start).
S5_RUNNING_TEXT = {'lib/about/about_listmodules.php': 'output("Each module is its author\'s work, credited under'}


def sources():
    for path in sorted(ROOT.rglob('*.php')):
        rel = path.relative_to(ROOT)
        if rel.parts[0] in SKIPPED or rel.parts[0].startswith('.') or rel.name == 'dbconnect.php':
            continue
        yield str(rel), path.read_text(errors='replace')


def function_body(text, name):
    start = text.index('function ' + name + '(')
    return start, text.index('\n}\n', start)


def controls(text):
    """The <input>, <select> and <textarea> tags in a PHP file's strings that need a label, as written."""
    found = []
    for tag in re.finditer(r'<(input|select|textarea)\b([^>]*)>', text):
        kind = re.search(r'''type=["']?([a-z]+)''', tag.group(2))
        if tag.group(1) == 'input' and kind and kind.group(1) in UNLABELLED_TYPES:
            continue
        # Generated tag text (`"<input type='"`) and the old forms' runtime type ('$type') are checked where they render.
        if tag.group(1) == 'input' and re.search(r'''type=["']?\$''', tag.group(2)):
            continue
        found.append(tag.group(0))
    return found


class InlinePresentationTest(unittest.TestCase):
    def test_no_inline_presentation_outside_the_allow_list(self):
        found = []
        used = set()
        for rel, text in sources():
            for number, line in enumerate(text.split('\n'), 1):
                if not INLINE.search(line):
                    continue
                allowed = None
                for n, (path, needle, _) in enumerate(ALLOWED):
                    if path != rel:
                        continue
                    if needle in line:
                        allowed = n
                if allowed is None:
                    found.append(f'{rel}:{number}: {line.strip()[:120]}')
                else:
                    used.add(allowed)
        self.assertEqual([], found)
        # No stale entry: each allowed place is still there.
        self.assertEqual(set(range(len(ALLOWED))), used)

    def test_appoencode_goes_through_the_map_and_the_old_tab_script_is_gone(self):
        # appoencode()'s `c, `> and `< go through the map, one class each. Until Phase 5 task 15 the map kept each entry's
        # 1.1.2 markup for a 1.1.2 skin, and showform() 1.1.2's tab script; the skins are gone, and so are both.
        output = (ROOT / 'lib' / 'output.php').read_text()
        start, end = function_body(output, 'resurrection_presentation')
        self.assertTrue(output[start:end].endswith('\treturn $markup[$key];'))
        self.assertNotIn('function resurrection_ui(', output)
        appo = output[output.index('function appoencode('):]
        for key in ('center', 'float-right', 'float-left'):
            self.assertIn(f'resurrection_presentation("{key}")', appo, key)
        self.assertNotIn("<div align='center'>", appo)
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        for needle in ('function prepare_form(', 'showFormTabClick', "class='trhead' style=", "<div style='display: block;'>",
                       'function increase(', 'case "theme"'):
            self.assertNotIn(needle, showform, needle)


class LabelTest(unittest.TestCase):
    def assertLabelled(self, rel, text):
        missing = []
        for tag in controls(text):
            if (rel, tag) in OPERATOR:
                continue
            # Task 11's helpers (lib/output.php): the id resurrection_control_id() gives and the label naming it.
            helper = re.search(r'''resurrection_control_id\(('[^']*'|"[^"]*")''', tag)
            if helper and (f'resurrection_label_open({helper.group(1)})' in text or f'resurrection_label_for({helper.group(1)},' in text):
                continue
            control = re.search(r'''\bid=["']?([A-Za-z0-9_$\-{}]+)''', tag)
            if control is None:
                # A control wrapped in its label: "<label><input ...".
                if not re.search(r'<label>\s*' + re.escape(tag[:20]), text):
                    missing.append(tag)
                continue
            name = control.group(1)
            # A <label for>, written out or through the mail form's $label() helper.
            if not re.search(r'''for=(\\?["'])''' + re.escape(name) + r'''\1''', text) and f"$label('{name}'," not in text:
                missing.append(tag)
        self.assertEqual([], missing, rel)

    def test_the_hand_fixed_pages_label_every_input(self):
        for rel, function in HAND_FIXED:
            text = (ROOT / rel).read_text()
            if function is not None:
                start, end = function_body(text, function)
                self.assertLabelled(rel, text[start:end])
            else:
                self.assertLabelled(rel, text)

    def test_the_s5_pages_label_every_input(self):
        # Phase 6 task 8 (S5; PHASE6-RC-READINESS-20261106.md, 6.5): the Warriors list's name search, Cedrik's gem wish,
        # and Dag's player and admin bounty forms.
        for rel in S5_LABELLED:
            with self.subTest(rel):
                self.assertLabelled(rel, (ROOT / rel).read_text())
        # Maintenance task 66: the haberdashery's gold box is the shared one, labelled by the id it is given.
        box = (ROOT / 'lib' / 'shop_view.php').read_text()
        self.assertIn('''<label for="' . $id . '">''', box)
        self.assertIn('''<input id="' . $id . '" name="' . $name . '"''', box)
        self.assertIn("'amount', 'rz-hat')", (ROOT / 'modules' / 'haberdasher.php').read_text())

    def test_the_s5_choices_sit_inside_their_labels(self):
        # Phase 6 task 8 (S5, 6.6): each radio button and checkbox on these pages is inside a <label>, which the
        # stylesheet makes its 44px tap target (StylesheetTest.test_tap_targets).
        for rel in S5_CHOICES:
            with self.subTest(rel):
                text = (ROOT / rel).read_text()
                choices = [m for m in re.finditer(r"""<input\b[^>]*?type=['"](radio|checkbox)['"]""", text)]
                self.assertTrue(choices, rel)
                outside = [text[m.start():m.end()] for m in choices if not text[:m.start()].endswith('<label>')]
                self.assertEqual([], outside, rel)
        # Maintenance task 81: these editors draw no box of their own at all; each is lib/staff_parts.php's, with its label and its help.
        for rel in S5_LISTS:
            with self.subTest(rel):
                self.assertNotRegex((ROOT / rel).read_text(), r'<(?:input|select|textarea)\b')
        self.assertRegex((ROOT / 'lib' / 'editor_pages.php').read_text(), r'resurrection_staff_(?:text|textarea|choice)\(')

    def test_the_s5_small_links_are_tap_targets(self):
        # Phase 6 task 8 (S5, 6.6): the links that write to a player are the row's envelope and a button, and the module list's
        # links carry rz-tap; the stylesheet makes each 44px each way (StylesheetTest.test_tap_targets).
        envelope = re.search(r'(?m)^\.rz-content a\.rz-who-mail \{([^}]*)\}', CSS.read_text()).group(1)
        self.assertIn('width: var(--touch-target); height: var(--touch-target);', envelope)
        self.assertNotIn('mail.php?op=write', (ROOT / 'list.php').read_text())
        for rel, (count, how) in S5_TAP_LINKS.items():
            with self.subTest(rel):
                lines = (ROOT / rel).read_text().splitlines()
                # The module list's paragraph above the table (maintenance task 27) is running text, its two links in its
                # sentences, 44px tall on a phone (test_a_link_in_the_helps_and_abouts_text_is_a_tap_target).
                at = [n for n, line in enumerate(lines)
                      if re.search(r"""<a (?:class=["'][^"']*["'] )?href=(?:\\?["'])(?:mail\.php\?op=write|http|" \. htmlspecialchars\(resurrection_modules_url\(\)|" \. htmlspecialchars\(\$download)""", line)
                      and not line.strip().startswith(S5_RUNNING_TEXT.get(rel, '\0'))]
                self.assertEqual(count, len(at), rel)
                for n in at:
                    if how == 'envelope':
                        self.assertIn('<a class="rz-who-mail" href="mail.php?op=write', lines[n], rel)
                    elif how == 'button':
                        self.assertIn('class=\'" . resurrection_button_class() . "\'', lines[n], rel)
                    else:
                        self.assertIn("<a class='rz-tap' href='", lines[n], rel)

    def test_previewfield_inputs_are_labelled_where_they_are_used(self):
        # lib/forms.php's previewfield() prints input$name; each caller labels it.
        forms = (ROOT / 'lib' / 'forms.php').read_text()
        self.assertIn("id='input$name'", forms)
        self.assertIn("<label for='inputinsertcommentary'>", (ROOT / 'lib' / 'commentary.php').read_text())
        self.assertIn('<label for="inputbody">', (ROOT / 'lib' / 'mail_view.php').read_text())

    def test_showform_labels_every_control(self):
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        # One id per control, its row's <label for>; a group of choices labels each choice.
        self.assertIn('function showform_control_id($form, $key){', showform)
        self.assertIn("<label for='$id'>", showform)
        for tag in controls(showform):
            if 'id=' in tag:
                continue
            # The checklist, radio and bitfield choices: each inside its own <label>.
            self.assertTrue(re.search(r'<label>\s*' + re.escape(tag[:24]), showform), tag)


class TabsTest(unittest.TestCase):
    def test_showform_tabs_without_inline_handlers(self):
        showform = (ROOT / 'lib' / 'showform.php').read_text()
        start, end = function_body(showform, 'showform_tabs')
        tabs = showform[start:end]
        for needle in ("role='tablist'", "role='tab'", "aria-selected='$selected'", "aria-controls='showFormTable$x'",
                       "data-rz-tabs='$form' hidden"):
            self.assertIn(needle, tabs, needle)
        self.assertIsNone(re.search(r'\bon[a-z]+=', tabs, re.I))
        self.assertIn("role='tabpanel' aria-labelledby='showFormButton$title_id'", showform)
        output = (ROOT / 'lib' / 'output.php').read_text()
        script = output[slice(*function_body(output, 'resurrection_form_script'))]
        self.assertIn('if ($done) return "";', script)
        self.assertIn('return "<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/showform.js\')."\\" defer></script>";', script)

    def test_the_form_script(self):
        script = SCRIPT.read_text()
        self.assertTrue(script.isascii())
        for needle in ("querySelectorAll('[data-rz-tabs]')", "setAttribute('aria-selected'", "tab.tabIndex = on ? 0 : -1;",
                       "'ArrowRight'", "'ArrowLeft'", "'Home'", "'End'", "list.hidden = false;", "data-rz-resize",
                       "index.name = 'showFormTabIndex';",
                       "box.rows + step > 3 && box.rows + step < 50"):
            self.assertIn(needle, script, needle)
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import '):
            self.assertNotIn(unsafe, script, unsafe)
        # A button's confirmation moved to assets/ui/behaviors.js, on every page, with every other confirmation (Phase 6
        # task 3), so a button is asked once. Maintenance task 21 removed it there too: an action that cannot be undone
        # asks on a page from the server, and no script asks in the browser.
        self.assertNotIn('data-rz-confirm', script.split('*/', 1)[1])
        for name in ('behaviors.js', 'showform.js'):
            code = (ROOT / 'assets' / 'ui' / name).read_text()
            for asking in ('data-rz-confirm', 'confirm(', 'alert(', 'prompt('):
                self.assertNotIn(asking, code.split('*/', 1)[1], (name, asking))


class StylesheetTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()

    def rule(self, selector):
        found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', self.css)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_buttons(self):
        button = self.rule('.button, button, input[type="submit"], input[type="button"], input[type="reset"]')
        for value in ('min-height: var(--touch-target);', 'padding: 0 16px;', 'background: transparent;', 'color: var(--text);',
                      'border: 1px solid var(--input-border);', 'border-radius: var(--radius-control);', 'margin: 4px 8px 4px 0;'):
            self.assertIn(value, button, value)
        primary = self.rule('.rz-button-primary, input.rz-button-primary')
        for value in ('background: var(--accent);', 'color: var(--ground);', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, primary, value)

    def test_inputs(self):
        inputs = self.rule('input:not([type]), input[type="text"], input[type="password"], input[type="number"], input[type="email"],\n'
                           'input[type="search"], input[type="url"], input[type="tel"], select, textarea')
        for value in ('min-height: var(--touch-target);', 'background: var(--panel);', 'border: 1px solid var(--input-border);',
                      'border-radius: var(--radius-control);'):
            self.assertIn(value, inputs, value)
        self.assertNotIn('--raised', inputs)
        self.assertIn('color: var(--muted);', self.rule('::placeholder'))
        self.assertIn('min-height: 88px;', self.rule('textarea'))

    def test_tap_targets(self):
        # Phase 6 task 8 (S5): 44px (--touch-target) for the rz-tap links, and each
        # radio button's and checkbox's label.
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertRegex(tokens, r'--touch-target:\s*44px;')
        # A shop's button is 48px tall and at least 104px wide at every width, and its quiet link 48px tall (maintenance task 58).
        self.assertIn('min-height: 48px;', self.rule('.rz-content .rz-ware .button, .rz-content .rz-yours-does .button'))
        self.assertIn('min-height: 48px;', self.rule('.rz-short'))
        tap = self.rule('.rz-content a.rz-tap, .rz-content .rz-tap-wrap > a')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, tap, value)
        choice = self.rule('.rz-content label:has(> input[type="checkbox"]), .rz-content label:has(> input[type="radio"])')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, choice, value)

    def test_tabs(self):
        self.assertIn('flex-wrap: wrap;', self.rule('.rz-tabs'))
        self.assertIn('display: none;', self.rule('.rz-tabs[hidden]'))
        active = self.rule('.rz-tab-button[aria-selected="true"]')
        self.assertIn('background: var(--accent);', active)
        self.assertIn('color: var(--ground);', active)

    def test_tables(self):
        head = self.rule('.trhead, .trhead td, .trhead th')
        for value in ('background: var(--raised);', 'color: var(--muted);', 'font-size: var(--size-label);',
                      'letter-spacing: var(--tracking-label);', 'text-transform: uppercase;'):
            self.assertIn(value, head, value)
        self.assertIn('background: var(--panel);', self.rule('.trlight'))
        self.assertIn('background: var(--header);', self.rule('.trdark'))
        self.assertIn('box-shadow: inset 3px 0 0 var(--accent);', self.rule('.trhilight > td:first-child, .trhilight > th:first-child'))
        scroll = self.rule('.rz-content table')
        self.assertIn('overflow-x: auto;', scroll)
        self.assertIn('max-width: 100%;', scroll)
        self.assertIn('text-align: right;', self.rule('.rz-content td[align="right"], .rz-content th[align="right"]'))

    def test_the_event_trigger_table_sits_its_cells_beside_the_button(self):
        """Maintenance task 22d (TESTS 4, the part CI can check): a developer's "Special event triggers" table
        (module_display_events(), lib/modules.php) is the event-triggers grid, whose cells sit in the middle of each row,
        beside the row's 44px button; the game's other tables set theirs at the top. The rule wins over that one, and no
        other rule names the table. tests/browser/event_triggers.py measures each row in all five places (the result in
        docs/history/maintenance/MAINT22D-20261205.md); tests/tooling/test_event_triggers_http.py checks the class in each."""
        modules = (ROOT / 'lib' / 'modules.php').read_text()
        start, end = function_body(modules, 'module_display_events')
        self.assertIn('rawoutput("<table cellspacing=\'1\' cellpadding=\'2\' border=\'0\'".resurrection_presentation("event-triggers").">");',
                      modules[start:end])
        output = (ROOT / 'lib' / 'output.php').read_text()
        self.assertIn('"event-triggers" => " class=\'rz-grid rz-event-triggers\'",', output)
        self.assertEqual('vertical-align: middle;', self.rule('.rz-content table.rz-event-triggers td').strip())
        self.assertIn('vertical-align: top;', self.rule('.rz-content td, .rz-content th'))
        self.assertEqual(1, len(re.findall(r'rz-event-triggers', self.css)))

    def test_the_presentation_classes(self):
        output = (ROOT / 'lib' / 'output.php').read_text()
        start, end = function_body(output, 'resurrection_presentation')
        classes = set()
        for markup in re.findall(r'''\t\t"[a-z-]+" => ("[^"]*"|'[^']*'),''', output[start:end]):
            for names in re.findall(r"""class=['"]([^'"]+)['"]""", markup):
                # The game's own classes (rz-) and the color codes' (col); "button" and "input" are 1.1.2's.
                classes.update(name for name in names.split() if name.startswith(('rz-', 'col')))
        self.assertIn('rz-grid', classes)
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        for name in sorted(classes):
            self.assertTrue(re.search(r'\.' + re.escape(name) + r'\b', self.css + tokens), name)


class PhoneTablesTest(unittest.TestCase):
    """Phase 6 task 9: on a phone a label-and-field table stacks (rz-stack) and a player-facing list fits the screen
    (rz-fit); admin tables keep their own scroll box. The classes are styled under the phone breakpoint only, so the
    desktop layout does not change. The browser check (390 wide, every crawled page) is in docs/history/phase-6/PHASE6-TASK9-20261112.md."""

    # Maintenance task 50: sign-up is no table any more; each label stands over its field at every width
    # (test_sign_up_is_one_column_of_fields).
    # Maintenance task 81: nor are the mount and companion forms (each group a stacking table under its heading from task 16 until then), whose boxes are
    # the staff's (test_staff_and_translator_links_are_tap_targets_on_a_phone). The class stays for modules, whose guide names it.
    NO_TABLE = ['companions.php', 'lib/companion_pages.php', 'mounts.php', 'lib/mount_pages.php', 'lib/drink_pages.php', 'lib/editor_pages.php']
    # Maintenance task 67: Thornquill's Gallery's wall is a grid of frames, two a line on a phone, and its rolls are rows
    # (two fitted tables from maintenance task 31 until then).
    GALLERY = 'modules/gallery.php'
    # Maintenance task 57: these lists of players are rows, not tables: one a line on a phone, and nothing of them scrolls.
    # Maintenance task 59: Dag's wanted list is one of them. Maintenance task 66: Deimos' Customer List (until then a fitted
    # table, maintenance task 26).
    ROWS = ['list.php', 'hof.php', 'lib/pvplist.php', 'modules/dag/table.php', 'modules/haberdasher.php']

    @classmethod
    def setUpClass(cls):
        css = CSS.read_text()
        start = css.index('@media (max-width: 600px) {')
        depth, end = 0, start
        for end in range(css.index('{', start), len(css)):
            depth += {'{': 1, '}': -1}.get(css[end], 0)
            if depth == 0:
                break
        cls.phone, cls.outside = css[start:end], css[:start] + css[end:]

    def phone_rule(self, selector):
        found = re.search(r'(?m)^  ' + re.escape(selector) + r'\s*\{([^}]*)\}', self.phone)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_label_and_field_tables_stack(self):
        for path in self.NO_TABLE:
            self.assertNotIn('<table', (ROOT / path).read_text(), path)
        self.assertIn('takes `.rz-stack`', (ROOT / 'docs' / 'MODULE-AUTHOR-GUIDE.md').read_text())
        rule = self.phone_rule('.rz-content table.rz-stack, .rz-stack > tbody, .rz-stack > tbody > tr, .rz-stack > tbody > tr > td')
        self.assertIn('display: block;', rule)
        self.assertIn('width: 100%;', rule)
        self.assertIn('width: 100%;', self.phone_rule('.rz-stack select, .rz-stack textarea'))

    def test_sign_up_is_one_column_of_fields(self):
        """Maintenance task 50 (approved by Jim on 2026-12-22): sign-up's form, new or refused. Each field is as wide as the
        form with its label over it; the picture is the short one, and none on a phone, where the form is as wide as the card."""
        css = self.outside
        for rule in ('.rz-signup { display: grid; gap: 20px; max-width: 440px;', '.rz-signup .rz-field > input { width: 100%; }',
                     '.rz-help { color: var(--muted); }', '.rz-why { color: var(--damage);', '.rz-bad > input { border-color: var(--damage); }',
                     '.rz-content:has(> .rz-signup) > .rz-scene { height: var(--scene-height-player); }',
                     '.rz-content .rz-signup .rz-button-big { min-height: 52px; }'):
            self.assertIn(rule, css, rule)
        pick = re.search(r'\.rz-content \.rz-pick > label:has\(> input\[type="radio"\]\) \{([^}]*)\}', css).group(1)
        self.assertIn('min-height: 48px;', pick)
        self.assertIn('display: none;', self.phone_rule('.rz-content:has(> .rz-signup) > .rz-scene'))
        self.assertIn('max-width: none;', self.phone_rule('.rz-signup, .rz-refused'))
        self.assertNotIn('<table', (ROOT / 'create.php').read_text())

    def test_the_pages_a_mailed_link_opens(self):
        """Maintenance task 50b (approved by Jim on 2026-12-22 and 2026-12-23): account.php. A button is as wide as its
        words, and as wide as the card on a phone; a field is sign-up's, as wide as the form with its label over it. Since
        maintenance task 51 no picture and a player's card with its own edge at every width (before: on a phone only)."""
        css = self.outside
        for rule in ('.rz-account-form { display: grid; gap: 18px; max-width: 640px;', '.rz-account-form .rz-field > input { box-sizing: border-box; width: 100%; }',
                     '.rz-content .rz-account .rz-button-big { display: inline-flex; align-items: center; justify-content: center; width: auto;',
                     '.rz-account-said { box-sizing: border-box;', 'border: 1px solid var(--input-border);',
                     '.rz-account-hint { margin: 24px 0 0; color: var(--muted);',
                     '.rz-content:has(> .rz-account) > .rz-scene, .rz-main:has(> .rz-content > .rz-account) > .rz-scene { display: none; }',
                     '.rz-main:has(> .rz-content > .rz-account) > .rz-content { border-top: 1px solid var(--border); border-radius: var(--radius-panel); }'):
            self.assertIn(rule, css, rule)
        self.assertIn('width: 100%;', self.phone_rule('.rz-content .rz-account .rz-button-big'))
        self.assertIn('padding: 14px 0;', self.phone_rule('.rz-account-hint a'))

    def test_the_first_day_and_every_new_day(self):
        """Maintenance task 51 (approved by Jim on 2026-12-22): newday.php's pages. Two race cards a row and three specialty
        cards, one a row on a phone, where the gold button is as wide as the card; each button at its card's foot."""
        for rule in ('.rz-choices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));', '.rz-choices-three { grid-template-columns: repeat(3, minmax(0, 1fr)); }',
                     '.rz-choice > form { margin: auto 0 0; }', '.rz-content .rz-choice .button { width: 100%;', '.rz-content .rz-daybar .rz-button-big { width: auto;'):
            self.assertIn(rule, self.outside, rule)
        self.assertIn('grid-template-columns: minmax(0, 1fr);', self.phone_rule('.rz-choices, .rz-choices-three'))
        self.assertIn('width: 100%;', self.phone_rule('.rz-content .rz-daybar .rz-button-big'))

    def test_a_phones_card_has_12px_at_its_sides_on_a_players_page(self):
        """Maintenance task 51 (approved by Jim on 2026-12-22): --space-card-phone-player, on a signed-in player's page only;
        every other card keeps --space-card-phone, and what reaches the card's edge follows whichever it is in."""
        card = self.phone_rule('.rz-content')
        self.assertIn('--card-side: var(--space-card-phone);', card)
        self.assertIn('padding: var(--space-card-phone) var(--card-side);', card)
        self.assertIn('.rz-main-player > .rz-content { --card-side: var(--space-card-phone-player); }', self.phone)
        fit = self.phone_rule('.rz-content table.rz-fit, .rz-content .rz-fit > table')
        for value in ('width: calc(100% + 2 * (var(--card-side) - 8px));', 'margin-left: calc(8px - var(--card-side));', 'margin-right: calc(8px - var(--card-side));'):
            self.assertIn(value, fit, value)

    def test_player_lists_fit_the_screen(self):
        source = (ROOT / self.GALLERY).read_text()
        self.assertNotIn('<table', source, self.GALLERY)
        for text in ('<ul class="rz-frames">', 'resurrection_shop_rows($rows)'):
            self.assertIn(text, source, self.GALLERY)
        self.assertIn('.rz-frames { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));', self.outside)
        self.assertIn('grid-template-columns: repeat(2, minmax(0, 1fr));', self.phone_rule('.rz-frames'))
        for path in self.ROWS:
            source = (ROOT / path).read_text()
            self.assertIn('resurrection_player_rows($rows', source, path)
            self.assertNotIn('<table', source, path)
        self.assertIn('grid-template-columns: minmax(0, 1fr);', self.phone_rule('.rz-people'))
        self.assertIn('.rz-people { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));', self.outside)
        # The about page's module list and its settings are rows, whose names break anywhere (maintenance task 72; a table until then).
        for path in ('lib/about/about_listmodules.php', 'lib/about/about_setup.php', 'lib/help_view.php'):
            self.assertNotIn('<table', (ROOT / path).read_text(), path)
        for start in ('.rz-mods > li > b {', '.rz-mods > li > small {', '.rz-vals dt {', '.rz-vals dd {'):
            self.assertRegex(self.outside, re.escape(start) + r'[^}]*overflow-wrap: anywhere;')
        rule = self.phone_rule('.rz-content table.rz-fit, .rz-content .rz-fit > table')
        for value in ('display: table;', 'max-width: none;', 'overflow: visible;'):
            self.assertIn(value, rule, value)
        self.assertNotIn('anywhere', self.phone_rule('.rz-fit td, .rz-fit th'))

    def test_settings_checklist_and_locked_help_links_are_tap_targets_on_a_phone(self):
        """Maintenance task 17: the setup checklist's links and the links in a locked setting's help (two) are at least 44px tall on a phone. Since maintenance
        task 78 a line of the checklist is a row of the staff's, its link a button 44px tall at every width, and the help's links have their rule in the staff's stylesheet. The browser's
        checks measure them; at 3ae7b2b they were text links of the line's height."""
        css = (ROOT / 'assets/ui/staff.css').read_text()
        phone = css[css.index('@media (max-width: 600px) {\n  /* Beside a number'):]
        rule = re.search(r'(?m)^  \.rz-ssettings \.rz-form-help a, \.rz-ssettings \.rz-snote > a \{([^}]*)\}', phone)[1]
        for value in ('display: inline-flex;', 'min-height: var(--touch-target);', 'min-width: var(--touch-target);'):
            self.assertIn(value, rule, value)
        self.assertRegex(css, r'(?m)^\.rz-content \.rz-srow-acts \.button, \.rz-content \.rz-srow-acts button \{[^}]*min-height: var\(--touch-target\);')
        source = (ROOT / 'lib' / 'settings_pages.php').read_text()
        self.assertIn("$rows[] = resurrection_staff_row(['name' => $line['title']", source)
        self.assertIn("'class' => 'rz-sset rz-slocked'", source)

    def test_staff_and_translator_links_are_tap_targets_on_a_phone(self):
        """Phase 6 task 18 (N3, N8): the staff tables' sort headers and translator mode's T links are at least 44 x 44 on a phone; so
        are what stands in a row of Accounts, which had a class of its own for it (rz-tap-phone) until maintenance task 75. The browser check measures them at 390 (docs/history/phase-6/PHASE6-TASK18-20261114.md);
        the about pages' own markup stays 1.1.2's (test_license_text)."""
        rule = self.phone_rule('.rz-content tr.trhead a, a.t, a.thot')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, rule, value)
        self.assertNotIn('rz-tap-phone', (ROOT / 'assets/ui/resurrection.css').read_text().replace('took out a.rz-tap-phone', ''))
        staff = (ROOT / 'assets/ui/staff.css').read_text()
        self.assertRegex(staff, r'\.rz-content \.rz-srow-acts \.button, \.rz-content \.rz-srow-acts button \{[^}]*min-height: var\(--touch-target\); min-width: var\(--touch-target\);')
        self.assertRegex(staff, r'\.rz-content a\.rz-srow-text \{[^}]*min-height: 48px;')
        self.assertNotRegex(self.outside, r'(?m)^\s*a\.t\b')
        links = {'lib/account_list.php': ("$edit = \"user.php?op=edit&userid=$id$module\";", "['act' => [translate_inline('Edit'), $edit], 'more' => [",
                                          "resurrection_staff_button(translate_inline('Ban'), \"user.php?op=setupban&userid=$id\", $name)",
                                          "resurrection_staff_button(translate_inline('Debug Log'), \"user.php?op=debuglog&userid=$id\", $name)"),
                 # The creatures are rows since maintenance task 80 and the titles since task 82 (a staff list of lib/admin_table.php's until then), whose
                 # words, "Copy" and "Delete" are targets by staff.css's rules above.
                 'lib/title_pages.php': ("'name' => $name, 'href' => $edit, 'in' => true,", "'act' => [(string)translate_inline('Edit'), $edit],",
                                         "resurrection_staff_press((string)translate_inline('Delete'), 'titleedit.php?op=delete&id=' . $id"),
                 'lib/mount_pages.php': ("'name' => $name, 'href' => $edit, 'in' => true,", "'act' => [(string)translate_inline('Edit'), $edit], 'more' => $more]",
                                         "resurrection_staff_press($label, \"mounts.php?op=$op&id=$id\""),
                 'lib/creature_pages.php': ("'name' => $name, 'href' => $edit, 'in' => true,", "'act' => [(string)translate_inline('Edit'), $edit], 'more' => [",
                                            "resurrection_staff_button((string)translate_inline('Copy'), resurrection_creature_address($list, ['op' => 'add', 'from' => $id]), $name)",
                                            "resurrection_staff_press((string)translate_inline('Delete'), resurrection_creature_address($list, ['op' => 'del', 'creatureid' => $id])")}
        for path, needles in links.items():
            source = (ROOT / path).read_text()
            for needle in needles:
                self.assertIn(needle, source, path)
        actions = self.phone_rule('.rz-admin-table .rz-actions > a, .rz-admin-table .rz-actions > form > button, .rz-admin-table .rz-actions > button,\n  .rz-filter-chip')
        # Maintenance task 81: a mount's owners are links under its "More", 44 x 44 at every width (a list in the table's Owners cell until then).
        self.assertRegex(staff, r'\.rz-sowners [^{]*a \{[^}]*min-height: var\(--touch-target\);')
        for value in ('min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, actions, value)
        table = (ROOT / 'lib' / 'admin_table.php').read_text()
        self.assertIn("return resurrection_admin_cell($label, 'rz-row-actions') . \"<div class='rz-actions'>\";", table)
        # Maintenance task 23 (task 21's "found, not changed" items 5 and 6): the delete form that put the class on the
        # editors' Del buttons, resurrection_content_delete_form() in lib/content_editor.php, had no caller since
        # maintenance task 20 (each Delete asks on a page from the server, beside the staff list's own tap targets
        # above). It is gone, and no PHP file names it.
        self.assertNotIn('resurrection_content_delete_form', (ROOT / 'lib' / 'content_editor.php').read_text())
        tracked = subprocess.run(['git', '-C', str(ROOT), 'ls-files', '-co', '--exclude-standard', '*.php'],
                                 check=True, capture_output=True, text=True).stdout.split()
        self.assertGreater(len(tracked), 300)
        self.assertEqual([], [path for path in tracked if (ROOT / path).is_file() and
                              'content_delete_form' in (ROOT / path).read_text(encoding='utf-8', errors='replace')])
        # Maintenance task 23b (task 23's "found, not changed" item 1): with that form gone no code put the class on a
        # button. Since maintenance task 75 none puts it on a link either: no selector of the stylesheet, outside its
        # comments, names the class, and no PHP file has it on a button.
        css = re.sub(r'/\*.*?\*/', '', (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text(), flags=re.S)
        self.assertNotIn('rz-tap-phone', css)
        self.assertEqual([], [path for path in tracked if (ROOT / path).is_file() and
                              re.search(r'<button[^>]*rz-tap-phone',
                                        (ROOT / path).read_text(encoding='utf-8', errors='replace'))])
        # The T link's class is the translator's (lib/translator.php), the same on every page, the about pages among them.
        self.assertIn('class=\'t".', (ROOT / 'lib' / 'translator.php').read_text())

    def test_every_tap_target_is_44_on_a_phone(self):
        """Phase 6 task 19 (N3, N8 site-wide): every other target the tap-target crawl found under 44 x 44 at 390, by
        selector, under the phone breakpoint only, with running text the one exemption. The crawl itself
        (tests/browser/tap_targets.py) needs a browser, which CI does not have: it is a local check, and its results are
        in docs/history/phase-6/PHASE6-TASK19-20261115.md."""
        rule = self.phone_rule('.rz-content td > a, .rz-content li.rz-comment > a,\n'
                               '  .rz-content a[href^="motd.php"],\n'
                               '  .rz-content a[href^="petition.php?op="]:not(form a), .rz-content a[href^="mail.php?op=write"]:has(> img)')
        for value in ('display: inline-flex;', 'min-width: var(--touch-target);', 'min-height: var(--touch-target);'):
            self.assertIn(value, rule, value)
        for selector in ('td > a', 'li.rz-comment > a', 'petition.php?op=', 'mail.php?op=write'):
            self.assertNotIn(selector, self.outside, selector)
        # A moderator's box has its whole row for a target, the label round it, at every width (maintenance task 76; until then a
        # label that only a phone showed).
        self.assertIn("""rawoutput("<li class='$class rz-mrow'><label for='$box'>");""", (ROOT / 'lib' / 'moderation_list.php').read_text())
        self.assertRegex((ROOT / 'assets' / 'ui' / 'staff.css').read_text(), r'(?m)^\.rz-mrow > label \{ display: block; box-sizing: border-box; min-height: 68px;')
        # The poll's link that added a box is a button since maintenance task 82b, 44px high as every button of the staff's pages.
        self.assertNotIn('data-rz-append', CSS.read_text())
        self.assertRegex((ROOT / 'assets' / 'ui' / 'staff.css').read_text(), r'(?m)^\.rz-content \.rz-sanswers > \.button \{ min-height: var\(--touch-target\);')
        # The exemptions: running text only, each with its reason, the same in the check and in the spec.
        spec = importlib.util.spec_from_file_location('tap_targets', ROOT / 'tests' / 'browser' / 'tap_targets.py')
        check = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(check)
        # The petition's sentence went with maintenance task 71 and About's with task 72, whose links are 44px tall.
        self.assertEqual(['viewpetition.php'], [page for page, _, _, _ in check.EXEMPT])
        self.assertTrue(all(len(reason) > 40 for _, _, _, reason in check.EXEMPT))
        self.assertEqual(44, check.TOUCH)
        design = (ROOT / 'docs' / 'UI-DESIGN-SPEC.md').read_text()
        self.assertIn('**Tap targets (Phase 6 task 19, N3 and N8 site-wide).**', design)
        self.assertIn('`viewpetition.php`: an address', design)
        self.assertIn('`python3 tests/browser/tap_targets.py`', design)

    def test_a_link_in_the_helps_and_abouts_text_is_a_tap_target(self):
        """Maintenance task 72: a link in running text of the help or of About reaches 13px over and under its line on a phone,
        which with the line of 18px or more is 44px, and the line does not move; until then About's were exempt."""
        rule = self.phone_rule('.rz-askstaff > a, .rz-about-section a, .rz-about-authors a, .rz-about-host a, .rz-about-credit a')
        self.assertIn('padding: 13px 3px;', rule)
        self.assertIn('padding: 13px;', self.phone_rule('.rz-mods > li > small a'))

    def test_desktop_is_unchanged(self):
        for name in ('rz-stack', 'rz-fit'):
            self.assertIn('.' + name, self.phone, name)
            self.assertNotRegex(self.outside, r'\.' + name + r'\b', name)
        # Admin tables keep their scroll box on a phone.
        self.assertIn('display: block; max-width: 100%; overflow-x: auto;', self.phone_rule('.rz-content table'))


if __name__ == '__main__':
    unittest.main()
