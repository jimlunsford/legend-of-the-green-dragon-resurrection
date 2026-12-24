#!/usr/bin/env python3
"""The fight page in a browser (maintenance task 52; docs/UI-DESIGN-SPEC.md, "The fight page").

- F, R and 1 press the page's own buttons: one POST each, to that button's address with its own token. Nothing happens with
  Alt, Ctrl or the Command key, or while typing; a key held down presses once, on the page after it too.
- A double tap, or a second button, while the next page loads sends one form. The page the browser's Back gives, and one it
  brings back whole, has buttons that work.
- The first screen, with one foe and a round of two lines: at 390 x 844 the round's lines end above the bar, which stands
  over the tabs; at 1280 x 650 the cards, the bar and the lines all show. At 390 x 470 the bar stands in the page.
- Nothing scrolls sideways, no Content Security Policy message, and with scripts off every button still works.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. The markup and the scripts' rules are in tests/tooling/test_fight_page_http.py and test_ui_battle.py.
It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/fight-page.js presses).

    python3 tests/browser/fight_page.py [--tree DIR] [--out FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'fight-page.js'
# The crawl's player (account 2) in a forest fight with one foe that lasts, with special abilities and automatic fighting.
SEED = r"""
foreach (['autofight'=>1,'autofightfull'=>1] as $k=>$v) savesetting($k, (string)$v);
$foe = db_query("SELECT * FROM creatures WHERE creatureid=304")[0];
$foe = ['creatureid'=>304,'creaturename'=>$foe['creaturename'],'creaturelevel'=>8,'creatureweapon'=>$foe['creatureweapon'],'creaturelose'=>'','creaturewin'=>'','creaturegold'=>1,'creatureexp'=>1,
  'creaturehealth'=>90000,'creaturemaxhealth'=>90000,'creatureattack'=>8,'creaturedefense'=>8,'creatureaiscript'=>'','playerstarthp'=>90000,'diddamage'=>0,'dead'=>false,'istarget'=>true];
db_query("UPDATE accounts SET hitpoints=90000,maxhitpoints=90000,attack=16,defense=16,level=8,badguy=?,companions='a:0:{}',bufflist='a:0:{}' WHERE acctid=2", true,
  [serialize(['enemies'=>[$foe],'options'=>['type'=>'forest','maxattacks'=>4,'didsurprise'=>1,'encounter'=>str_repeat('ab',16)]])]);
foreach ([['skill','9'],['uses','500']] as [$s,$v]) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('specialtymysticpower',?,2,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", true, [$s,$v]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-fight-page.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 20 else 0)


if __name__ == '__main__':
    main()
