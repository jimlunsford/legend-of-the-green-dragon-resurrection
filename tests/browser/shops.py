#!/usr/bin/env python3
"""The shops in a browser (maintenance task 58; docs/UI-DESIGN-SPEC.md, "The shops' card and row" and the four pages).

- The weapon shop, Pegasus Armor, the stables and the Mercenary Camp; the folded rows opened; a camp with wounded companions;
  the questions before a sale and a trade; the page after a purchase at each, after a sale, a feeding, a healing; and a
  refused press, at twelve sizes: nothing scrolls sideways, nothing cut, no word broken, every target on a phone 44px or more,
  text 4.5:1 or better, and no message in the console, the Content Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The same pages with scripts off at 390 and 1280, where the fold opens and a purchase goes through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_shop_pages_http.py. It needs what tests/browser/tap_targets.py
needs and uses its harness (tests/browser/shops.js looks).

    python3 tests/browser/shops.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'shops.js'
# One player, account 4, beside the crawl's administrator, with the drawings' state: a Broadsword and Chain Mail at damage and
# defense 8, 4,200 gold, 3,741 in the bank, 6 gems and the installed Pony. crawl-set.php, in the temporary copy alone, lets
# shops.js change what a case needs.
SEED = r"""
foreach (['allowfeed'=>1,'innchance'=>0,'villagechance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'crawlrowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET name='Yeoman Rowan',title='Yeoman',race='Human',specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,hitpoints=73,maxhitpoints=96,experience=5075,attack=16,defense=16,"
  . "weapon='Broadsword',weapondmg=8,weaponvalue=2400,armor='Chain Mail',armordef=8,armorvalue=2400,gold=4200,goldinbank=3741,gems=6,turns=60,hashorse=1,sex=0,location='Degolburg',lastnewday=?,lasthit=?,laston=?,"
  . "restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", true, [$day, $now, $now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-shops.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_SHOPS_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 30 else 0)


if __name__ == '__main__':
    main()
