#!/usr/bin/env python3
"""A player's portrait and name as the way to their own page, and the way back in gold, in a browser (maintenance task 94;
docs/UI-DESIGN-SPEC.md, "Your own page" and "The way out").

At 320, 390, 800 and 1366 wide, which show the phone's header, the strip and the character panel:
- from the village, the bank, the inn, the forest, the gallery, the feed and the Shades, the name and the portrait are pressed and
  the way back is pressed, and the page that was left is there again;
- the name keeps its colors and is underlined on hover and focus, the portrait is not in the tab order, and on a phone every
  such link is 44px high or more;
- the way back beside a title has the main button's colors, on a staff page and a paper too;
- nothing is too wide and no title is cut, on the village, the bank, the inn, a staff page, Mail and one's own page.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages hold is in tests/tooling/test_own_page_http.py. It needs what tests/browser/tap_targets.py needs
and uses its harness (tests/browser/own-page.js looks).

    python3 tests/browser/own_page.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of the pages it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'own-page.js'
# The crawl's player (account 2) and its dead one (account 3), with a long name in colors, and gold in the bank.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>100,'automaster'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
db_query("UPDATE accounts SET name=?,location='Degolburg',goldinbank=1200 WHERE acctid IN (2,3)", true, ['`4Yeoman `&Rowanberry`0']);
db_query("UPDATE modules SET active=1 WHERE modulename='gallery'");
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-own-page.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_OWN_PAGE_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 150 else 0)


if __name__ == '__main__':
    main()
