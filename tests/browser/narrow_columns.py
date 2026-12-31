#!/usr/bin/env python3
"""Choose Your Race and the character panel in a browser, at the widths where they are narrowest (maintenance task 89b;
docs/UI-DESIGN-SPEC.md, "Choose Your Race" and "Character panel").

- Choose Your Race at 320, 390, 601, 690, 901, 975 and 1280: nothing scrolls sideways, nothing is cut and no word is broken,
  "defense" among them; between 601 and 690 and between 901 and 975 its cards are the narrow ones.
- The character panel with a companion whose name is one word of 50 letters, at the same widths: its hit points stand on one
  line whole inside the panel, the name breaks where the panel is narrower than it, and nothing scrolls sideways.
- Nothing is in the console, the Content Security Policy's messages among them.

The fighters' cards at those widths are tests/browser/fight_page.py's.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/narrow-columns.js
looks).

    python3 tests/browser/narrow_columns.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'narrow-columns.js'
# Account 4 has no race yet, and account 5 has the companion.
SEED = r"""
foreach (['villagechance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
foreach (['CrawlNew', 'CrawlFriend'] as $n => $login) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  if ($id !== 4 + $n) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
}
db_query("UPDATE accounts SET lastnewday=?,lasthit=?,laston=? WHERE acctid=5", true, [$day, $now, $now]);
$name = 'Abcdefghijklmnopqrstuvwxyzabcdefghijklmnopqrstuvwx';
db_query("UPDATE accounts SET race='Human',specialty='MP',level=8,hitpoints=73,maxhitpoints=96,alive=1,location='Degolburg',dragonpoints='a:0:{}',bufflist='a:0:{}',companions=? WHERE acctid=5", true,
  [serialize([$name => ['name'=>$name,'hitpoints'=>172,'maxhitpoints'=>180,'attack'=>5,'defense'=>5,'abilities'=>['fight'=>1],'dyingtext'=>'','cannotdie'=>false,'cannotbehealed'=>false,'ignorelimit'=>false,'used'=>false]])]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-narrow-columns.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_NARROW_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 15 else 0)


if __name__ == '__main__':
    main()
