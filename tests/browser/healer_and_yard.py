#!/usr/bin/env python3
"""The healer's page, healed, the training yard, a truant's page, a master beaten and a loss to one in a browser (maintenance
task 54; docs/UI-DESIGN-SPEC.md, "The healer's page", "The training yard" and "A master beaten and a loss to one").

- C and 9 to 1 press the potions' own buttons, M the challenge, F a truant's fight: one POST each, with that button's address
  and token. After a fight F leads to the forest, and M challenges the new master when the player is ready for him.
- A double click, or a second button, while the next page loads sends one form.
- The first screen, at 390 x 844 (above the tabs) and at 1280 x 650: every potion, a healed player's searches, the challenge,
  and the gold button after a win and a loss.
- The menu of a page that opens with a win, or with what the healer did, stands under the story at 900 and below.
- Nothing scrolls sideways, every button and link is 44px or more on a phone, no Content Security Policy message, and with
  scripts off every button still works.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say is in tests/tooling/test_healer_page_http.py and test_training_page_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/healer-and-yard.js presses).

    python3 tests/browser/healer_and_yard.py [--tree DIR] [--out FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'healer-and-yard.js'
# The crawl's three accounts: 1 is hurt, as is a companion of theirs, and has little experience; 2 is sure to beat a master and
# has the experience for two; 3 is a truant, sure to lose.
SEED = r"""
foreach (['forestchance'=>0,'automaster'=>1,'multimaster'=>1] as $k=>$v) savesetting($k, (string)$v);
$pal = ['name'=>'Mortimer teh javelin man','hitpoints'=>140,'maxhitpoints'=>180,'attack'=>5,'defense'=>5,'abilities'=>['fight'=>true,'heal'=>0,'magic'=>0,'defend'=>false],'dyingtext'=>''];
db_query("UPDATE accounts SET level=8,experience=4875,hitpoints=73,maxhitpoints=96,gold=100000,turns=60,companions=? WHERE acctid=1", true, [serialize(['Mortimer'=>$pal])]);
db_query("UPDATE accounts SET level=8,experience=11800,hitpoints=73,maxhitpoints=96,attack=500,defense=500,turns=12 WHERE acctid=2");
db_query("UPDATE accounts SET level=8,experience=99999,alive=1,hitpoints=5,maxhitpoints=96,attack=1,defense=1,turns=9 WHERE acctid=3");
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-healer-and-yard.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 50 else 0)


if __name__ == '__main__':
    main()
