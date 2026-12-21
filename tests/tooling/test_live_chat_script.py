"""The chat feed's script (maintenance task 37; assets/ui/behaviors.js, docs/UI-DESIGN-SPEC.md, "Commentary").

Read as source: the feed asks only the address a chat's list names in data-rz-feed (chatfeed.php on the page's own
origin, credentials included, redirects not followed), writes innerHTML only from a 200 JSON answer's rows, waits a
429's Retry-After, stops on any other answer, a network error or 15 minutes without a key press, click or touch, asks
every 15 seconds only while the tab is visible, announces the rows politely, and has no inline handler, eval or
Function. The page's half (the attributes, the grant) is LiveChatFeedTest's; CI has no browser, so the script's run in
one is a local check (docs/history/maintenance/MAINT37-20261221.md).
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
        for words in ('data-rz-feed="chatfeed.php?section=..."', 'data-rz-feed-after', 'data-rz-feed-limit', 'every 15', 'New messages are waiting.',
                      'Retry-After', '15 minutes without a key press, click or touch', 'innerHTML'):
            self.assertIn(words, header)
        self.assertIn("each('ul.rz-comments[data-rz-feed]', startFeed);", SCRIPT.read_text())

    def test_it_asks_only_the_lists_own_feed_address(self):
        text, code = SCRIPT.read_text(), feed_code()
        self.assertEqual(1, text.count('fetch('), 'one request in the whole file, the feed\'s')
        self.assertEqual(1, code.count('window.fetch(url.href, '))
        address = function(code, 'feedAddress')
        self.assertIn("list.getAttribute('data-rz-feed')", address)
        self.assertIn('url.origin !== window.location.origin', address)
        self.assertIn(r"!/\/chatfeed\.php$/.test(url.pathname)", address)
        self.assertIn('return null;', address)
        start = function(code, 'startFeed')
        self.assertIn('var address = feedAddress(list);', start)
        self.assertIn('if (!address ||', start)
        ask = function(code, 'ask')
        self.assertIn('var url = new URL(address.href);', ask)
        self.assertIn("url.searchParams.set('after', String(after));", ask)
        for option in ("method: 'GET'", "credentials: 'include'", "redirect: 'manual'", "cache: 'no-store'"):
            self.assertIn(option, ask)

    def test_innerhtml_is_written_only_from_a_200_json_answer(self):
        code = feed_code()
        self.assertEqual(['item.innerHTML = row.html;'], re.findall(r'[\w.]+\.innerHTML\s*=[^;]*;', code))
        self.assertNotRegex(code, r'insertAdjacentHTML|outerHTML|document\.write')
        add = function(code, 'add')
        self.assertIn('var row = rows[i];', add)
        self.assertIn("typeof row.html !== 'string'", add)
        self.assertIn("FEED_CLASS.test(row['class'])", add)
        self.assertIn('item.className = row[\'class\'];', add)
        answered = function(code, 'answered')
        # The only call of add() is with a 200 JSON answer's rows, after the status and type checks.
        self.assertEqual(1, code.count('add(answer.rows)'))
        checks = answered.index("response.type === 'opaqueredirect' || response.status !== 200 || !/^application\\/json\\b/.test(type)")
        self.assertLess(checks, answered.index('response.json().then'))
        self.assertLess(answered.index('response.json().then'), answered.index('add(answer.rows)'))
        self.assertIn('!Array.isArray(answer.rows)', answered)
        self.assertIn("var FEED_CLASS = /^rz-comment(?: rz-comment-(?:game|own))?$/;", code)

    def test_it_waits_retry_after_and_stops_on_anything_else(self):
        code = feed_code()
        answered = function(code, 'answered')
        limited = answered[answered.index('if (response.status === 429) {'):answered.index('var type =')]
        self.assertIn("response.headers.get('Retry-After')", limited)
        self.assertIn('later(Math.max(wait, 1) * 1000);', limited)
        self.assertIn('} else { stop(); }', limited)
        self.assertIn("{ stop(); return; }", answered[answered.index('var type ='):answered.index('response.json().then')])
        self.assertIn('}, stop);', answered, 'an answer that is not JSON stops it')
        ask = function(code, 'ask')
        self.assertIn('function () { busy = false; stop(); }', ask, 'a network error stops it')
        self.assertIn('if (Date.now() - lastActivity > FEED_IDLE) { stop(); return; }', ask)
        self.assertIn('var FEED_IDLE = 15 * 60 * 1000;', code)
        self.assertIn('var FEED_EVERY = 15000;', code)
        self.assertIn("['keydown', 'click', 'touchstart'].forEach(", code)
        self.assertIn('if (answer.more) { waiting(); return; }', answered)
        waiting = function(code, 'waiting')
        self.assertIn('stop();', waiting)
        self.assertIn("document.createTextNode('New messages are waiting. ')", waiting)
        self.assertIn("link.href = refresh.getAttribute('href');", waiting)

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


if __name__ == '__main__':
    unittest.main()
