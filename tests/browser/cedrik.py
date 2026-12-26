#!/usr/bin/env python3
"""A bribe and what it buys, Violet, Seth and their chats in a browser (maintenance task 61; docs/UI-DESIGN-SPEC.md, "A
bribe" and the entries after it).

- A bribe's page with plenty and with too little, and after each ending; who's upstairs with nobody and with several; the
  colors before and after a try; a new specialty and its answer; her page and his, after a yes, after a no, a second visit and
  married; both chats and an answer; the elixirs with both questions open: at twelve sizes nothing scrolls sideways, nothing
  is cut, no word is broken, every target on a phone is 44px or more, text is 4.5:1 or better, and nothing is in the console,
  the Content Security Policy's messages among them.
- The elixirs' button stays where it was pressed when its question opens; the keys 1 to 6.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_cedrik_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/cedrik.js looks).

    python3 tests/browser/cedrik.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import inn  # noqa: E402
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'cedrik.js'
# The inn's player (tests/browser/inn.py), with the drawings' state, and three asleep: one upstairs, two in the fields.
SEED = inn.SEED + r"""
foreach (['LOGINTIMEOUT'=>900,'pvpimmunity'=>5] as $k=>$v) savesetting($k, (string)$v);
db_query("UPDATE modules SET active=1 WHERE modulename IN ('specialtydarkarts','specialtymysticpower','specialtythiefskills')");
foreach ([['Brienne','Dwarf',10,"The Boar's Head Inn"],['Maren','Elf',8,'Degolburg'],['Corwin','Human',9,'Degolburg']] as [$n,$r,$l,$where]) {
  $i = resurrection_create_account('Crawl'.$n, 'Synthetic crawl player password', 'crawl'.strtolower($n).'@example.invalid');
  db_query("UPDATE accounts SET name=?,race=?,level=?,alive=1,age=20,hitpoints=50,maxhitpoints=50,loggedin=0,laston='2020-01-01 00:00:00',location=?,experience=3000 WHERE acctid=?", true, ['Yeoman '.$n,$r,$l,$where,$i]);
}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-cedrik.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_CEDRIK_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 50 else 0)


if __name__ == '__main__':
    main()
