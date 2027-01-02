"""The chat feed's script (maintenance task 37; assets/ui/behaviors.js, docs/UI-DESIGN-SPEC.md, "Commentary").

Read as source: the feed asks only the address a chat's list names in data-rz-feed (chatfeed.php on the page's own
origin, credentials included, redirects not followed), writes innerHTML only from a 200 JSON answer's rows, waits a
429's Retry-After, stops on any other answer, a network error or 15 minutes without a key press, click or touch, asks
every 15 seconds only while the tab is visible, announces the rows politely, and has no inline handler, eval or
Function. Since maintenance task 55 it counts posts, not the list's line between new and old, and keeps every age in the list
right by the server's time. Since maintenance task 96 the new ones go on top; it names the posts it shows, makes of each what
the answer has, and leaves alone the one the player is busy with; a heart and "See All" ask the list's own address, and the form is
sent or the link followed when that fails. Since maintenance task 97 it says what it was told each post is like, and the page says
when it stops for good; the feed's questions (feed.php) are POSTs with the form token, and its "See All" is a button. The page's half (the attributes, the grant) is LiveChatFeedTest's;
CI has no browser, so the script's run in one is a local check (tests/browser/talk.py).
"""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'assets' / 'ui' / 'behaviors.js'


def feed_code():
    """The feed's part of the script: from its comment to ready()."""
    text = SCRIPT.read_text()
    start = text.index('// The chat feed (maintenance task 37)')
    return text[start:text.index('function ready()', start)]


def names_code():
    """The part of the list of players while a name is written (maintenance task 100)."""
    text = SCRIPT.read_text()
    start = text.index('// The list of players while a name is written (maintenance task 100)')
    return text[start:text.index('// The chat feed (maintenance task 37)', start)]


def function(code, name):
    """The body of a named function in the feed's code."""
    start = code.index('function ' + name + '(')
    opening = code.index('{', start)
    depth = 0
    for index in range(opening, len(code)):
        depth += {'{': 1, '}': -1}.get(code[index], 0)
        if depth == 0:
            return code[opening:index + 1]
    raise AssertionError('unclosed ' + name)


