"""The Resurrection UI's template, templates/resurrection.htm (Phase 5 task 3), and from Phase 5 task 15 the one template:
the 1.1.2 skins and skin selection are gone (docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md).

loadtemplate() (lib/pageparts.php) splits a template into parts at each "<!--!name-->" marker, and templatereplace()
(lib/template.php) prints a warning into the page when the code asks for a part, or fills a key, that the template
lacks. prepare_template() rejects a template without its required tags, and the copyright line rides on the
{copyright} tag. So this test reads, from the code itself, every part the game asks for and every required tag, and
checks the new template has them, with {copyright} exactly once in the page footer and once in the popup footer.

Static: runs wherever the suite runs, with or without a supported PHP (Baseline integrity too). The PHP-CLI renders
of real pages are in tests/unit/TemplateRenderTest.php.
"""
from pathlib import Path
import re
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[2]
TEMPLATE = ROOT / 'templates' / 'resurrection.htm'

# The keys each part is filled with, as the code passes them (templatereplace() calls in lib/output.php,
# lib/pageparts.php, home.php and referral.php). A key missing from its part prints a warning into the page.
PART_KEYS = {
    'statstart': set(), 'statend': set(),
    'stathead': {'title'}, 'statrow': {'title', 'value'}, 'statbuff': {'title', 'value'},
    'navhead': {'title'}, 'navhelp': {'text'},
    # The nav (Phase 5 task 6): private_addnav() passes {key} only to a navitem part that has it (the key badge); the
    # nav column's wrapping parts, resurrection_nav_column() in lib/pageparts.php, take no keys.
    'navitem': {'text', 'link', 'accesskey', 'popup', 'key'}, 'navstart': set(), 'navend': set(),
    'petitioncount': {'petitioncount'}, 'login': {'username', 'password', 'button'}, 'loginfull': set(),
    'adwrapper': {'content'},
    # The art (Phase 5 task 5): resurrection_scene_html() and resurrection_portrait_html() in lib/pageparts.php.
    'scene': {'src', 'alt', 'width', 'height'}, 'portrait': {'src', 'alt', 'width', 'height', 'name', 'race'},
    # The phone (Phase 5 task 8): resurrection_phonehead_html() and resurrection_tabbar_html() in lib/pageparts.php.
    'phonehead': {'portrait', 'name', 'subtitle', 'mail', 'bars'}, 'phoneportrait': {'src', 'alt', 'width', 'height'},
    'phonebar': {'kind', 'icon', 'label', 'value', 'percent'}, 'tabbar': {'tabs'}, 'tab': {'link', 'current', 'icon', 'label'},
    # The way out beside the title, and the strip under the header (Maintenance task 47): resurrection_wayout_menu() and
    # resurrection_strip_html() in lib/pageparts.php.
    'wayout': {'link', 'accesskey', 'name', 'label'}, 'strip': {'menu', 'portrait', 'name', 'level', 'bars', 'counts'},
    'stripportrait': {'src', 'alt', 'width', 'height'}, 'stripcount': {'icon', 'text'},
    # The character panel's components (Phase 5 task 7) and their icons (Phase 5 task 13): resurrection_charpanel() and
    # resurrection_icon_html() in lib/pageparts.php.
    'statbar': {'kind', 'icon', 'label', 'current', 'max', 'note', 'percent'},
    'statbarcap': {'kind', 'icon', 'label', 'current', 'note', 'percent', 'caption'},
    'stattile': {'icon', 'label', 'value', 'note'}, 'equiprow': {'icon', 'label', 'value'},
    'labelicon': {'src', 'width', 'height'},
    # The ready-to-challenge line (Phase 6 task 20, R8): resurrection_levelready_html() in lib/pageparts.php.
    'levelready': {'text'},
    # The battle screen (Phase 5 task 10): lib/battle_view.php; a foe's portrait on its card (Phase 5 task 14); the cards,
    # the bar and the groups as maintenance task 52 drew them, through resurrection_template_part() in lib/pageparts.php.
    'battle': {'screen'}, 'fightsides': {'yours', 'theirs'}, 'fightcard': {'kind', 'state', 'portrait', 'name', 'mark', 'sub', 'hp', 'pick'},
    'fighterportrait': {'src', 'alt', 'width', 'height'}, 'fightsub': {'text'}, 'fighthp': {'label', 'value', 'change', 'bar'},
    'fightchange': {'kind', 'text'}, 'fightbar': {'was', 'percent'}, 'fightbarwas': {'percent'}, 'fightmark': {'text'},
    'fightmain': {'buttons'}, 'fightgroup': {'id', 'title', 'note', 'buttons'}, 'fightnote': {'text'},
    'battlelog': {'label', 'intro', 'rounds'}, 'battleintro': {'lines'}, 'battlerounds': {'rounds'},
    'battleround': {'lines'}, 'battleline': {'text'}, 'battleresult': {'kind', 'title', 'lines'},
    'battleafter': {'lines'},
    # What to do next (Maintenance task 53): the forest's searches (lib/forest_combat.php), where a loss leads
    # (resurrection_next_links(), lib/pageparts.php), and the two links over a phone's tabs (lib/battle_view.php).
    'next': {'ways'}, 'nextform': {'action', 'main', 'fields', 'class', 'attributes', 'words'},
    'nextlink': {'class', 'main', 'link', 'attributes', 'key', 'words'}, 'nextkey': {'key'}, 'nextword': {'text'}, 'nextnone': {'text'},
    'placebar': {'links'}, 'placelink': {'link', 'text'},
    # The healer's potions and companions (Maintenance task 54): resurrection_healer_forms() in lib/service_authority.php; the
    # yard, its challenge and the new master: lib/training_combat.php.
    'nextthree': {'ways'}, 'nexthead': {'text'}, 'master': {'portrait', 'name', 'line', 'need', 'percent'},
    'masterportrait': {'src', 'width', 'height'}, 'challenge': {'action', 'fields', 'class', 'attributes', 'text', 'note'},
    'newmaster': {'portrait', 'name', 'text'},
    # The staff shell (Maintenance task 13): resurrection_staff_shell_part() in lib/staff_shell.php.
    'staffmark': {'text'}, 'staffnavstart': {'menu', 'label'}, 'staffnavend': set(), 'staffnavhead': {'title'},
    'staffnavsub': {'title'}, 'staffback': {'item'}, 'pagenav': {'title', 'navs'},
    # Home and the invitation (Maintenance task 49): home.php and referral.php, through resurrection_getting_in_part()
    # in lib/getting_in.php.
    'lead': {'text'}, 'bigbutton': {'link', 'text'}, 'waynew': {'title', 'text', 'button'}, 'waynewclosed': {'title', 'text'},
    'forest': {'title', 'count', 'foes'}, 'foe': {'src', 'width', 'height', 'level', 'name'}, 'rightnow': {'title', 'items'},
    'rightnowitem': {'icon', 'label', 'value'}, 'invitefrom': {'portrait', 'line', 'name'},
    'invitefromportrait': {'src', 'alt', 'width', 'height'}, 'invitegoon': {'button', 'link', 'text'},
    # Signing up (Maintenance task 50): resurrection_signup_form() in lib/getting_in.php, and the invitation with sign-up off.
    'invitegoonclosed': {'text'}, 'formalert': {'text'}, 'signupstart': {'action', 'token'},
    'signupfield': {'bad', 'label', 'type', 'name', 'attributes', 'note', 'id'}, 'fieldhelp': {'id', 'text'}, 'fieldwhy': {'id', 'text'},
    'signuppick': {'bad', 'attributes', 'label', 'female', 'femalechecked', 'male', 'malechecked', 'note'},
    'signupend': {'button', 'link', 'text'},
    # The first day and every new day (Maintenance task 51): resurrection_day_part() in lib/newday_page.php.
    'choicewords': {'art', 'words'}, 'choices': {'three', 'cards'}, 'choice': {'art', 'name', 'gives', 'story', 'skills', 'action', 'fields', 'button'},
    'choiceart': {'src', 'width', 'height'}, 'choicegives': {'icon', 'text'}, 'choiceskills': {'skills'}, 'choiceskill': {'name', 'text'},
    'dayicon': {'src', 'size'}, 'dayform': {'action', 'fields', 'button'}, 'daytwo': {'text', 'note'}, 'dayslept': {'title', 'items', 'where'},
    'daysleptitem': {'icon', 'subject'}, 'dayfirst': {'title', 'items'}, 'dayfirstitem': {'what', 'why'}, 'daylist': {'rows'},
    'dayrow': {'icon', 'number', 'words', 'note'}, 'daybar': {'button', 'more'}, 'dayway': {'link', 'accesskey', 'text'},
    'daymore': {'link', 'attributes', 'text'}, 'daystory': {'words'},
}
# The tags page_header(), page_footer(), popup_header() and popup_footer() fill in the frame parts, and the four ad
# slots modules fill through the footer hooks (1.1.2's {headerad}, {navad}, {verticalad}, {bodyad}).
FRAME_TAGS = {'title', 'headscript', 'script', 'nav', 'stats', 'petition', 'petitiondisplay', 'motd', 'feed', 'mail', 'paypal',
              'source', 'version', 'pagegen', 'copyright', 'credits', 'newday', 'scene', 'portrait', 'navstart', 'navend',
              'phonehead', 'tabbar', 'bodyclass', 'staffmark', 'pagenav',
              # A signed-in player's page (Maintenance task 47).
              'strip', 'mainclass', 'mainid', 'wayout', 'pagescene', 'pagemenu', 'storyid'}
