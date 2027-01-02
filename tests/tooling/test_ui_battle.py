"""The battle screen, commentary and shop lists in the Resurrection UI (Phase 5 task 10,
docs/history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md).

Static: runs wherever the suite runs (Baseline integrity too). It checks that

- the stylesheet draws the fighter cards, the bar, the battle log, the result block, the commentary list, its
  pager and the shops' item links as docs/UI-DESIGN-SPEC.md says;
- every battle form helper puts its button in the battle screen's groups, with Fight the one primary;
- 1.1.2's draft-saving script (the addEvent call) is gone from previewfield() and recorded in CHANGES-FROM-1.1.2.md;
- the spec describes each new component.

Maintenance task 52 (docs/history/maintenance/MAINT52-20261223.md) drew the cards, the bar and the lines anew, and gave a
form's button a key and a form that goes once: this file's rules for them are that task's. Maintenance task 53 gave the
forest its searches as buttons, and a win and a loss their own pages (test_forest_page_http.py): their styles are here.

The rendered pages (cards with their numbers and bar widths, the log as a list, the result block, the commentary list
and pager) are checked in tests/unit/BattleCommentaryRenderTest.php and test_fight_page_http.py, and the shops' links
in tests/unit/FormsRenderTest.php.
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
CSS = ROOT / 'assets' / 'ui' / 'resurrection.css'


class BattleScreenStyleTests(unittest.TestCase):

    @classmethod
    def setUpClass(cls):
        cls.css = CSS.read_text()

    def rule(self, selector):
        found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', self.css)
        self.assertIsNotNone(found, selector)
        return found.group(1)

    def test_fighter_cards(self):
        self.assertIn('display: grid;', self.rule('.rz-fighters'))
        self.assertIn('border: 1px solid var(--border);', self.rule('.rz-fighter'))
        self.assertIn('grid-template-columns: repeat(2, minmax(0, 1fr));', self.rule('.rz-fighters'))
        self.assertIn('border-color: var(--foe);', self.rule('.rz-fighter-foe'))
        # Both names are in the text color (a foe's was --damage until maintenance task 52); the edge says whose card it is.
        self.assertIn('color: var(--text);', self.rule('.rz-content .rz-fighter-name'))
        self.assertNotIn('.rz-fighter-foe .rz-fighter-name', self.css)
        self.assertIn('color: var(--text);', self.rule('.rz-fighter-sub i'))
        self.assertIn('border-color: var(--accent);', self.rule('.rz-fighter-target'))
        self.assertIn('color: var(--accent);', self.rule('.rz-fighter-mark'))
        # What a request changed: a loss --damage on your side and --accent on a foe, a gain --health, the bar's piece alike.
        self.assertIn('color: var(--damage);', self.rule('.rz-fighter-lost'))
        self.assertIn('color: var(--accent);', self.rule('.rz-fighter-foe .rz-fighter-lost'))
        self.assertIn('color: var(--health);', self.rule('.rz-fighter-gained'))
        self.assertIn('background: var(--damage);', self.rule('.rz-fighterbar-was'))
        self.assertIn('background: var(--accent);', self.rule('.rz-fighter-foe .rz-fighterbar-was'))
        phone = self.css[self.css.index('@media (max-width: 600px) {'):]
        self.assertRegex(phone, r'\.rz-fighters \{ grid-template-columns: minmax\(0, 1fr\);')

    def test_foe_portrait(self):
        # Phase 5 task 14: a foe's portrait beside its name and level, 80px wide at every width until maintenance task 52;
        # now both sides' are, 72px wide, and 56px to 720px wide.
        self.assertIn('display: flex;', self.rule('.rz-fighter'))
        portrait = self.rule('.rz-fighter-portrait')
        self.assertIn('width: var(--portrait-width-foe);', portrait)
        self.assertIn('height: auto;', portrait)
        self.assertIn('flex: 0 0 auto;', portrait)
        self.assertRegex(self.css, r'@media \(max-width: 720px\) \{\s*\.rz-fighter-portrait \{ width: var\(--portrait-width-foe-phone\); \}')
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertIn('--portrait-width-foe: 72px;', tokens)
        self.assertIn('--portrait-width-foe-phone: 56px;', tokens)
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!fightcard--><section class="rz-fighter rz-fighter-{kind}{state}">{portrait}<div class="rz-fighter-text"><div class="rz-fighter-top">'
                      '<h2 class="rz-fighter-name">{name}</h2>{mark}</div>{sub}{hp}</div>{pick}</section>\n', template)
        self.assertIn('<!--!fightsub--><p class="rz-fighter-sub">{text}</p>\n', template)
        self.assertIn('<!--!fighterportrait--><img class="rz-fighter-portrait" src="{src}" alt="{alt}" width="{width}" height="{height}">\n', template)
        self.assertNotIn('assets/portraits/', template)

    def test_fight_bars(self):
        track = self.rule('.rz-fighterbar-track')
        self.assertIn('height: var(--bar-height-fight);', track)
        self.assertIn('background: var(--track);', track)
        self.assertIn('background: var(--health);', self.rule('.rz-fighterbar-fill'))
        self.assertIn('background: var(--foe);', self.rule('.rz-fighter-foe .rz-fighterbar-fill'))
        self.assertIn('margin-left: auto;', self.rule('.rz-fighter-change'))
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertIn('--bar-height-fight: 10px;', tokens)

    def test_action_bar(self):
        row = self.rule('.rz-battle-buttons')
        self.assertIn('display: flex;', row)
        self.assertIn('flex-wrap: wrap;', row)
        # Fight twice as wide as Run, 52px; on a phone held upright fixed over the tabs, the page padded (maintenance task 52).
        bar = self.rule('.rz-fightbar')
        for value in ('display: grid;', 'grid-template-columns: minmax(0, 2fr);', 'grid-auto-columns: minmax(0, 1fr);', 'grid-auto-flow: column;'):
            self.assertIn(value, bar, value)
        self.assertIn('min-height: var(--button-height-fight);', self.rule('.rz-content .rz-fightbar .button'))
        self.assertIn('--button-height-fight: 52px;', (ROOT / 'assets' / 'ui' / 'tokens.css').read_text())
        upright = self.css[self.css.index('@media (max-width: 600px) and (min-height: 480px) {'):]
        for value in ('position: fixed;', 'env(safe-area-inset-bottom)', '.rz-page:has(.rz-tabbar) .rz-fightbar { bottom: calc(var(--tab-height) + 1px + env(safe-area-inset-bottom));',
                      '.rz-page:has(.rz-fightbar):has(.rz-tabbar) { padding-bottom: calc(var(--tab-height) + var(--button-height-fight) + 18px + env(safe-area-inset-bottom)); }'):
            self.assertIn(value, upright, value)
        # The heading and the uses left on one line, an ability's button at least 56px.
        self.assertIn('justify-content: space-between;', self.rule('.rz-content .rz-battle-grouphead'))
        self.assertIn('min-height: 56px;', self.rule('.rz-content .rz-battle-group-special .button'))

    def test_the_picture_is_a_strip(self):
        self.assertIn('height: var(--scene-height-fight);', self.rule('.rz-main-fight > .rz-scene'))
        phone = self.css[self.css.index('@media (max-width: 600px) {'):]
        self.assertIn('.rz-main-fight > .rz-scene { height: var(--scene-height-fight-phone); }', phone)
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        self.assertIn('--scene-height-fight: 104px;', tokens)
        self.assertIn('--scene-height-fight-phone: 64px;', tokens)

    def test_a_forms_key_and_a_form_that_goes_once(self):
        # The markup and the page's data are test_fight_page_http.py's; pressed in Chromium by tests/browser/fight_page.py.
        self.assertIn('.rz-battle .rz-key { display: none; }', self.css[self.css.index('@media (max-width: 600px) {'):])
        self.assertIn('color: inherit;', self.rule('.rz-button-primary .rz-key'))
        script = (ROOT / 'assets' / 'ui' / 'behaviors.js').read_text()
        self.assertIn('data-rz-once', script.split('*/', 1)[0])
        self.assertIn("if (form && form.nodeName === 'FORM' && (form.querySelector('[data-rz-once]') || closest(form, '.rz-battle'))) {\n"
                      "      if (sentOnce) { e.preventDefault(); return; }", script)
        back = script[script.index("window.addEventListener('pageshow'"):]
        self.assertLess(back.index('if (!e.persisted) { return; }'), back.index('sentOnce = false;'))

    def test_battle_log_and_result(self):
        self.assertIn('list-style: none;', self.rule('.rz-battle-rounds'))
        self.assertIn('border-top: 1px solid var(--border);', self.rule('.rz-battle-round'))
        # Maintenance task 52: whose damage a number is, bold; the words say who hit whom.
        for side, color in (('you', '--accent'), ('foe', '--damage')):
            self.assertIn(f'color: var({color}); font-weight: var(--weight-ui-bold);', self.rule('.rz-battle-log .rz-hit-' + side))
        # Jim, task 10 fix: no "Round N" label; each round is its own item, a quiet divider between rounds.
        self.assertNotIn('rz-battle-roundlabel', self.css)
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!battleround--><li class="rz-battle-round">{lines}</li>\n', template)
        self.assertNotIn("'Round %s'", (ROOT / 'lib' / 'battle_view.php').read_text())
        self.assertIn('box-shadow: inset 3px 0 0 var(--accent);', self.rule('.rz-battle-result-victory'))
        self.assertIn('box-shadow: inset 3px 0 0 var(--damage);', self.rule('.rz-battle-result-defeat'))
        self.assertIn('color: var(--accent);', self.rule('.rz-battle-result-victory .rz-battle-resulthead'))
        self.assertIn('color: var(--damage);', self.rule('.rz-battle-result-defeat .rz-battle-resulthead'))

    def block(self, query):
        """The rules inside the first @media with this query."""
        start = self.css.index(f'@media {query} {{') + len(f'@media {query} {{')
        depth = 1
        for at in range(start, len(self.css)):
            depth += {'{': 1, '}': -1}.get(self.css[at], 0)
            if depth == 0:
                return self.css[start:at]
        self.fail(query)

    def test_what_to_do_next(self):
        # Maintenance task 53. The gold one across the whole width, the others two a row, each with its key but for a phone.
        self.assertIn('grid-template-columns: repeat(2, minmax(0, 1fr));', self.rule('.rz-next-ways'))
        self.assertIn('grid-column: 1 / -1;', self.rule('.rz-next-ways > .rz-next-main, .rz-next-ways > .rz-next-none, .rz-next-ways > :only-child'))
        self.assertIn('min-height: 56px;', self.rule('.rz-content .rz-next .button'))
        phone = self.block('(max-width: 600px)')
        self.assertIn('\n  .rz-next-ways .rz-key { display: none; }\n', phone)
        # The healer and the way back stand where Fight and Run stood, on a phone alone: the menu has them above.
        self.assertIn('display: none;', self.rule('.rz-placebar'))
        self.assertIn('\n  .rz-placebar { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-flow: row; }\n', phone)
        template = (ROOT / 'templates' / 'resurrection.htm').read_text()
        self.assertIn('<!--!placebar--><div class="rz-fightbar rz-placebar">{links}</div>\n', template)
        self.assertIn('<!--!placelink--><a class="button" href="{link}">{text}</a>\n', template)

    def test_a_win_and_a_loss(self):
        # Maintenance task 53. The round's lines under them are muted; the numbers in them keep their colors.
        self.assertIn('color: var(--muted);', self.rule('.rz-answer ~ .rz-battle-log'))
        phone = self.block('(max-width: 600px)')
        # A win on a phone shows no card of your side, whose hit points are in the header; a loss shows every card, but for your
        # own after a master's fight, which leaves you whole (maintenance task 54).
        self.assertIn('\n  .rz-battle:has(> .rz-answer:not(.rz-answer-lost)) .rz-fighters-side:first-child { display: none; }\n', phone)
        self.assertIn('\n  .rz-fighter-whole, .rz-fighters-side:has(> .rz-fighter-whole:only-child) { display: none; }\n', phone)
        # The menu of a page that opens with a win, or with what the healer did, stands under the story at 900px and below, and
        # the picture and the story are one card (maintenance task 54; at 600px and below, after a win in the forest, from task
        # 53). Above 900px nothing moves.
        narrow = self.block('(max-width: 900px)')
        self.assertIn('\n  .rz-main-answer > .rz-nav { order: 1; margin: 16px 0 0; }\n', narrow)
        self.assertIn('\n  .rz-main-answer > .rz-scene { margin-bottom: 0; border-radius: var(--radius-panel) var(--radius-panel) 0 0; }\n', narrow)
        self.assertIn('\n  .rz-main-answer > .rz-scene ~ .rz-content { border-top: 0; border-radius: 0 0 var(--radius-panel) var(--radius-panel); }\n', narrow)
        self.assertIn('\n  .rz-main-answer > .rz-nav { margin: 12px 0 0; }\n', phone)
        self.assertEqual([], [line for line in self.css.splitlines() if line.startswith('.rz-main-answer')])
        # Where there is little room they stand closer, so that what to do next is on the first screen.
        close = self.block('(max-width: 600px), (max-height: 700px)')
        self.assertIn('.rz-main-fight:has(.rz-answer) > .rz-scene { height: var(--scene-height-fight-phone); }', close)
        self.assertIn('.rz-main-fight > .rz-content:has(.rz-answer) { padding-top: 8px; }', close)
        self.assertIn('.rz-battle:has(> .rz-answer) > .rz-fighters { margin-bottom: 8px; }', close)
        self.assertIn('.rz-battle > .rz-answer { margin-bottom: 8px; padding: 10px 14px; }', close)
        self.assertNotIn('rz-fighter ', close)
        # So do the healer's answer and what comes under it (maintenance task 54), and a level's three gains, one row where they fit.
        self.assertIn('.rz-main-answer > .rz-content:has(> .rz-answer) { padding-top: 8px; }', close)
        self.assertIn('.rz-main-answer > .rz-content > .rz-answer { margin-bottom: 8px; padding: 10px 14px; }', close)
        self.assertIn('.rz-main-answer > .rz-content > .rz-answer + .rz-next-ways { margin-top: 8px; }', close)
        self.assertIn('\n  .rz-fighters:has(.rz-fighter-whole) ~ .rz-answer > .rz-gains, .rz-fighters:has(.rz-fighter-whole) ~ .rz-answer > .rz-gains li { gap: 8px; }\n', phone)
        self.assertIn('\n  .rz-fighters:has(.rz-fighter-whole) ~ .rz-answer .rz-gain-words { max-width: 5em; }\n', phone)

    def test_the_healers_potions_and_the_yard(self):
        # Maintenance task 54. The potions stand three a row under Complete Healing, at every width.
        self.assertIn('grid-template-columns: repeat(3, minmax(0, 1fr));', self.rule('.rz-next-three'))
        phone = self.block('(max-width: 600px)')
        self.assertNotIn('rz-next-three', phone)
        # The yard: the master beside how far off the challenge is, whose bar has the words over it, then the button with its
        # rule beside it; on a phone the button is as wide as the page and has no key.
        self.assertIn('display: flex;', self.rule('.rz-master'))
        self.assertIn('width: 132px; height: auto;', self.rule('.rz-master-portrait'))
        self.assertIn('width: 56px;', self.rule('.rz-newmaster > .rz-master-portrait'))
        self.assertIn('background: var(--track);', self.rule('.rz-need'))
        self.assertIn('background: var(--accent);', self.rule('.rz-need-fill'))
        for rule in ('.rz-daybar > form { flex: 1 1 100%; }', '.rz-daybar .rz-key { display: none; }', '.rz-master-portrait { width: 100px; }', '.rz-content .rz-daybar .rz-button-big { width: 100%; }'):
            self.assertIn(f'\n  {rule}\n', phone)
        for source in (ROOT / 'templates' / 'resurrection.htm', ROOT / 'src' / 'Ui' / 'SafeFrame.php'):
            text = source.read_text()
            self.assertIn('<!--!nextthree--><div class="rz-next rz-next-ways rz-next-three">{ways}</div>\n', text)
            self.assertIn('<!--!nexthead--><h2 class="rz-next-head">{text}</h2>\n', text)
            # The bar says nothing the words beside it do not; the portrait has the name beside it.
            self.assertIn('<p class="rz-master-need">{need}</p><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-{percent}"></div></div>', text)
            self.assertIn('<!--!masterportrait--><img class="rz-master-portrait" src="{src}" alt="" width="{width}" height="{height}">\n', text)
            self.assertIn('<!--!newmaster--><div class="rz-newmaster">{portrait}<p><b>{name}</b> {text}</p></div>\n', text)

    def test_commentary_and_pager(self):
        self.assertIn('list-style: none;', self.rule('.rz-comments'))
        # Maintenance task 36 (Jim, 2026-12-19): each comment a row, the portrait 12px from the body, the line between
        # rows kept; a game master's line --muted italics; the verb and the time --muted and small; the emote's action in
        # italics. Maintenance task 55 (Jim, 2026-12-22): the row's words and names have the text color of their own, so
        # that a page with colored words round the talk does not color them; the player's own name is --accent, found by its
        # place, since a notice of theirs on the Crier's Board holds other players' replies; the 3px bar at the left and the
        # "New" tag are gone; the clan tag's letters are --health and its border has the color of the rank's class.
        row = self.rule('.rz-comment')
        for value in ('display: flex;', 'gap: var(--space-unit) calc(var(--space-unit) * 3);', 'padding: 10px 0;', 'border-bottom: 1px solid var(--border);', 'color: var(--text);'):
            self.assertIn(value, row, value)
        name = self.rule('.rz-comment-name')
        for value in ('color: var(--text);', 'font-family: var(--font-display);', 'font-size: var(--size-ui);', 'font-weight: var(--weight-display-bold);'):
            self.assertIn(value, name, value)
        self.assertEqual('color: var(--accent);', self.rule('.rz-comment-own > .rz-comment-body > .rz-comment-head > .rz-comment-name').strip())
        self.assertNotIn('border-left', self.css[self.css.index('.rz-comments {'):self.css.index('.rz-pager {')])
        self.assertNotIn('rz-comment-new', self.css)
        self.assertNotRegex(self.css, r'(?m)^\.rz-comment-own\s*\{')
        self.assertIn('border: 1px solid currentColor;', self.rule('.rz-comment-clan'))
        self.assertNotRegex(self.rule('.rz-comment-clan'), r'(?<!-)color:')
        self.assertEqual('color: var(--health);', self.rule('.rz-comment-tag').strip())
        self.assertIn('border-radius: var(--radius-bar);', self.rule('.rz-comment-portrait-none'))
        game = self.rule('.rz-comment-game .rz-comment-text')
        self.assertIn('color: var(--muted);', game)
        self.assertIn('font-style: italic;', game)
        small = self.rule('.rz-comment-verb, .rz-comment-time, .rz-comment-section')
        self.assertIn('color: var(--muted);', small)
        self.assertIn('font-size: var(--size-small);', small)
        self.assertIn('font-style: italic;', self.rule('.rz-comment-action'))
        words = self.rule('.rz-comment-text')
        for value in ('font-family: var(--font-story);', 'font-size: var(--size-ui);', 'line-height: 1.45;'):
            self.assertIn(value, words, value)
        self.assertIn('line-height: 1.35;', self.rule('.rz-comment-head'))
        # "New since you were here" is one item of the list, a line at each side of it.
        since = self.rule('.rz-comment-since')
        for value in ('display: flex;', 'color: var(--accent);', 'font-size: var(--size-small);', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, since, value)
        self.assertIn('background: var(--accent);', self.rule('.rz-comment-since::before, .rz-comment-since::after'))
        # The composer: the characters left under the input and Send, --muted and small.
        count = self.rule('.rz-talkform [id^="charsleft"]')
        self.assertIn('order: 1;', count)
        self.assertIn('color: var(--muted);', count)
        self.assertIn('display: none;', self.rule('.rz-talkform [id^="charsleft"] br'))
        # The preview's words are the text color's too, as the row's will be; mail's preview is not in a talk form.
        self.assertIn('color: var(--text);', self.rule('.rz-talkform [id^="previewtext"]'))
        self.assertIn('color: var(--text);', self.rule('.rz-preview-words'))
        # On a phone the speaker, in the head line, is a tap target, which since maintenance task 55 reaches from the top of
        # its row (the row's 10px, no further, so that it covers nothing over the list) to 13px under its line, on top of the
        # words: what it is taller by, its margins take back, so the row is as tall as on a desktop.
        phone = self.css[self.css.index('@media (max-width: 600px)'):]
        target = re.search(r'\.rz-content \.rz-comment-head > a\.rz-comment-name \{([^}]*)\}', phone).group(1)
        for value in ('display: inline-block;', 'position: relative;', 'min-width: var(--touch-target);', 'padding: 10px 0 13px;', 'margin-top: -10px;', 'margin-bottom: -13px;'):
            self.assertIn(value, target, value)
        self.assertNotIn('min-height', target)
        # The moderator's rows and their controls are the staff's own stylesheet's since maintenance task 76, which no player's page
        # loads: Ban stays clear of the name's target, at the end of the row, and is a full target itself; the bar's two buttons
        # share a phone's width, each as wide as its words need since maintenance task 99 ("Take Down and Ban" is the longer).
        self.assertNotRegex(self.css, r'rz-comment-(?:mod|ban)|rz-mrow|delnban')
        staff = (ROOT / 'assets' / 'ui' / 'staff.css').read_text()
        self.assertIn('.rz-mrow:has(.rz-comment-ban) .rz-comment-head { min-height: 32px; padding-right: 60px; }', staff)
        small = staff[staff.index('@media (max-width: 600px)'):]
        self.assertIn('.rz-content .rz-mrow .rz-comment-ban { top: 4px; right: 0; min-height: var(--touch-target); }', small)
        self.assertIn('.rz-content .rz-ssave-two .button { flex: 1 1 auto; min-width: 0; padding: 0 12px; }', small)
        pager = self.rule('.rz-pager')
        self.assertIn('display: flex;', pager)
        self.assertIn('flex-wrap: wrap;', pager)
        label = self.rule('.rz-content label[for="inputinsertcommentary"], .rz-talk-label')
        self.assertIn('display: block;', label)
        self.assertIn('color: var(--muted);', label)
        self.assertIn('display: flex;', self.rule('.rz-talkform'))
        # A place to talk (maintenance task 55): the empty line its story ends with does not show.
        self.assertIn('margin: 0 0 24px;', self.rule('.rz-talkplace'))
        self.assertIn('display: none;', self.rule('.rz-talkplace ~ .rz-daystory > br:last-child'))
        # Task 8's phone rule for the old paging links is replaced by the pager's buttons (44px at every width).
        self.assertNotIn('a[href*="refresh=1"]', self.css)

    def test_the_shops_card_and_rows(self):
        # Maintenance task 58: the shops' items are rows with a button (lib/shop_view.php). The link that was drawn as a
        # button's text, and its rules, are gone.
        row = self.rule('.rz-ware')
        for value in ('display: flex;', 'justify-content: space-between;', 'border-bottom: 1px solid var(--border);'):
            self.assertIn(value, row, value)
        button = self.rule('.rz-content .rz-ware .button, .rz-content .rz-yours-does .button')
        for value in ('display: grid;', 'min-width: 116px;', 'min-height: 48px;', 'margin: 0;', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, button, value)
        short = self.rule('.rz-short')
        for value in ('min-height: 48px;', 'color: var(--muted);'):
            self.assertIn(value, short, value)
        self.assertIn('text-decoration: underline;', self.rule('.rz-content a.rz-short-link, .rz-content a.rz-short-link:hover'))
        self.assertIn('min-height: var(--touch-target);', self.rule('.rz-weaker > summary'))
        self.assertIn('background: var(--raised);', self.rule('.rz-yours'))
        for gone in ('rz-shop-link', 'shop-button'):
            self.assertNotIn(gone, self.css + (ROOT / 'lib' / 'output.php').read_text(), gone)


class BattleActionTests(unittest.TestCase):

    def test_fight_is_the_one_primary_in_each_route(self):
        # Each is made last, bound to the player as the page saves them (maintenance task 89).
        routes = {
            'lib/forest_combat.php': "resurrection_forest_form('fight','Fight',$bound,'','main',true);",
            # "Torment" to the dead, as 1.1.2 said it; its context is made when the page is (maintenance task 62).
            'lib/graveyard_combat.php': "resurrection_graveyard_form('fight','Torment','','main',true);",
            'lib/training_combat.php': "resurrection_training_form('fight','Fight',$bound,'','main',true);",
        }
        for name, call in routes.items():
            text = (ROOT / name).read_text()
            self.assertIn(call, text, name)
            self.assertEqual(1, text.count("'main',true"), name)
        self.assertIn("resurrection_forest_form('run','Run',$bound,'','main');", (ROOT / 'lib/forest_combat.php').read_text())
        dragon = (ROOT / 'lib/dragon_combat.php').read_text()
        self.assertIn("'main',true", dragon)
        pvp = (ROOT / 'pvp.php').read_text()
        self.assertIn("'main',true", pvp)
        self.assertIn("resurrection_battle_action('special'", (ROOT / 'lib/specialty_combat.php').read_text())

    def test_battle_php_drops_the_divider(self):
        # The battle screen has no "~ ~ ~ Fight ~ ~ ~" divider, nor 1.1.2's "Next round:" and "End of Round:" lines; until
        # Phase 5 task 15 the 1.1.2 skins kept them (the $rzbattle switch), and the skins are gone.
        battle = (ROOT / 'battle.php').read_text()
        code = '\n'.join(line for line in battle.splitlines() if not line.lstrip().startswith('//'))
        for gone in ('~ ~ ~ Fight ~ ~ ~', '$rzbattle', 'resurrection_battle_ui', 'Next round:', 'End of Round:'):
            self.assertNotIn(gone, code, gone)


class DraftScriptTests(unittest.TestCase):

    def test_the_draft_script_is_removed_and_recorded(self):
        forms = (ROOT / 'lib' / 'forms.php').read_text()
        self.assertNotIn("addEvent('keyup'", forms)
        self.assertNotIn('localStorage', forms)
        changes = (ROOT / 'docs' / 'CHANGES-FROM-1.1.2.md').read_text()
        self.assertIn('addEvent', changes)


class SpecTests(unittest.TestCase):

    def test_the_spec_describes_each_component(self):
        spec = (ROOT / 'docs' / 'UI-DESIGN-SPEC.md').read_text()
        for name in ('**Fighter cards** (Phase 5 task 10', '**Battle action bar** (task 10)', '**Battle log** (task 10)',
                     '**Battle result** (task 10)', '**Commentary** (task 10', '**Commentary pager** (task 10)',
                     '**Buy lists** (task 10', '**Foe portraits** (Phase 5 task 14'):
            self.assertIn(name, spec, name)
        # Maintenance task 58: the shops, approved, with the old value beside each rule that changed.
        for name in ("**Buy lists** (task 10, Jim's review of task 9; changed by maintenance task 58", "**The shops' card and row** (approved by Jim on 2026-12-22, maintenance task 58",
                     '**The page after a purchase** (approved by Jim on 2026-12-22, maintenance task 58', '**The question before a sale or a trade** (approved by Jim on 2026-12-22, maintenance task 58',
                     '**The weapon shop and Pegasus Armor** (approved', '**The stables** (approved', '**The Mercenary Camp** (approved'):
            self.assertIn(name, spec, name)
        # Maintenance task 52: approved, with the old value beside each rule that changed.
        for name in ('**The fight page** (approved by Jim on 2026-12-22, maintenance task 52)', "**A form's button and its key** (approved by Jim on 2026-12-22, maintenance task 52;",
                     '**A form that goes once** (maintenance task 52;'):
            self.assertIn(name, spec, name)
        # Maintenance task 53: the same, and what it changes of an older rule stands beside that rule.
        for name in ("**The forest's page** (approved by Jim on 2026-12-22, maintenance task 53)", '**A win, a loss and a flight** (approved by Jim on 2026-12-22, maintenance task 53)',
                     "Since maintenance task 53 a button's key may also be *"):
            self.assertIn(name, spec, name)
        # Maintenance task 54: the same.
        for name in ("**The healer's page** (approved by Jim on 2026-12-22, maintenance task 54)", '**Healed** (approved by Jim on 2026-12-23, maintenance task 54)',
                     '**The training yard** (approved by Jim on 2026-12-22, maintenance task 54)', '**A master beaten and a loss to one** (approved by Jim on 2026-12-22, maintenance task 54)',
                     # Maintenance task 62: a torment's win and loss are the answer now. Maintenance task 63: the Green Dragon's too.
                     "Since maintenance task 63 it is a player's fight's alone (from maintenance task 62 the Green\n  Dragon's too; from task 54 a torment's; since task 53 a master's too;",
                     '- **The pages of the Green Dragon** (approved by Jim on 2026-12-22, maintenance task 63;',
                     '- **The pages of the dead** (approved by Jim on 2026-12-22, maintenance task 62;',
                     '**At 900px and below, a page that opens with an answer the player goes on from** shows its menu under the story'):
            self.assertIn(name, spec, name)
        self.assertNotIn('No page uses it yet', spec)
        self.assertNotIn('one entry per combat line', spec)
        self.assertNotIn('"Round %s"', spec)
        self.assertIn('with no label (Jim, task 10\n  fix: no "Round N")', spec)


if __name__ == '__main__':
    unittest.main()
