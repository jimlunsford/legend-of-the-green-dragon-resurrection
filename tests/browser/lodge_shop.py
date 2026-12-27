#!/usr/bin/env python3
"""The lodge's shop in a browser (maintenance tasks 87 and 87b; docs/UI-DESIGN-SPEC.md, "The lodge inside", "A name to write",
"Colors in your name" and "A room for the night").

- The lodge inside with points, too few, bare hands, all named, and names of thirty wide letters; a name to write for each of the
  three, wrong, shown and changed; colors for all of a name and for each letter, of names of five to twenty-five wide letters,
  with no room and too few points; each purchase; the room with paid nights; the Points page, the door, a named weapon in the
  shop, a named mount in the stables; the staff's page and its question, at twelve sizes: nothing scrolls sideways, nothing
  cut, no word broken, every target on a phone 44px or more, text 4.5:1 or better, and no message in the console, the Content
  Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The box and the button as two forms, the talk under an answer, a double tap, and the presses with scripts off.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say is in tests/tooling/test_lodge_shop_http.py. It needs what tests/browser/tap_targets.py needs
and uses its harness (tests/browser/lodge-shop.js looks).

    python3 tests/browser/lodge_shop.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'lodge-shop.js'
# The drawings' player, account 4, beside the crawl's three, and one who talks in the lodge. crawl-set.php, in the temporary copy
# alone, lets lodge-shop.js change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'comment_post_limit'=>0] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
$ids = [];
foreach (['CrawlRowan','CrawlHespera'] as $login) $ids[] = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
if ($ids !== [4,5]) { fwrite(STDERR, 'unexpected account ids ' . json_encode($ids) . "\n"); exit(1); }
foreach ([4=>'Yeoman Rowan',5=>'Baroness Hespera'] as $id=>$name) {
  db_query("UPDATE accounts SET name=?,race='Human',specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=?", true, [$name,$day,$now,$now,$id]);
}
db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('hunterlodge',5,'The good chairs are taken.',?)", true, [$now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-lodge-shop.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_LODGE_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
