#!/usr/bin/env python3
"""Events in the forest and on the road, the outhouses, Audrey in the village and Seth's song in a browser (maintenance task 64;
docs/UI-DESIGN-SPEC.md, "An event's page" and the parts after it).

- Each event's page; gold and a gem; the ends of each: the fairy's gift and her red dust, Foilwench's parchment, the stream's
  six, the mine's seven, Audrey's four; gold and the stream on the road; the outhouses with the gold and without, inside and
  after; Audrey in the village, petted, broke and played; a song that gives, one that takes, one that does nothing and none
  left; the inn's menu and the village's map with their presses: at twelve sizes nothing scrolls sideways, nothing is cut, no
  word is broken, every target on a phone is 44px or more, text is 4.5:1 or better, and nothing is in the console, the
  Content Security Policy's messages among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The menu's press by its key, by its row, and on a phone's Go tab.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_event_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/events.js looks).

    python3 tests/browser/events.py [--tree DIR] [--out FILE] [--pictures DIR] [--only PATTERN]

--pictures keeps a picture of every page it looks at. --only looks at the pages whose names in events.js match, for a quick look
or for several at once; the whole check has no --only. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'events.js'
# One player, account 4, beside the crawl's administrator, with the drawings' state: a level 8 Human of the Mystical Powers with 60
# turns, 1,457 gold and 5 gems. A module of the check's holds the dice and picks the event that is met; crawl-set.php, in the
# temporary copy alone, lets events.js change what a case needs.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>100,'pvp'=>1,'automaster'=>0,'LOGINTIMEOUT'=>86400,'crawl_seed'=>1,'crawl_met'=>''] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawlevents.php', '<?php
function crawlevents_getmoduleinfo(){ return ["name"=>"Crawl","version"=>"1","author"=>"Tests","category"=>"Tests"]; }
function crawlevents_dohook($hook, $args){
  if ($hook === "everyhit") { mt_srand((int)getsetting("crawl_seed", 1)); return $args; }
  $met = (string)getsetting("crawl_met", "");
  return $met === "" ? $args : [["modulename"=>$met, "rawchance"=>100, "normchance"=>100]];
}');
db_query("INSERT INTO modules (modulename,active,version) VALUES ('crawlevents',1,'1')");
foreach (['everyhit', 'collect-events'] as $hook) db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawlevents',?,'crawlevents_dohook',100,'')", true, [$hook]);
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'crawlrowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET lastnewday=?,lasthit=?,laston=?,allowednavs='a:0:{}',restorepage='village.php',location='Degolburg' WHERE acctid=4", true, [$day, $now, $now]);
foreach ([['crazyaudrey','villagepercent','100'],['cities','travelspecialchance','100'],['cities','safechance','100'],['cities','dangerchance','100'],['goldmine','percentgoldloss','20'],['goldmine','percentgemloss','40']] as $row) db_query('REPLACE INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, $row);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    parser.add_argument('--only', default='')
    args = parser.parse_args()
    os.environ['RZ_EVENTS_ONLY'] = args.only
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-events.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_EVENTS_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < (1 if args.only else 120) else 0)


if __name__ == '__main__':
    main()
