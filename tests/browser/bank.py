#!/usr/bin/env python3
"""The bank and Dag in a browser (maintenance task 59; docs/UI-DESIGN-SPEC.md, "The bank" and "Dag").

- The bank, in debt, after a press and after one that could not be made; Send Gold, who gets it with one row and several;
  the loan; Dag with nobody, one and several wanted, his question and his answer, at twelve sizes: nothing scrolls
  sideways, nothing cut, no word broken, every target on a phone 44px or more, text 4.5:1 or better, and no message in the
  console, the Content Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_bank_pages_http.py. It needs what tests/browser/tap_targets.py
needs and uses its harness (tests/browser/bank.js looks).

    python3 tests/browser/bank.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'bank.js'
# One player, account 4, beside the crawl's administrator, with the drawings' state: 1,457 gold on him and 3,741 in the
# bank, level 8. Corwin, Coswin and Maren are the others the drawings show. Gold transfers are switched on and Dag's module
# active. crawl-set.php, in the temporary copy alone, lets bank.js change what a case needs.
SEED = r"""
foreach (['allowgoldtransfer'=>1,'innchance'=>0,'villagechance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
db_query("UPDATE modules SET active=1 WHERE modulename='dag'");
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'crawlrowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET name='Yeoman Rowan',title='Yeoman',race='Human',specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,"
  . "weapon='Broadsword',weapondmg=8,armor='Chain Mail',armordef=8,gold=1457,goldinbank=3741,gems=6,turns=60,location='Degolburg',lastnewday=?,lasthit=?,laston=?,"
  . "restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", true, [$day, $now, $now]);
foreach ([['Corwin', 'Yeoman Corwin', 'Elf', 9, 0], ['Coswin', 'Farmboy Coswin', 'Troll', 3, 0], ['Maren', 'Page Maren', 'Elf', 12, 1]] as [$login, $name, $race, $level, $in]) {
  $other = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  db_query("UPDATE accounts SET name=?,race=?,level=?,age=20,experience=5000,alive=1,location='Degolburg',loggedin=?,laston=? WHERE acctid=?", true, [$name, $race, $level, $in, $in ? $now : '2026-01-01 00:00:00', $other]);
}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-bank.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_BANK_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 30 else 0)


if __name__ == '__main__':
    main()
