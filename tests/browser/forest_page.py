#!/usr/bin/env python3
"""The forest's page, a win, a loss and a flight in a browser (maintenance task 53; docs/UI-DESIGN-SPEC.md, "The forest's page"
and "A win, a loss and a flight").

- L, S, T, * and G press the searches' own buttons: one POST each, with that search's type and its own token. H and R follow
  their links, V too. After a win they do the same; after a loss L leads to the Land of the Shades and D to the news.
- A double click, or a second search, while the next page loads sends one form.
- The first screen, against one foe of the player's own level: at 390 x 844 the three searches stand above the two links, which
  stand over the tabs, and after a loss the gold button shows; at 1280 x 650 Look for Something to Kill is whole.
- The player's card after a loss looks as a fallen foe's does, and not after a win; the game's own lines of a fight begun, of a
  flight that fails and of a loss show in the text color (maintenance task 83).
- Nothing scrolls sideways, every button and link is 44px or more on a phone, no Content Security Policy message, and with
  scripts off every button still works.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_forest_page_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/forest-page.js presses).

    python3 tests/browser/forest_page.py [--tree DIR] [--out FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'forest-page.js'
# The crawl's three accounts: 1 can seek the Green Dragon and search suicidally; 2 is about to win over an Ettin Warrior of its
# own level, that has done some damage; 3 is about to lose to one, with gold and experience.
SEED = r"""
foreach (['forestchance'=>0,'suicide'=>1,'suicidedk'=>3,'multifightdk'=>10,'forestgemchance'=>1000000,'dropmingold'=>1] as $k=>$v) savesetting($k, (string)$v);
db_query("UPDATE accounts SET level=15,dragonkills=3,dragonpoints=?,seendragon=0,hitpoints=500,maxhitpoints=500 WHERE acctid=1", true, [serialize(['at','at','at'])]);
$row = db_query("SELECT * FROM creatures WHERE creatureid=304")[0];
foreach ($row as $k=>$v) if ($v === null) unset($row[$k]); elseif (ctype_digit((string)$v)) $row[$k] = (int)$v;
$fight = static fn (int $health, int $attack, int $defense): string => serialize(['enemies'=>[array_merge($row, ['creaturehealth'=>$health,'creaturemaxhealth'=>84,'creatureattack'=>$attack,
  'creaturedefense'=>$defense,'playerstarthp'=>96,'diddamage'=>1,'dead'=>false,'istarget'=>true])],'options'=>['type'=>'forest','maxattacks'=>4,'didsurprise'=>1,'encounter'=>str_repeat('ab',16)]]);
db_query("UPDATE accounts SET level=8,experience=4980,hitpoints=73,maxhitpoints=96,attack=40,defense=40,turns=59,badguy=? WHERE acctid=2", true, [$fight(1, 1, 1)]);
db_query("UPDATE accounts SET level=8,experience=7000,gold=1457,alive=1,hitpoints=1,maxhitpoints=96,attack=1,defense=1,turns=9,badguy=? WHERE acctid=3", true, [$fight(84, 300, 300)]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-forest-page.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
