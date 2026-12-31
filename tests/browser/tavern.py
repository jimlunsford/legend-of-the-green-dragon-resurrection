#!/usr/bin/env python3
"""The Dark Horse Tavern and its games in a browser (maintenance task 65; docs/UI-DESIGN-SPEC.md, "The Dark Horse").

- Outside, the room, left, not gone in and on the road; the old man with his games, with a bet on the table and with a host's
  game; each game before a bet, during, won, lost, tied, refused and with no gold; five sixes rolled, short and used up; the
  barman asked, found, told and broke; the colors; the tables; the ride in: at fourteen sizes nothing scrolls sideways, nothing
  is cut, no word is broken, every target on a phone is 44px or more, text is 4.5:1 or better, and nothing is in the
  console, the Content Security Policy's messages among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The room's way out by its key, and the doors' keys; a press twice before the answer comes, sent once.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_tavern_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/tavern.js looks).

    python3 tests/browser/tavern.py [--tree DIR] [--out FILE] [--pictures DIR] [--only PATTERN]

--pictures keeps a picture of every page it looks at. --only looks at the pages whose names in tavern.js match, for a quick
look; the whole check has no --only. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'tavern.js'
# One player, account 4, beside the crawl's administrator, with the drawings' state: a level 8 Human of the Mystical Powers with 60
# turns, 1,457 gold and 6 gems, on a pony that finds the tavern. Three others to ask the barman about. A module of the check's
# holds the dice, picks the event that is met and adds a host's game; crawl-set.php, in the temporary copy alone, lets
# tavern.js change what a case needs.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>100,'pvp'=>1,'automaster'=>0,'LOGINTIMEOUT'=>86400,'crawl_seed'=>1,'crawl_met'=>'','crawl_host'=>''] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawltavern.php', '<?php
function crawltavern_getmoduleinfo(){ return ["name"=>"Crawl","version"=>"1","author"=>"Tests","category"=>"Tests"]; }
function crawltavern_dohook($hook, $args){
  if ($hook === "everyhit") { mt_srand((int)getsetting("crawl_seed", 1)); return $args; }
  if ($hook === "darkhorsegame") { if (getsetting("crawl_host", "") !== "") { addnav("K?Play Knucklebones", "runmodule.php?module=crawltavern"); } return $args; }
  $met = (string)getsetting("crawl_met", "");
  return $met === "" ? $args : [["modulename"=>$met, "rawchance"=>100, "normchance"=>100]];
}
function crawltavern_run(){ page_header("Knucklebones"); output("The bones."); addnav("Back","forest.php?op=oldman"); page_footer(); }');
db_query("INSERT INTO modules (modulename,active,version) VALUES ('crawltavern',1,'1')");
foreach (['everyhit', 'collect-events', 'darkhorsegame'] as $hook) db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawltavern',?,'crawltavern_dohook',100,'')", true, [$hook]);
db_query("UPDATE modules SET active=1 WHERE modulename='game_fivesix'");
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'crawlrowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET lastnewday=?,lasthit=?,laston=?,allowednavs='a:0:{}',restorepage='village.php',location='Degolburg' WHERE acctid=4", true, [$day, $now, $now]);
foreach ([['CrawlCorwin', 'Yeoman Corwin', 'Elf', 9, 104, 820, 19, 18, 'Halberd', 'Scale Mail'], ['CrawlBrannock', 'Knight Brannock', 'Dwarf', 15, 171, 2210, 33, 31, 'Battle Axe', 'Plate Mail'],
    ['CrawlZoe', 'Squire Zoé', 'Troll', 3, 41, 12, 5, 6, 'Club', 'Leather']] as [$login, $name, $race, $level, $hp, $gold, $atk, $def, $weapon, $armor]) {
  $other = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  db_query("UPDATE accounts SET name=?,race=?,level=?,maxhitpoints=?,gold=?,attack=?,defense=?,weapon=?,armor=?,lasthit=?,laston=? WHERE acctid=?", true, [$name, $race, $level, $hp, $gold, $atk, $def, $weapon, $armor, $now, $now, $other]);
}
db_query("INSERT INTO mounts (mountname,mountcategory,mountactive,mountbuff) VALUES ('Pony','Fixture',1,'a:0:{}')");
$mount = db_insert_id();
db_query("INSERT INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES ('darkhorse','mounts','findtavern',?,'1')", true, [$mount]);
savesetting('crawl_mount', (string)$mount);
foreach ([['cities','travelspecialchance','100'],['cities','safechance','100'],['cities','dangerchance','100'],['game_fivesix','jackpot','1240'],['game_fivesix','dailyuses','10'],
    ['game_fivesix','lastpot5','2210'],['game_fivesix','lastwin5','`4Knight `7Brannock'],['game_fivesix','lastpot4','210'],['game_fivesix','lastwin4','Yeoman Corwin']] as $row) db_query('REPLACE INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, $row);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    parser.add_argument('--only', default='')
    args = parser.parse_args()
    os.environ['RZ_TAVERN_ONLY'] = args.only
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-tavern.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_TAVERN_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < (1 if args.only else 90) else 0)


if __name__ == '__main__':
    main()