AD_SLOTS = {'headerad', 'navad', 'verticalad', 'bodyad'}
# page_footer() fills these in the footer part only; popup_footer() fills only {copyright}, in popupfoot.
FOOTER_ONLY = {'copyright', 'version', 'pagegen', 'credits', 'newday'}
# The Resurrection attribution (Phase 5 task 4): its own line, with both links, in the page footer and the popup footer.
ATTRIBUTION = ('<p class="rz-attribution">Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>.'
               ' A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.</p>')


def parts(text):
    """The template's parts, split as loadtemplate() splits them: {name: content}."""
    found = {}
    for piece in text.split('<!--!'):
        end = piece.find('-->')
        name = piece[:end] if end >= 0 else ''
        if name != '':
            if name in found:
                raise AssertionError(f'Part {name} is defined twice')
            found[name] = piece[end + 3:]
    return found


def tracked_php():
    listed = subprocess.run(['git', 'ls-files', '-z', '--', '*.php'], cwd=ROOT, capture_output=True, check=True).stdout
    names = [name for name in listed.decode().split('\0') if name and not name.startswith(('tests/', 'vendor/'))]
    return {name: (ROOT / name).read_text(errors='replace') for name in names if (ROOT / name).is_file()}


def parts_the_code_uses(sources):
    """Every part named by a templatereplace() call or a $template[...] read, and the template-<part> hooks common.php
    loads: {part: [files]}."""
    used = {}
    for name, text in sources.items():
        for part in re.findall(r'''templatereplace\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
        for part in re.findall(r'''\$template\[\s*["']([A-Za-z0-9_]+)["']\s*\]''', text):
            used.setdefault(part, set()).add(name)
        for part in re.findall(r'''['"]template-([A-Za-z0-9_]+)['"]''', text):
            used.setdefault(part, set()).add(name)
        # The staff shell's parts, through its helper (Maintenance task 13), which falls back to the safe frame's.
        for part in re.findall(r'''resurrection_staff_shell_part\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
        # Home's and the invitation's, through theirs (Maintenance task 49), which falls back the same way.
        for part in re.findall(r'''resurrection_getting_in_part\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
        # The first day's and every new day's, through theirs (Maintenance task 51), which falls back the same way.
        for part in re.findall(r'''resurrection_day_part\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
        # The battle screen's, through the one every page may use (Maintenance task 52), which falls back the same way.
        for part in re.findall(r'''resurrection_template_part\(\s*["']([A-Za-z0-9_]+)["']''', text):
            used.setdefault(part, set()).add(name)
    return {part: sorted(files) for part, files in used.items()}


def required_tags(source):
    """prepare_template()'s required tags (lib/template.php): (header tags, header-or-footer tags)."""
    lists = re.findall(r'\$templatetags\s*=\s*array\(([^)]*)\)', source)
    if len(lists) != 3:
        raise AssertionError('prepare_template() tag lists not found')
    header, footer, anywhere = ([tag for tag in re.findall(r'"([a-z]+)"', block)] for block in lists)
    if footer:
        raise AssertionError('prepare_template() now requires footer tags; read them here too')
    return header, anywhere


def xor_tag(common):
    """The extra required tag prepare_template() pushes at run time, $y2 ^ $z2 (common.php)."""
    def bytes_of(name):
        literal = re.search(r'\$' + name + r'\s*=\s*"([^"]*)";', common).group(1)
        return bytes(int(h, 16) for h in re.findall(r'\\x([0-9a-fA-F]{1,2})', literal))
    return bytes(a ^ b for a, b in zip(bytes_of('y2'), bytes_of('z2'))).decode()


def contrast(a, b):
    """The WCAG 2.x contrast ratio of two #RRGGBB colors."""
    def luminance(color):
        channels = [int(color[i:i + 2], 16) / 255 for i in (1, 3, 5)]
        r, g, b = (c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4 for c in channels)
        return 0.2126 * r + 0.7152 * g + 0.0722 * b
    high, low = sorted((luminance(a), luminance(b)), reverse=True)
    return (high + 0.05) / (low + 0.05)


def media_block(css, width):
    """The rules inside the stylesheet's one @media (max-width: <width>) block."""
    marker = f'@media (max-width: {width}) {{'
    if css.count(marker) != 1:
        raise AssertionError(f'{marker} found {css.count(marker)} times')
    start = css.index(marker) + len(marker)
    depth = 1
    for at in range(start, len(css)):
        depth += {'{': 1, '}': -1}.get(css[at], 0)
        if depth == 0:
            return css[start:at]
    raise AssertionError(f'{marker} is not closed')


def tags(text):
    """The {tags} the clean-up in page_footer() and popup_footer() would remove: {[^} \\t\\n\\r]*}."""
    return re.findall(r'\{([^} \t\n\r]*)\}', text)


class TemplateTests(unittest.TestCase):

    def setUp(self):
        self.text = TEMPLATE.read_text()
        self.parts = parts(self.text)

    def test_every_part_the_code_uses_exists(self):
        used = parts_the_code_uses(tracked_php())
        self.assertGreaterEqual(len(used), 16, used)
        for part, files in sorted(used.items()):
            self.assertIn(part, self.parts, f'{part} is used by {", ".join(files)}')
        # The keys the code fills each part with.
        self.assertTrue(set(PART_KEYS) <= set(used), set(PART_KEYS) - set(used))
        for part, keys in PART_KEYS.items():
            self.assertEqual(keys, set(tags(self.parts[part])), part)

    def test_required_tags_and_the_copyright_line(self):
        header, anywhere = required_tags((ROOT / 'lib' / 'template.php').read_text())
        extra = xor_tag((ROOT / 'common.php').read_text())
        self.assertEqual(['title', 'headscript', 'script'], header)
        for tag in header:
            self.assertIn('{' + tag + '}', self.parts['header'], tag)
        for tag in anywhere + [extra]:
            self.assertTrue('{' + tag + '}' in self.parts['header'] or '{' + tag + '}' in self.parts['footer'], tag)
        # The copyright line: once in the page footer and once in the popup footer, nowhere else.
        self.assertEqual('copyright', extra)
        for part in self.parts:
            expected = 1 if part in ('footer', 'popupfoot') else 0
            self.assertEqual(expected, self.parts[part].count('{copyright}'), part)
        for tag in FOOTER_ONLY:
            # {credits} twice since Phase 5 task 8: the footer's line and the phone's More section.
            self.assertEqual(2 if tag == 'credits' else 1, self.parts['footer'].count('{' + tag + '}'), tag)
            self.assertNotIn('{' + tag + '}', self.parts['header'], tag)
        # The footer's Credits and Source links. Credits is {credits}: page_footer() writes the link only where about.php
        # is a nav the page allows (Phase 5 task 4), so the template has no fixed about.php link that could cause a bad nav.
        self.assertIn('{copyright}{credits}{source}', self.parts['footer'])
        self.assertNotIn('about.php', self.text)

    def test_frame_tags_are_ones_the_code_fills(self):
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text()
        for tag in FRAME_TAGS - {'copyright'}:
            self.assertIn('{' + tag + '}', pageparts, tag)
        for part in ('header', 'footer', 'popuphead', 'popupfoot'):
            for tag in tags(self.parts[part]):
                self.assertIn(tag, FRAME_TAGS | AD_SLOTS, f'{{{tag}}} in {part} is filled by nothing, and removed')
        for tag in AD_SLOTS:
            self.assertEqual(1, self.text.count('{' + tag + '}'), tag)

    def test_the_attribution_line(self):
        # On every page and popup, its own line after the 1.1.2 credit line, never inside it; exactly once per part.
        for part in self.parts:
            expected = 1 if part in ('footer', 'popupfoot') else 0
            self.assertEqual(expected, self.parts[part].count(ATTRIBUTION), part)
            self.assertEqual(expected, self.parts[part].count('Phoenix 2:33 LLC'), part)
        for part in ('footer', 'popupfoot'):
            text = self.parts[part]
            credit = text.index('<div class="rz-footer-credits">{copyright}')
            line = text.index(ATTRIBUTION)
            self.assertLess(credit, line, part)
            # The credit line's own element closes before the attribution starts.
            self.assertLess(text.index('</div>', credit), line, part)
            self.assertLess(line, text.index('</footer>'), part)
        # Plain links: nothing is requested until a link is clicked.
        for url in ('https://phoenix233.com', 'https://jimlunsford.com'):
            self.assertEqual(2, self.text.count(f'href="{url}"'), url)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        rule = re.search(r'\.rz-attribution\s*\{([^}]*)\}', css)
        self.assertIsNotNone(rule)
        for hidden in ('display: none', 'visibility', 'opacity', 'font-size: 0', 'clip', 'position: absolute', 'height: 0'):
            self.assertNotIn(hidden, rule.group(1))
        self.assertIn('font-size: var(--size-small)', rule.group(1))

    def test_the_scene_and_portrait_slots(self):
        # Phase 5 task 5: the scene banner first in the content card (on a signed-in player's page before the menu and that
        # card, {pagescene}, since Maintenance task 47); the portrait at the top of the character panel and in the header
        # (shown there on a phone); neither in a popup. Both are <img> with alt text and their size.
        header, footer = self.parts['header'], self.parts['footer']
        self.assertIn('{pagescene}{pagemenu}<div class="rz-card rz-content"{storyid}>{scene}', header)
        self.assertIn('<div class="rz-header-portrait">{portrait}</div>', header)
        # Phase 5 task 7: the character panel's portrait is in its header card (the statheader part, through the
        # statportrait part), so the panel's column holds {stats} alone.
        self.assertIn('<div class="rz-character-inner">{stats}</div>', footer)
        self.assertIn('{portrait}', self.parts['statheader'])
        self.assertEqual((1, 0), (header.count('{scene}'), footer.count('{scene}')))
        self.assertEqual((1, 0), (header.count('{portrait}'), footer.count('{portrait}')))
        for part in ('popuphead', 'popupfoot'):
            self.assertNotIn('{scene}', self.parts[part], part)
            self.assertNotIn('{portrait}', self.parts[part], part)
        for part in ('scene', 'portrait', 'statportrait'):
            image = re.findall(r'<img\b[^>]*>', self.parts[part])
            self.assertEqual(1, len(image), part)
            for attribute in ('src="{src}"', 'alt="{alt}"', 'width="{width}"', 'height="{height}"'):
                self.assertIn(attribute, image[0], part)
        self.assertIn('<div class="rz-scene">', self.parts['scene'])
        self.assertIn('<span class="rz-portrait-name">{name}</span><span class="rz-portrait-race">{race}</span>', self.parts['portrait'])

    def test_the_nav_and_its_key_script(self):
        # Phase 5 task 6: the nav column is wrapped in the navstart and navend parts, which page_footer() leaves out
        # when the page has no nav to show; each item is the key badge, hidden from assistive technology, then the label.
        header = self.parts['header']
        self.assertIn('<div class="rz-columns">\n  {navstart}{navad}{nav}{navend}\n  <main class="rz-main{mainclass}"{mainid}>\n', header)
        # A signed-in player's page moves what stands between the two tags to {pagemenu}, before the story (Maintenance
        # task 47); the page's id for "Skip to content" is on the main part or, there, on the story.
        self.assertEqual(1, header.count('{pagemenu}'))
        self.assertIn('   <h1 class="rz-title">{title}</h1>{wayout}\n   {pagenav}{pagescene}{pagemenu}<div class="rz-card rz-content"{storyid}>', header)
        self.assertNotIn('id="rz-content"', header + self.parts['footer'])
        self.assertEqual(1, header.count('<a class="rz-skip" href="#rz-content">Skip to content</a>'))
        self.assertNotIn('<nav', header)
        # The nav column's id is the phone tab bar's Go target (Phase 5 task 8).
        self.assertEqual('<nav class="rz-nav" id="rz-nav" aria-label="Navigation"><div class="rz-card rz-nav-panel">\n', self.parts['navstart'])
        self.assertEqual('</div></nav>\n', self.parts['navend'])
        self.assertEqual('<a href="{link}" {accesskey} class="rz-navitem nav" {popup}><span class="rz-key" aria-hidden="true">{key}</span>'
                         '<span class="rz-navlabel">{text}</span></a>\n', self.parts['navitem'])
        # No inline script in the template or from the code that fills {script}: the key map is data, the script static.
        self.assertNotIn('<script', self.text)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        output = (ROOT / 'lib' / 'output.php').read_text(errors='replace')
        for inline in ('onkeypress', 'keyevent', '$quickkeys[$key]="'):
            self.assertNotIn(inline, pageparts, inline)
            self.assertNotIn(inline, output, inline)
        # The map is the key script's data-rz-keys attribute (Phase 6 task 3; until then a JSON script element).
        self.assertNotIn('<script type=\\"application/json\\"', pageparts)
        self.assertIn('return "<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/keys.js\')."\\" defer data-rz-keys=\'".$json."\'></script>";', pageparts)
        keys = (ROOT / 'assets' / 'ui' / 'keys.js').read_text()
        self.assertTrue(keys.isascii())
        self.assertIn("document.querySelector('script[data-rz-keys]')", keys)
        self.assertIn("JSON.parse(data.getAttribute('data-rz-keys'))", keys)
        self.assertIn("document.addEventListener('keypress'", keys)
        # 1.1.2's rule: no key while typing in an input or a textarea, or with Alt or Ctrl held; since maintenance task 52
        # nor with the Command key, and a key held down counts once.
        self.assertIn("if (name === 'INPUT' || name === 'TEXTAREA' || e.altKey || e.ctrlKey || e.metaKey) { return; }", keys)
        self.assertIn("document.addEventListener('keydown', function (e) { held = !!e.repeat; });", keys)
        self.assertLess(keys.index("if (held || e.repeat) { return; }"), keys.index("if (action[0] === 'press') {"))
        self.assertIn("document.querySelector('button[data-rz-key=\"' + c + '\"]')", keys)
        for action in ("'go'", "'open'", "'popup'", "'press'"):
            self.assertIn(action, keys)
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import '):
            self.assertNotIn(unsafe, keys, unsafe)

    def test_the_nav_row_and_badge_styles(self):
        # Phase 5 task 6: 44px rows; hover and focus darken the row, so the badge outline keeps 3:1 or more; the badge
        # sits on the nav's own background, never --raised.
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        tokens = dict(re.findall(r'(--[a-z-]+):\s*(#[0-9A-Fa-f]{6});', (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()))

        def rule(selector):
            found = re.search(r'(?m)^' + re.escape(selector) + r'\s*\{([^}]*)\}', css)
            self.assertIsNotNone(found, selector)
            return found.group(1)

        row = rule('.rz-navitem')
        self.assertIn('min-height: var(--touch-target);', row)
        self.assertIn('width: 100%;', row)
        self.assertIn('border-radius: var(--radius-control);', row)
        fill = re.search(r'background: var\((--[a-z-]+)\)', rule('.rz-navitem:hover, .rz-navitem:focus-visible')).group(1)
        badge = rule('.rz-key')
        for value in ('width: var(--key-badge-size);', 'height: var(--key-badge-size);', 'border: 1px solid var(--input-border);',
                      'border-radius: var(--radius-badge);', 'background: transparent;', 'color: var(--accent);',
                      'font-family: var(--font-ui);', 'font-weight: var(--weight-ui-bold);', 'font-size: var(--size-small);'):
            self.assertIn(value, badge)
        self.assertNotIn('--raised', badge)
        self.assertNotIn('--raised', rule('.rz-navitem:hover, .rz-navitem:focus-visible'))
        self.assertIn('border-color: transparent;', rule('.rz-key:empty'))
        # The badge outline against every fill it sits on: the nav card and the hovered or focused row.
        self.assertEqual('--ground', fill)
        for behind, expected in (('--panel', 3.04), ('--ground', 3.26)):
            ratio = contrast(tokens['--input-border'], tokens[behind])
            self.assertGreaterEqual(ratio, 3.0, behind)
            self.assertEqual(expected, round(ratio, 2), behind)
        # The key and the label stay readable on the row fill.
        self.assertGreaterEqual(contrast(tokens['--accent'], tokens[fill]), 4.5)
        self.assertGreaterEqual(contrast(tokens['--text'], tokens[fill]), 4.5)

    def test_the_phone_tab_bar(self):
        # Phase 5 task 8: the tab bar is in the page footer only, after the footer, never in a popup. Feed is a link to the feed, a paper
        # outside forced navigation (maintenance task 97; until then no tab led to another page, and Talk, which jumped to the page's talk, stood there); each
        # other tab is an anchor on the page. Their targets: the nav column, the character panel and the More section, each id in the template or the code once.
        footer = self.parts['footer']
        self.assertEqual(1, self.text.count('{tabbar}'))
        self.assertIn('</footer>\n{tabbar}\n</body>', footer)
        self.assertEqual('<nav class="rz-tabbar" aria-label="Sections">{tabs}</nav>\n', self.parts['tabbar'])
        self.assertEqual('<a class="rz-tab" href="{link}"{current}>{icon}<span class="rz-tab-label">{label}</span></a>\n', self.parts['tab'])
        self.assertEqual(['{link}'], re.findall(r'href="([^"]*)"', self.parts['tabbar'] + self.parts['tab']))
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        function = pageparts[pageparts.index('function resurrection_tabbar_html('):]
        function = function[:function.index('\n}\n')]
        # The order of the page (Maintenance task 47), Feed where Talk was. In the village Go leads to the map its navs
        # are (Maintenance task 56), and then not to a column.
        self.assertIn('if (!empty($resurrection_nav_map)) $tabs["rz-map"] = "Go";\n\telseif ($navs) $tabs["rz-nav"] = "Go";', function)
        self.assertEqual([('rz-map', 'Go'), ('rz-nav', 'Go'), ('rz-feed-page', 'Feed'), ('rz-character', 'Character'), ('rz-more', 'More')],
                         re.findall(r'\$tabs\["([a-z-]+)"\] = "([A-Za-z]+)";', function))
        # Go only with the nav column, Feed and Character only signed in, More always. The feed's is the one tab that is made apart, and every other jumps on the page.
        self.assertIn('if ($navs) $tabs["rz-nav"] = "Go";', function)
        self.assertIn('$signed = !empty($session[\'loggedin\']) && !empty($session[\'user\'][\'loggedin\']);', function)
        self.assertIn('if ($signed) {\n\t\t$tabs["rz-feed-page"] = "Feed";\n\t\t$tabs["rz-character"] = "Character";\n\t}', function)
        self.assertIn('if ($target === "rz-feed-page") {\n\t\t\t$out .= resurrection_feed_tab()."\\n";\n\t\t\tcontinue;', function)
        self.assertIn('$parts = array("target"=>$target, "link"=>"#".$target, "current"=>"",', function)
        self.assertNotIn('resurrection_talk', function)
        feed = pageparts[pageparts.index('function resurrection_feed_tab('):]
        self.assertIn('"link"=>"feed.php"', feed[:feed.index('\n}\n')])
        # Not on an operator page. (Until Phase 5 task 15 nor in a template without the parts, the 1.1.2 skins; the one
        # template has them, checked above.)
        self.assertNotIn('isset($template', function)
        # An icon over each word (Maintenance task 47), 22px, in the header controls' line style, hidden from assistive
        # technology; none in a template (a host's older copy) whose tab has no {icon}, so no warning is printed there.
        self.assertIn("if (strpos($template['tab'] ?? '', '{icon}') !== false) $parts[\"icon\"] = resurrection_tab_icon($target);", function)
        icons = pageparts[pageparts.index('function resurrection_tab_icon('):]
        icons = icons[:icons.index('\n}\n')]
        self.assertEqual(['rz-nav', 'rz-character', 'rz-more'], re.findall(r'"(rz-[a-z]+)" => "<', icons))
        # The feed's is its button's in the header (maintenance task 97).
        self.assertIn('"rz-feed-page" => RESURRECTION_FEED_ICON,', icons)
        self.assertIn("'feed'=>RESURRECTION_FEED_ICON,", pageparts)
        self.assertIn('$shapes["rz-map"] = $shapes["rz-nav"];', icons)
        style = r"width='(\d+)' height='(\d+)' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1\.8'\"?\s*\.?\"? stroke-linecap='round' stroke-linejoin='round' aria-hidden='true' focusable='false'"
        self.assertEqual([('22', '22')], re.findall(style, icons))
        control = pageparts[pageparts.index('function resurrection_header_icon('):] if 'function resurrection_header_icon(' in pageparts else pageparts
        self.assertIn(('24', '24'), re.findall(style, control))
        self.assertIn('if (resurrection_page_kind() === \\Resurrection\\Ui\\Art::OPERATOR) return "";', function)
        # Nor on a staff page, in the staff shell (Maintenance task 13): its Menu is at the top of the page.
        self.assertIn('$footer=str_replace("{tabbar}",$shell ? "" : resurrection_tabbar_html($navcolumn[0] !== ""),$footer);', pageparts)
        self.assertEqual(1, self.parts['navstart'].count('id="rz-nav"'))
        self.assertEqual(1, footer.count('<aside class="rz-character" id="rz-character"'))
        self.assertEqual(1, footer.count('<section class="rz-more" id="rz-more" aria-label="More">'))
        self.assertIn('return "<span class=\\"rz-talk\\" id=\\"rz-talk\\"></span>";', pageparts)
        for target in ('rz-nav', 'rz-character', 'rz-more', 'rz-talk'):
            self.assertEqual(0, sum(self.parts[part].count(f'id="{target}"') for part in ('header', 'popuphead', 'popupfoot')), target)
        # The place a press opens a talk at, a phone's Talk tab's until maintenance task 97: the anchor is printed by viewcommentary() only, after its check that the commentary is not blocked.
        calls = {}
        for name, text in tracked_php().items():
            for line in text.splitlines():
                if 'resurrection_talk_anchor()' in line and not re.match(r'\s*(\*|//|/\*\*)', line) and 'function resurrection_talk_anchor()' not in line:
                    calls.setdefault(name, []).append(line.strip())
        self.assertEqual({'lib/commentary.php': ['rawoutput(resurrection_talk_anchor());']}, calls)
        commentary = (ROOT / 'lib' / 'commentary.php').read_text(errors='replace')
        view = commentary[commentary.index('function viewcommentary('):]
        self.assertLess(view.index("blockcommentarea"), view.index('rawoutput(resurrection_talk_anchor());'))
        # The More section: MoTD, Petition for Help, and Credits where allowed (the footer's {credits}, filled by the same
        # rule), after the columns.
        self.assertIn('<div class="rz-more-links">{motd}{petition}{credits}</div>', footer)
        self.assertLess(footer.index('</aside>'), footer.index('<section class="rz-more"'))
        self.assertLess(footer.index('<section class="rz-more"'), footer.index('<footer'))
        # Popups: none of the phone's pieces.
        for part in ('popuphead', 'popupfoot'):
            for piece in ('{tabbar}', '{phonehead}', 'rz-more', 'rz-tab'):
                self.assertNotIn(piece, self.parts[part], f'{part}: {piece}')
        # The script that marks the current tab: static, ASCII, no unsafe calls.
        self.assertIn('"<script src=\\"".\\Resurrection\\Ui\\AssetUrl::versioned(\'assets/ui/tabs.js\')."\\" defer></script>"', function)
        tabs = (ROOT / 'assets' / 'ui' / 'tabs.js').read_text()
        self.assertTrue(tabs.isascii())
        for unsafe in ('eval(', 'innerHTML', 'document.write', 'new Function', 'http:', 'https:', 'import ', 'location.'):
            self.assertNotIn(unsafe, tabs, unsafe)

    def test_the_phone_header(self):
        # Phase 5 task 8: the compact character header is in the page header, signed in only; the stylesheet hides the
        # header's wordmark row when it is there. Signed out the wordmark stays.
        header = self.parts['header']
        self.assertEqual(1, self.text.count('{phonehead}'))
        self.assertIn('</div>\n {phonehead}\n</header>', header)
        self.assertIn('<span class="rz-wordmark-title">Legend of the Green Dragon</span>', header)
        head = self.parts['phonehead']
        for piece in ('<p class="rz-phonehead-name">{name}</p>', '<p class="rz-phonehead-sub">{subtitle}</p>',
                      '<div class="rz-phonehead-mail">{mail}</div>', '<div class="rz-phonehead-bars">{bars}</div>'):
            self.assertIn(piece, head)
        self.assertLess(head.index('{portrait}'), head.index('{name}'))
        # The fill's width is a class, rz-fill-0 to rz-fill-100 (Phase 6 task 3; until then an inline width).
        self.assertIn('<div class="rz-phonebar-fill rz-fill-{percent}"></div>', self.parts['phonebar'])
        self.assertNotIn('style=', self.text)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        self.assertIn('if (empty($session[\'user\'][\'loggedin\']) || empty($session[\'loggedin\'])) return "";', pageparts)

    def test_the_phone_styles(self):
        # Phase 5 task 8: the phone's pieces are hidden until the phone breakpoint; below 900px the content comes first,
        # then the navs, then the character panel; below 600px the tab bar is fixed to the bottom with its 52px tabs, and
        # the page is padded by the bar's height, its 1px border and the safe area, so the footer is never under it.
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        self.assertIn('\n.rz-phonehead, .rz-more, .rz-tabbar { display: none; }\n', css)
        stack, phone = media_block(css, '900px'), media_block(css, '600px')
        order = {name: int(value) for name, value in re.findall(r'\.rz-(main|nav|character) \{ order: (\d+); \}', stack)}
        self.assertEqual({'main': 1, 'nav': 2, 'character': 3}, order)
        outside = css.replace(stack, '').replace(phone, '')
        for selector in ('.rz-tabbar {', '.rz-tab {', '.rz-phonehead {', '.rz-more {'):
            self.assertNotIn('\n' + selector, outside, selector)
            self.assertIn('\n  ' + selector, phone, selector)
        bar = re.search(r'\n  \.rz-tabbar \{([^}]*)\}', phone).group(1)
        for value in ('display: flex;', 'position: fixed;', 'bottom: 0;', 'padding-bottom: env(safe-area-inset-bottom);',
                      'background: var(--header);', 'border-top: 1px solid var(--border);'):
            self.assertIn(value, bar)
        tab = re.search(r'\n  \.rz-tab \{([^}]*)\}', phone).group(1)
        for value in ('flex: 1 1 0;', 'flex-direction: column;', 'min-height: var(--tab-height);', 'font-size: var(--size-small);', 'font-weight: var(--weight-ui-bold);'):
            self.assertIn(value, tab)
        self.assertIn('.rz-tab-icon { width: var(--icon-size-tab); height: var(--icon-size-tab); flex: none; }', phone)
        self.assertIn('.rz-tab:hover, .rz-tab-current, .rz-tab[aria-current="page"] { color: var(--accent); }', phone)
        # How many new replies, at the feed's icon; and where the bar has the feed, the header has Mail alone (maintenance task 97).
        self.assertRegex(phone, r'\n  \.rz-tabmark \{[^}]*position: absolute;[^}]*background: var\(--accent\);[^}]*\}')
        self.assertIn('.rz-page:has(.rz-tabbar) .rz-header-actions .rz-control-feed { display: none; }', phone)
        self.assertIn('.rz-page:has(.rz-tabbar) { padding-bottom: calc(var(--tab-height) + 1px + env(safe-area-inset-bottom)); }', phone)
        self.assertIn('.rz-header:has(.rz-phonehead) .rz-header-inner { display: none; }', phone)
        tile = re.search(r'\n  \.rz-navitem \{([^}]*)\}', phone).group(1)
        for value in ('min-height: var(--nav-tile-height);', 'background: var(--panel);', 'border: 1px solid var(--border);',
                      'border-radius: var(--radius-control);'):
            self.assertIn(value, tile)
        self.assertIn('.rz-navitem .rz-key { display: none; }', phone)
        self.assertIn('.rz-content table { display: block; max-width: 100%; overflow-x: auto; }', phone)

    def test_the_staff_shell_menu_and_phone_width(self):
        """Maintenance task 13, TESTS 8: the markup and the stylesheet rules the staff shell's phone layout rests on. The
        side navigation is a details element whose summary is the Menu, so it opens with no script, with the labelled
        navigation inside it; the page's own links are a "This page" navigation, labelled by its heading, above the
        content; the header has the Staff mark and the body its class; no part of the shell has a script, an event
        handler or a style attribute, and the safe frame has the same parts. The Menu is a full tap target; on a desktop
        the navigation shows with the Menu closed where the browser can (::details-content), and the Menu stays as the
        way in where it cannot; below 900px the Menu is at the top, full width; below 600px the open Menu's entries are
        tiles and the This page links two columns that shrink to fit; no rule of the shell sets a width that could be
        wider than the screen. The pages themselves, at 390 x 844 with scripts off (none wider than the screen, the Menu
        opening and its entries working), are checked in a browser by tests/browser/staff_shell.py: CI runs no browser,
        so that is a local check, its result in docs/history/maintenance/MAINT13-20261202.md."""
        p = self.parts
        self.assertEqual('<div class="rz-staffside"><details class="rz-staffmenu"><summary class="rz-staffmenu-toggle">'
                         '<span class="rz-staffmenu-label">{menu}</span></summary><nav class="rz-staffnav" id="rz-staffnav" aria-label="{label}">\n',
                         p['staffnavstart'])
        self.assertEqual('</nav></details></div>\n', p['staffnavend'])
        self.assertEqual('<h2 class="rz-staffnav-head">{title}</h2>\n', p['staffnavhead'])
        self.assertEqual('<h3 class="rz-staffnav-sub">{title}</h3>\n', p['staffnavsub'])
        self.assertEqual('<div class="rz-staffnav-back">{item}</div>\n', p['staffback'])
        self.assertEqual('<span class="rz-staffmark">{text}</span>\n', p['staffmark'])
        self.assertEqual('<nav class="rz-pagenav" aria-labelledby="rz-pagenav-head"><h2 class="rz-pagenav-head" id="rz-pagenav-head">{title}</h2>'
                         '<div class="rz-pagenav-links">{navs}</div></nav>\n', p['pagenav'])
        header = p['header']
        self.assertIn('<body class="rz-page{bodyclass}">\n<a class="rz-skip" href="#rz-content">Skip to content</a>\n', header)
        self.assertIn('<span class="rz-wordmark-sub">Resurrection</span>\n  </div>{staffmark}\n  <div class="rz-header-portrait">', header)
        # The tags between are empty there but {mainid}, which holds id="rz-content" (Maintenance task 47): the frame it had.
        self.assertIn('<main class="rz-main{mainclass}"{mainid}>\n   <h1 class="rz-title">{title}</h1>{wayout}\n   {pagenav}{pagescene}{pagemenu}<div class="rz-card rz-content"{storyid}>', header)
        # The side navigation goes where the game's navigation goes: page_footer() fills {navstart} and {navend} with it.
        self.assertIn('{navstart}{navad}{nav}{navend}', header)
        frame_source = (ROOT / 'src' / 'Ui' / 'SafeFrame.php').read_text()
        frame = parts(re.search(r"private const string TEMPLATE = <<<'HTML'\n(.*?)\nHTML;\n", frame_source, re.S).group(1))
        for name in ('staffmark', 'staffnavstart', 'staffnavend', 'staffnavhead', 'staffnavsub', 'staffback', 'pagenav'):
            self.assertNotRegex(p[name], r'<script|\son[a-z]+=|style=', name)
            self.assertEqual(p[name], frame[name], name)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        toggle = re.search(r'\n\.rz-staffmenu-toggle \{([^}]*)\}', css).group(1)
        for value in ('display: flex;', 'min-height: var(--touch-target);', 'cursor: pointer;', 'list-style: none;'):
            self.assertIn(value, toggle)
        self.assertIn('\n.rz-staffmenu-toggle::-webkit-details-marker { display: none; }\n', css)
        self.assertIn('\n@supports selector(::details-content) {\n  @media (min-width: 901px) {\n    .rz-staffmenu-toggle { display: none; }\n'
                      '    .rz-staffmenu::details-content { display: block; content-visibility: visible; }\n  }\n}\n', css)
        self.assertIn('\n.rz-staffside { flex: 1 1 var(--width-nav-min); max-width: var(--width-nav-max); min-width: 0; }\n', css)
        stack, phone = media_block(css, '900px'), media_block(css, '600px')
        self.assertIn('\n  .rz-staffside { flex: 1 1 100%; max-width: none; order: 0; }\n', stack)
        for rule in ('.rz-staffnav .rz-navitem { min-height: var(--nav-tile-height); background: none; border: 0; }',
                     '.rz-pagenav-links { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }',
                     '.rz-pagenav .rz-navitem { width: 100%; }'):
            self.assertIn('\n  ' + rule + '\n', phone)
        self.assertIn('\n.rz-pagenav .rz-navitem { width: auto; max-width: 100%;', css)
        # No rule of the shell sets a width of its own in pixels beyond the chevron's 8px.
        shell = re.findall(r'(?m)^ *([^{}\n]*\.rz-(?:staff|pagenav)[^{}\n]*)\{([^}]*)\}', css)
        self.assertGreater(len(shell), 20)
        for selector, block in shell:
            for width in re.findall(r'(?<![-a-z])(?:min-|max-)?width:\s*([0-9.]+px)', block):
                self.assertEqual('8px', width, selector)

    def test_the_player_page_styles(self):
        # Maintenance task 47: a signed-in player's page is laid out in the order of its source. Above 900px, with a menu,
        # the main part is a grid of two columns: the menu in the first, spanning every row, and in the second the title,
        # the picture and the story, whose row takes what a long menu needs. No rule moves a part out of the source's order.
        css = re.sub(r'/\*.*?\*/', '', (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text(), flags=re.S)
        self.assertIn('\n.rz-main-player { display: grid; grid-template-columns: minmax(0, 1fr) auto; }\n', css)
        wide = css[css.index('@media (min-width: 901px) {\n  .rz-main-player {'):]
        wide = wide[:wide.index('\n}\n')]
        for rule in ('grid-template-columns: var(--width-nav-min) minmax(0, 1fr);', 'grid-template-rows: auto auto 1fr;',
                     '.rz-main-menu > .rz-title { grid-area: 1 / 2; }', '.rz-main-menu > .rz-scene { grid-area: 2 / 2; }',
                     '.rz-main-menu > .rz-content { grid-area: 3 / 2; align-self: start; }',
                     '.rz-main-menu > .rz-nav { grid-area: 1 / 1 / -1; align-self: start; }',
                     # The way out is only the menu's row there.
                     '.rz-main-menu > .rz-wayout { display: none; }'):
            self.assertIn(rule, wide)
        self.assertEqual(['0'], re.findall(r'\.rz-main-(?:player|menu)[^{}]*\{[^}]*(?<![a-z-])order: (\d+);', css))
        stack, phone = media_block(css, '900px'), media_block(css, '600px')
        # To 900px the way out is beside the title and its row is not in the menu, whose rows stand in two columns.
        self.assertIn('\n  .rz-navout { display: none; }\n', stack)
        self.assertIn('.rz-main-menu .rz-nav-panel { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 8px; }', stack)
        self.assertEqual(1, css.count('.rz-navout { display: none; }'))
        self.assertEqual(1, css.count('.rz-wayout { display: none; }'))
        control = re.search(r'\n\.rz-wayout \{([^}]*)\}', css).group(1)
        # Its color is the main button's (maintenance task 94, Jim; until then outlined: a 1px --input-border and --text).
        for value in ('min-height: var(--touch-target);', 'border: 1px solid var(--accent);', 'background: var(--accent);', 'color: var(--ground);',
                      'font-weight: var(--weight-ui-bold);', 'border-radius: var(--radius-control);'):
            self.assertIn(value, control)
        self.assertIn('\n.rz-wayout:hover { background: var(--accent-hover); border-color: var(--accent-hover); color: var(--ground); }\n', css)
        press = re.search(r'\nbutton\.rz-wayout \{([^}]*)\}', css).group(1)
        for property_ in ('background', 'font-weight', 'color', 'border'):
            self.assertNotIn(property_ + ':', press)
        # The strip: from 601 to 900px on every page that has one, from 901 to 1151px on a page with a menu, never on a phone.
        self.assertRegex(css, r'\n\.rz-strip \{ display: none;')
        self.assertIn('@media (min-width: 901px) and (max-width: 1151px) { .rz-strip-menu { display: block; } }', css)
        self.assertIn('\n  .rz-strip { display: block; }\n', stack)
        # The character panel goes by the same media queries (maintenance task 48), never by whether it fits: until then the
        # main part's basis was its columns' widths, and where a browser's own scrollbar took the last pixels the panel went
        # under the page while the strip was already gone (1152 to 1166 with a menu, 901 to 922 without). Beside the page the
        # main part's basis is 0, so the panel never wraps; from 901 to 1151 a page with a menu takes the whole row.
        self.assertIn('\n  .rz-main-player { flex-basis: 0; }\n', wide)
        self.assertIn('\n@media (min-width: 901px) and (max-width: 1151px) { .rz-main-menu { flex-basis: 100%; } }\n', css)
        self.assertEqual(['0', '100%'], re.findall(r'\.rz-main-(?:player|menu)[^{}]*\{[^}]*flex-basis: ([^;]+);', css))
        self.assertRegex(css, r'\n\.rz-character \{ flex: 1 1 var\(--width-character-min\);')
        self.assertIn('\n  .rz-strip { display: none; }\n', phone)
        # On a phone a list too wide for the screen scrolls inside the story's card: the page never scrolls sideways.
        self.assertIn('\n  .rz-main-player > .rz-content { overflow-x: auto; }\n', phone)
        # The counts' words are hidden from the eye alone.
        word = re.search(r'\.rz-strip-word \{([^}]*)\}', stack).group(1)
        self.assertIn('clip: rect(0 0 0 0);', word)
        self.assertNotIn('display: none', word)
        # The strip and the way out: no script, event handler or style attribute; the way out's name is the nav's whole text.
        for part in ('wayout', 'strip', 'stripportrait', 'stripcount'):
            self.assertNotRegex(self.parts[part], r'<script|\son[a-z]+=|style=', part)
        self.assertRegex(self.parts['wayout'], r'\A<a class="rz-wayout" href="\{link\}"\{accesskey\} aria-label="\{name\}"><svg [^>]*aria-hidden="true" focusable="false">'
                                               r'<path d="[^"]*"/></svg><span class="rz-wayout-label">\{label\}</span></a>\n\Z')

    def test_the_small_page_the_note_the_answer_and_the_card_that_asks(self):
        # Maintenance task 48. The wide button is as wide as its page, 56px tall at least, in every width; the quiet links
        # and the card's buttons are full targets, and the card's two buttons are each a row of their own on a phone.
        css = re.sub(r'/\*.*?\*/', '', (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text(), flags=re.S)
        tokens = dict(re.findall(r'(--[a-z-]+):\s*(#[0-9A-Fa-f]{6});', (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()))
        rule = lambda selector: re.search(r'\n' + re.escape(selector) + r' \{([^}]*)\}', css).group(1)
        for value in ('display: flex;', 'width: 100%;', 'min-height: 56px;', 'box-sizing: border-box;'):
            self.assertIn(value, rule('.rz-content .rz-next .button'))
        self.assertIn('min-height: var(--touch-target);', rule('.rz-content .rz-also a'))
        self.assertIn('min-height: 52px;', rule('.rz-content .rz-askbar .button'))
        self.assertIn('\n  .rz-content .rz-askbar .button { flex: 1 1 100%; }\n', media_block(css, '600px'))
        # The edges: green for what was done, gold for the answer, the damage color for something lost.
        self.assertIn('border-left: 3px solid var(--health);', rule('.rz-donenote'))
        self.assertIn('border: 1px solid var(--accent);', rule('.rz-answer'))
        self.assertIn('border-color: var(--damage);', rule('.rz-answer-lost'))
        self.assertIn('color: var(--damage);', rule('.rz-content .rz-answer-lost h2'))
        # Every text on its fill 4.5:1 or better, every edge 3:1 on what it stands on.
        for text, fill in (('--text', '--raised'), ('--accent', '--header'), ('--damage', '--header'), ('--text', '--header'), ('--muted', '--header'), ('--damage', '--panel')):
            self.assertGreaterEqual(contrast(tokens[text], tokens[fill]), 4.5, (text, fill))
        for edge, fill in (('--health', '--raised'), ('--accent', '--header'), ('--damage', '--panel'), ('--input-border', '--panel')):
            self.assertGreaterEqual(contrast(tokens[edge], tokens[fill]), 3, (edge, fill))

    def test_page_and_popup_heads(self):
        for part in ('header', 'popuphead'):
            head = self.parts[part]
            # The page starts with the doctype: nothing, not even a newline, before it.
            self.assertTrue(head.startswith('<!DOCTYPE html>\n<html lang="en">\n<head>\n'), part)
            self.assertIn('<meta name="viewport" content="width=device-width, initial-scale=1">', head)
            self.assertIn('<link rel="stylesheet" href="assets/ui/resurrection.css">', head)
            self.assertEqual(2, head.count('{title}'), part)
        for part in ('footer', 'popupfoot'):
            self.assertTrue(self.parts[part].endswith('</body>\n</html>\n'), part)

    def test_ascii_only(self):
        # Pages are sent in the game's charset setting (iso-8859-1 by default): the template stays ASCII, with entities.
        self.assertTrue(TEMPLATE.read_bytes().isascii())

    def test_the_stylesheet_and_what_it_loads(self):
        for href in re.findall(r'<link[^>]*href="([^"]+)"', self.text):
            self.assertTrue((ROOT / href).is_file(), href)
        css = (ROOT / 'assets' / 'ui' / 'resurrection.css').read_text()
        # Each import carries its file's version (Phase 6 task 18, N1; scripts/asset-versions.py).
        self.assertEqual(['fonts.css', 'tokens.css'], re.findall(r"@import url\('([^'?]+)\?v=[0-9a-f]{12}'\);", css))
        for name in ('fonts.css', 'tokens.css'):
            self.assertTrue((ROOT / 'assets' / 'ui' / name).is_file(), name)
        self.assertTrue(css.isascii())
        # The breakpoints are literals equal to their tokens (a custom property cannot be used in a media query).
        tokens = (ROOT / 'assets' / 'ui' / 'tokens.css').read_text()
        for token, width in (('--breakpoint-stack', '900px'), ('--breakpoint-phone', '600px')):
            self.assertIn(f'{token}: {width};', tokens)
            self.assertIn(f'@media (max-width: {width})', css)

    def test_it_is_the_one_template(self):
        # Phase 5 task 15: prepare_template() and loadtemplate() load templates/resurrection.htm and nothing else (1.1.2
        # chose a skin by its template cookie, then the defaultskin setting, then jade.htm; tasks 3 to 14 by the same,
        # with resurrection.htm the default). Until the Phase 5 close-out the fallback for a template with errors was the
        # same file; it is the built-in safe frame now (test_safe_frame.py), and a missing file is never loaded.
        template = (ROOT / 'lib' / 'template.php').read_text()
        self.assertIn('$templatename="resurrection.htm";', template)
        self.assertIn('$template = $readable ? loadtemplate($templatename) : array();', template)
        self.assertIn('$template=\\Resurrection\\Ui\\SafeFrame::parts();', template)
        self.assertNotIn('loadtemplate("', template)
        pageparts = (ROOT / 'lib' / 'pageparts.php').read_text(errors='replace')
        self.assertIn('$fulltemplate = file_get_contents("templates/resurrection.htm");', pageparts)
        for name in ('lib/template.php', 'lib/pageparts.php', 'home.php', 'prefs.php', 'lib/installer/installer_default_settings.php'):
            source = code(name)
            for gone in ('defaultskin', 'homeskinselect', "_COOKIE['template']", '"jade.htm"'):
                self.assertNotIn(gone, source, f'{name}: {gone}')
        self.assertEqual([TEMPLATE], sorted((ROOT / 'templates').glob('*.htm')))


def code(name):
    """A PHP file's text without its comments (the comments that tell a removal's history may name what was removed)."""
    text = (ROOT / name).read_text(errors='replace')
    text = re.sub(r'/\*.*?\*/', '', text, flags=re.S)
    return re.sub(r'(?m)(^|[ \t;{}])(//|#).*$', r'\1', text)


class TemplatePartsReaderTests(unittest.TestCase):
    """The readers themselves."""

    def test_parts_split_like_loadtemplate(self):
        self.assertEqual({'a': 'one\n', 'b': '<p>{x}</p>'}, parts('<!--!a-->one\n<!--!b--><p>{x}</p>'))

    def test_the_xor_tag_is_copyright(self):
        self.assertEqual('copyright', xor_tag((ROOT / 'common.php').read_text()))

    def test_contrast(self):
        self.assertEqual(21.0, round(contrast('#FFFFFF', '#000000'), 2))
        self.assertEqual(13.99, round(contrast('#ECE4D4', '#1B1814'), 2))

    def test_tags_match_the_clean_up(self):
        self.assertEqual(['a', 'b'], tags('{a} { not a tag } {b}\n{\nno}'))


if __name__ == '__main__':
    unittest.main()
