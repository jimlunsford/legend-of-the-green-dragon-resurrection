#!/usr/bin/env python3
"""A player's page and Edit Your Page in a browser (maintenance task 98; docs/UI-DESIGN-SPEC.md, "A player's page" and "Edit Your Page").

- Another's page, one's own, its Honors and Edit Your Page at 320, 390, 768 and 1366 wide: what stands over what, nothing wider than the page, every target of 44px on the
  phones, and no message in the console.
- The page's dots and a post's opened with Enter, gone through with Tab and closed with Escape; the portraits and the banners picked with the arrow keys, one that isn't
  earned passed over; "Show All" opened with the keyboard.
- A heart and "See All" in place; a pin; a post that another player makes meanwhile, which does not come in by itself; a refused save, which opens at the first fault with
  everything kept; the pictures loaded as they come into view.
- The same without scripts.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's evidence doc. What the pages say is in
tests/tooling/test_players_page_http.py. It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/player-page.js looks). With RZ_SHOTS, a folder,
it leaves a picture of each page there.

    python3 tests/browser/player_page.py [--tree DIR] [--out FILE] [--parts 320,390,768,1366,keys,bare]

Each part can run alone, on a database of its own, so they can run at the same time.

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import feed  # noqa: E402
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'player-page.js'
# The feed's players, with what they put on their pages: Rowan (4), who looks, and Hespera (8), whose page is looked at; Maren (5) owns sixty portraits.
SEED = feed.SEED + r"""
db_query("UPDATE modules SET active=1 WHERE modulename='gallery'");
db_query('INSERT INTO account_pages (acctid,motto,link1,banner,pinned,changed) VALUES (4,?,?,?,?,NOW())', true, ['Ask me about the Haberdashery.', 'https://rowan.example/journal', 'gardens', $b[0]]);
db_query('INSERT INTO account_pages (acctid,motto,link1,link2,banner,pinned,changed) VALUES (8,?,?,?,?,?,NOW())', true, ['Nine down. One to go.', 'https://hespera.example', 'https://hespera.example/chairs', 'dragon', $a[0]]);
db_query('UPDATE accounts SET bio=?,clanrank=20,dragonkills=0,dragonpoints=? WHERE acctid=4', true, ["I keep the forest road clear. New here? Find me in the village and I'll show you the way to the healer.", 'a:0:{}']);
db_query('UPDATE accounts SET bio=?,level=14,dragonkills=9,dragonpoints=? WHERE acctid=8', true, ['I hunt dragons and collect good chairs. The one by the fire at the Lodge is mine.', serialize(array_fill(0, 9, 'ff'))]);
foreach (range(10, 69) as $n) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,5,'1'),('gallery',?,5,'1')", true, ["u:c:$n", "o:c:$n"]);
foreach ([['%s has defeated his master, Gerrard, to advance to level 8!', 0], ['%s won 600 gold from Cedrik at dice.', 1]] as [$words, $days]) db_query('INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,?,8,?,?)', true, [$words, date('Y-m-d', time() - $days * 86400), serialize(['Baroness Hespera']), 'news']);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--parts', default='')
    args = parser.parse_args()
    os.environ['RZ_PARTS'] = args.parts
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-player-page.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or (not args.parts and len(steps) < 90) or not steps else 0)


if __name__ == '__main__':
    main()
