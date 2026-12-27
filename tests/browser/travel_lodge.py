#!/usr/bin/env python3
"""Travel, the gypsy, the lodge and the hats in a browser (maintenance task 66; docs/UI-DESIGN-SPEC.md, "The gypsy", "The
lodge's door and points", "Inviting friends", "The hats" and "Travel").

- The tent with and without the gold, and the trance; the lodge's door, its Points page for a member and for none; inviting
  with nobody and with three; the hats without one, with one, refused, bought, improved, too poor, and the whole list; travel
  from the capital, from Romar, with no free trips, with nothing left, for staff, and on a journey, at twelve sizes: nothing
  scrolls sideways, nothing cut, no word broken, every target on a phone 44px or more, text 4.5:1 or better, and no message
  in the console, the Content Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The presses with scripts off at 390 and 1280.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say is in tests/tooling/test_travel_lodge_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/travel-lodge.js looks).

    python3 tests/browser/travel_lodge.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'travel-lodge.js'
# The drawings' player, account 4, beside the crawl's three; three players who have hats, and three whom Rowan invited. The
# shade's talk has two lines. Multiple Cities and the haberdashery are on, and no road holds a foe. crawl-set.php, in the
# temporary copy alone, lets travel-lodge.js change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'serverurl'=>'https://example.com/'] as $k=>$v) savesetting($k, (string)$v);
db_query("UPDATE modules SET active=1 WHERE modulename IN ('cities','haberdasher')");
foreach (['safechance'=>0,'dangerchance'=>0] as $k=>$v) db_query("INSERT INTO module_settings (modulename,setting,value) VALUES ('cities',?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", true, [$k, (string)$v]);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
$ids = [];
foreach (['CrawlRowan','CrawlGarrick','CrawlHespera','CrawlBrannock','CrawlTamsin','CrawlWystan','CrawlYsolde'] as $login) {
  $ids[] = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
}
if ($ids !== [4,5,6,7,8,9,10]) { fwrite(STDERR, 'unexpected account ids ' . json_encode($ids) . "\n"); exit(1); }
foreach ([4=>['Yeoman Rowan','Human'],5=>['Duke Garrick','Human'],6=>['Baroness Hespera','Human'],7=>['Knight Brannock','Dwarf'],8=>['Farmgirl Tamsin','Human'],
    9=>['Page Wystan','Troll'],10=>['Farmgirl Ysolde','Troll']] as $id=>[$name,$race]) {
  db_query("UPDATE accounts SET name=?,race=?,specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=?", true, [$name,$race,$day,$now,$now,$id]);
}
foreach ([5=>14, 6=>9, 7=>3] as $id=>$size) foreach (['hatsize'=>$size, 'hatgold'=>(int)ceil(1000 * 1.1 ** ($size - 1))] as $k=>$v)
  db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('haberdasher',?,?,?)", true, [$k, $id, (string)$v]);
foreach ([[10,'It is cold down here.'],[9,'You get used to it.']] as [$author,$said])
  db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('shade',?,?,?)", true, [$author,$said,$now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-travel-lodge.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_TRAVEL_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 30 else 0)


if __name__ == '__main__':
    main()