class LiveChatScriptTests(unittest.TestCase):
    def test_the_header_documents_the_feed(self):
        header = SCRIPT.read_text().split('*/', 1)[0]
        for words in ('data-rz-feed="chatfeed.php?section=..."', 'data-rz-talk="chatfeed.php?section=..."', 'data-rz-feed-after', 'data-rz-feed-limit', 'every 15', 'New messages are waiting.',
                      'Retry-After', '15 minutes without a key press, click or touch', 'innerHTML', 'data-rz-feed-refresh', 'is left alone until the player is done', 'data-rz-ago-now, -m, -h and -d', "the server's time",
                      "never from this browser's clock", 'the page says so over the posts', 'data-rz-feed-stopped', 'data-rz-feed-told', 'data-rz-feed-tab="following"', 'so that no address names a post'):
            self.assertIn(words, re.sub(r'\s+', ' ', header))
        self.assertIn("each('ul.rz-posts[data-rz-feed]', startFeed);", SCRIPT.read_text())

    def test_it_asks_only_the_lists_own_feed_address(self):
        text, code = SCRIPT.read_text(), feed_code()
        self.assertEqual((3, 2), (text.count('fetch('), code.count('fetch(')), 'two requests of the feed\'s: a question\'s, the feed\'s and "See All"\'s alike, and a heart\'s; and the list of players\' (below)')
        self.assertEqual(1, code.count('window.fetch(url.href, '))
        self.assertEqual(1, code.count('window.fetch(address.href, '))
        self.assertEqual(['(list, address, asks)', '(list, address, { all: link.getAttribute(\'data-rz-post\') })'], re.findall(r'(?<!function )question(\((?:[^()]|\([^()]*\))*\))', code))
        address = function(code, 'feedAddress')
        self.assertIn("list.getAttribute(name)", address)
        self.assertEqual(["(list, 'data-rz-feed')", "(list, 'data-rz-talk')"], re.findall(r"= (?:list && window\.fetch \? )?feedAddress(\([^)]*\))", code))
        self.assertIn('url.origin !== window.location.origin', address)
        self.assertIn(r"!/\/chatfeed\.php$/.test(url.pathname)", address)
        self.assertIn('return null;', address)
        start = function(code, 'startFeed')
        self.assertIn("var address = feedAddress(list, 'data-rz-feed');", start)
        self.assertIn('if (!address ||', start)
        ask = function(code, 'ask')
        self.assertIn("var asks = { after: String(after) };", ask)
        # The posts it shows, what it was told each is like, and those whose replies are all shown.
        self.assertIn("asks.posts = shown.map(postNumber).join(',');", ask)
        self.assertIn("asks.told = shown.map(function (item) { return told[postNumber(item)] || ''; }).join(',');", ask)
        self.assertIn("asks.open = open.map(postNumber).join(',');", ask)
        heart, question = function(code, 'pressHeart'), function(code, 'question')
        for asks in (heart, question):
            for option in ("credentials: 'include'", "redirect: 'manual'", "cache: 'no-store'"):
                self.assertIn(option, asks)
        self.assertIn("method: 'POST'", heart)
        # A place's question is a GET with what it asks in the address; the feed's a POST with the token, and nothing in the address (maintenance task 97).
        self.assertIn('var url = new URL(address.href);', question)
        feeds, places = question[question.index('if (tab) {'):question.index('} else {')], question[question.index('} else {'):]
        self.assertIn("options.method = 'POST';", feeds)
        self.assertIn("csrf_token: token ? token.value : '', feed: tab,", feeds)
        self.assertNotIn('searchParams', feeds)
        self.assertIn("options.method = 'GET';", places)
        self.assertIn('url.searchParams.set(name, asks[name]);', places)

    def test_a_heart_and_see_all_fall_back_to_the_page(self):
        """Maintenance task 96: a heart is sent with the form token of the page's own form, and as the button has it; whatever is no answer
        sends the form, and follows the link."""
        code = feed_code()
        heart, every = function(code, 'pressHeart'), function(code, 'seeAll')
        self.assertIn('button.form.querySelector(\'input[name="csrf_token"]\')', heart)
        self.assertIn('new URLSearchParams({ csrf_token: token.value, press: button.value })', heart)
        self.assertIn("button.setAttribute('data-rz-plain', '');", heart)
        self.assertIn('button.click();', heart)
        self.assertIn('if (link.href) { window.location.href = link.href; return; }', every)
        # In the feed it is a button: its form is sent (maintenance task 97).
        self.assertRegex(every, r"link\.setAttribute\('data-rz-plain', ''\);\s*link\.click\(\);")
        self.assertIn("if (link && !link.hasAttribute('data-rz-plain') && !e.ctrlKey", code)
        for asks, checks in ((heart, "if (!answer || typeof answer.liked !== 'boolean' || typeof answer.likes !== 'number') { failed(); return; }"), (every, "if (!answer || typeof answer.html !== 'string') { failed(); return; }")):
            self.assertIn('.then(feedAnswer)', asks)
            self.assertIn(checks, asks)
            self.assertIn('}, failed);', asks)
        self.assertIn("if (heart && !heart.hasAttribute('data-rz-plain') && pressHeart(heart, address)) { e.preventDefault(); return; }", code)

    def test_a_post_the_player_is_busy_with_is_left_alone(self):
        code = feed_code()
        self.assertIn("details.rz-post-reply[open], details.rz-post-more[open], [data-rz-sending]", function(code, 'busyPost'))
        renew = function(code, 'renewAll')
        self.assertLess(renew.index('if (busyPost(item)) { return; }'), renew.index('list.removeChild(item)'))
        self.assertLess(renew.index('if (busyPost(item)) { return; }'), renew.index('renewPost(item, post.html)'))
        self.assertIn('if (!busyPost(shown[last])) { list.removeChild(shown[last]); }', function(code, 'add'))

    def test_an_open_menu_closes_beside_it_and_at_escape(self):
        code = feed_code()
        self.assertIn("closeMenus(closest(e.target, 'details.rz-post-more'));", code)
        keys = code[code.index("document.addEventListener('keydown', function (e) {"):]
        self.assertIn("if (e.key !== 'Escape') { return; }", keys)
        self.assertIn('closeMenus(null);', keys)
        self.assertIn("open.querySelector('summary').focus();", keys)

    def test_innerhtml_is_written_only_from_a_200_json_answer(self):
        code = feed_code()
        # A new post's markup, and what parsed() is given: what stands under a post now, and "See All"'s answer.
        self.assertEqual(['holder.innerHTML = html;', 'item.innerHTML = row.html;'], re.findall(r'[\w.]+\.innerHTML\s*=[^;]*;', code))
        self.assertEqual(['html', 'html'], re.findall(r'parsed\((\w+)\)', code))
        self.assertEqual(['item, html', 'item, post.html', 'item, answer.html'], re.findall(r'renewPost\(([^)]*)\)', code))
        self.assertNotRegex(code, r'insertAdjacentHTML|outerHTML|document\.write')
        add = function(code, 'add')
        self.assertIn('var row = rows[i];', add)
        self.assertIn("typeof row.html !== 'string'", add)
        self.assertIn("FEED_CLASS.test(row['class'])", add)
        self.assertIn('item.className = row[\'class\'];', add)
        answered = function(code, 'answered')
        # The only call of add() is with a 200 JSON answer's rows, after the status and type checks.
        self.assertEqual(1, code.count('add(answer.rows)'))
        checks = function(code, 'feedAnswer')
        self.assertIn("if (response.type === 'opaqueredirect' || response.status !== 200 || !/^application\\/json\\b/.test(type)) { return null; }", checks)
        self.assertLess(checks.index('return null;'), checks.index('return response.json();'))
        self.assertEqual(1, code.count('.json()'))
        self.assertLess(answered.index('if (!body) { ended(); return; }'), answered.index('body.then('))
        self.assertLess(answered.index('body.then('), answered.index('add(answer.rows)'))
        for part in ('rows', 'posts', 'gone'):
            self.assertIn(f'!Array.isArray(answer.{part})', answered)
        self.assertIn("var FEED_CLASS = /^rz-comment(?: rz-comment-(?:game|own))? rz-post$/;", code)

    def test_it_waits_retry_after_and_stops_on_anything_else(self):
        code = feed_code()
        answered = function(code, 'answered')
        limited = answered[answered.index('if (response.status === 429) {'):answered.index('var body =')]
        self.assertIn("response.headers.get('Retry-After')", limited)
        self.assertIn('later(Math.max(wait, 1) * 1000);', limited)
        self.assertIn('} else { ended(); }', limited)
        self.assertIn("{ ended(); return; }", answered[answered.index('var body ='):answered.index('body.then(')])
        self.assertIn("typeof answer.more !== 'boolean') { ended(); return; }", answered)
        self.assertIn('}, ended);', answered, 'an answer that is not JSON stops it')
        ask = function(code, 'ask')
        self.assertIn('function () { busy = false; ended(); }', ask, 'a network error stops it')
        self.assertIn('if (Date.now() - lastActivity > FEED_IDLE) { ended(); return; }', ask)
        # Each of these says so, over the posts, with Refresh (maintenance task 97); only "New messages are waiting." stops it in its own words.
        self.assertEqual(2, code.count(' stop();'))
        ended = function(code, 'ended')
        self.assertIn('stop();', ended)
        self.assertIn("var words = list.getAttribute('data-rz-feed-stopped');", ended)
        self.assertIn("say(words, list).setAttribute('role', 'status');", ended)
        self.assertIn('var FEED_IDLE = 15 * 60 * 1000;', code)
        self.assertIn('var FEED_EVERY = 15000;', code)
        self.assertIn("['keydown', 'click', 'touchstart'].forEach(", code)
        self.assertIn('if (answer.more) { line(); times(answer.now); waiting(); return; }', answered)
        waiting = function(code, 'waiting')
        self.assertIn('stop();', waiting)
        self.assertIn("say('New messages are waiting.', list.nextSibling);", waiting)
        # The list has its own Refresh, address and word: the page's is for a browser without scripts (maintenance task 96).
        say = function(code, 'say')
        self.assertIn("line.appendChild(document.createTextNode(words + ' '));", say)
        self.assertIn("var refresh = list.getAttribute('data-rz-feed-refresh');", say)
        self.assertIn('link.href = refresh;', say)
        self.assertIn("link.textContent = list.getAttribute('data-rz-feed-refresh-word');", say)

    def test_the_list_keeps_its_size_in_posts(self):
        """A new one on top, the oldest off the other end; the line between new and old is no post, and goes once it parts nothing."""
        add = function(feed_code(), 'add')
        self.assertIn("return item.classList.contains('rz-post');", function(feed_code(), 'isPost'))
        self.assertIn('filter.call(list.children, isPost)', function(feed_code(), 'posts'))
        self.assertIn('list.insertBefore(item, list.firstChild);', add)
        self.assertIn('for (var last = shown.length - 1; last >= limit; last--)', add)
        self.assertIn('if (since && (!since.nextElementSibling || !since.previousElementSibling)) { list.removeChild(since); }', function(feed_code(), 'line'))
        self.assertNotIn('list.children.length', add)
        self.assertNotIn('firstElementChild', add)

    def test_every_age_goes_by_the_servers_time_into_the_text_that_is_there(self):
        code = feed_code()
        times, ago = function(code, 'times'), function(code, 'ago')
        # Only for a player who reads Relative Time, and only with a time in the answer.
        self.assertIn("if (!list.hasAttribute('data-rz-ago-now') || typeof now !== 'number') { return; }", times)
        self.assertIn("Date.parse(time.getAttribute('datetime')) / 1000", times)
        self.assertIn('ago(now - then, word)', times)
        self.assertNotRegex(times + ago, r'Date\.now|new Date|getTime')
        # The text node's own value: a live region that announces additions has nothing to say.
        self.assertIn('text.nodeValue = says;', times)
        self.assertNotRegex(times, r'textContent|innerHTML|innerText|appendChild|replace')
        # The rule of resurrection_ago(), with the page's words; no word of its own.
        for part in ("if (seconds < 60) { return word('now'); }", "if (seconds < 3600) { return Math.floor(seconds / 60) + word('m'); }",
                     "if (seconds < 86400) { return Math.floor(seconds / 3600) + word('h'); }", "return Math.floor(seconds / 86400) + word('d');"):
            self.assertIn(part, ago)
        self.assertIn("list.getAttribute('data-rz-ago-' + name)", code)
        self.assertNotIn('just now', code)
        # After every answer: the rows it brought too, and before "New messages are waiting.".
        answered = function(code, 'answered')
        self.assertEqual(2, answered.count('times(answer.now);'))
        self.assertLess(answered.index('add(answer.rows);'), answered.rindex('times(answer.now);'))

    def test_the_preview_has_the_words_in_the_text_color(self):
        """The words a player types stand in the preview as they will in the row (maintenance task 55); its name, its verb, its
        quotes and a game master's line are as they were, and mail's, which has no talk line, never comes here."""
        text = SCRIPT.read_text()
        preview = function(text, 'preview')
        talk = preview[preview.index("if (data('talk') === '1') {"):preview.index("if (data('chars') === '1') {")]
        self.assertEqual(4, talk.count("<span class='rz-preview-words'>"))
        self.assertEqual(4, preview.count('rz-preview-words'))
        self.assertNotIn('colLtCyan', preview)
        self.assertIn("out = \"<span class='colLtWhite'>\";", talk, "a game master's line")
        self.assertIn("var out = \"<span class='colLtWhite'>\" + data('start') + ' ';", preview)
        self.assertEqual(2, talk.count("<span class='colDkCyan'>"))

    def test_it_asks_only_while_the_tab_is_visible(self):
        code = feed_code()
        self.assertIn('if (stopped || busy || document.hidden) { return; }', function(code, 'ask'))
        self.assertIn("document.addEventListener('visibilitychange', function () {", code)
        self.assertIn('if (!document.hidden && !busy) { ask(); }', code)
        self.assertIn("list.setAttribute('aria-live', 'polite');", code)
        self.assertIn("list.setAttribute('aria-relevant', 'additions');", code)

    def test_no_inline_handler_eval_or_function(self):
        text = SCRIPT.read_text()
        self.assertNotRegex(text, r'\beval\s*\(|new\s+Function\b|\bFunction\s*\(|set(?:Timeout|Interval)\s*\(\s*[\'"`]')
        code = feed_code()
        self.assertNotRegex(code, r"setAttribute\(\s*'(?:on|style)|\.on[a-z]+\s*=|\.style\b|javascript:")

    def test_the_list_of_players_asks_by_a_post_once_the_keys_rest(self):
        """Maintenance task 100: where a box says so, its own address, by a POST with the form token, 200 ms after the last key; a late answer does nothing, and any other than a 200's JSON is none."""
        code = names_code()
        header = re.sub(r'\s+', ' ', SCRIPT.read_text().split('*/', 1)[0])
        for words in ('data-rz-names="chatfeed.php"', 'so that no address names a player', 'an answer that comes late is thrown away', 'The markup of its rows is the answer\'s.', 'a name is typed whole'):
            self.assertIn(words, header)
        self.assertEqual(1, code.count('window.fetch('))
        ask = function(code, 'namesAsk')
        self.assertIn("var address = feedAddress(field, 'data-rz-names');", ask)
        self.assertIn("window.fetch(address.href, { method: 'POST', credentials: 'include', redirect: 'manual', cache: 'no-store',", ask)
        self.assertIn('new URLSearchParams({ csrf_token: token.value, names: word.typed })', ask)
        self.assertIn('if (!word || !address || !token) { namesClose(); return; }', ask)
        self.assertLess(ask.index('var mine = ++names.asked;'), ask.index('if (mine !== names.asked) { return; }'))
        self.assertIn('.then(feedAnswer).then(answered, function () { answered(null); });', ask)
        self.assertIn('if (!found.length || document.activeElement !== field || !nameAt(field)) { namesClose(); return; }', ask)
        self.assertIn('var NAMES_WAIT = 200;', code)
        typed = function(code, 'namesTyped')
        self.assertLess(typed.index('names.asked++;'), typed.index('names.timer = setTimeout('))
        self.assertIn('}, NAMES_WAIT);', typed)
        self.assertIn('names.asked++;', function(code, 'namesClose'))
        # Its one innerHTML is a row of a 200's JSON.
        self.assertEqual(['row.innerHTML = one.html;'], re.findall(r'\S+\.innerHTML = [^;]*;', code))
        # A combobox with a listbox: what it controls, which one is chosen, and how many there are.
        for words in ("'role', 'combobox'", "'aria-expanded', 'false'", "'aria-controls', list.id", "'aria-activedescendant', row.id", "'role', 'listbox'", "'role', 'option'", "'aria-selected', String(one === row)", "said.setAttribute('role', 'status')"):
            self.assertIn(words, code)
        # The letters are the server's (RESURRECTION_NAME and RESURRECTION_TALK_COLORS, lib/post_names.php), and a browser that can't read them has no list, and the rest of this file.
        server = (ROOT / 'lib' / 'post_names.php').read_text()
        self.assertIn(r"const RESURRECTION_NAME = '[\p{L}\p{Nd}][\p{L}\p{M}\p{Nd}]*';", server)
        self.assertIn(r"'@([\\p{L}\\p{Nd}]' + LETTER + '*)$', 'u'", code)
        self.assertIn(r"var LETTER = '[\\p{L}\\p{M}\\p{Nd}]';", code)
        colors = re.search(r"const RESURRECTION_TALK_COLORS = '([^']*)';", server)[1]
        self.assertIn(f'COLOR_LAST = /`[{colors}]$/', code)
        self.assertNotRegex(re.sub(r'(?m)^\s*//.*$', '', code), r'/[^/\n]*\\p\{[^/\n]*/u')
        self.assertIn('catch (err) { /* no list in this browser */ }', code)


if __name__ == '__main__':
    unittest.main()
