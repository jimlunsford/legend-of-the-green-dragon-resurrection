#!/usr/bin/env python3
"""The village in a browser (maintenance task 56; docs/UI-DESIGN-SPEC.md, "The village's map", "In the square" and "Strip").

- The village as a player and as staff, the capital with a home elsewhere, each race's village, after an event, with the talk
  closed, and with the player fight, clans and companions off, at fourteen sizes: nothing scrolls sideways, no Content Security
  Policy message, five, four or three tiles a row, no name cut, every target on a phone 44px or more, text 4.5:1 or better.
- The first screen: the gold button and twelve places over a phone's tabs at 390 x 844, the button and the first row at 1280 x 650.
- Every key pressed goes where its link goes; the Go tab leads to the map and is marked, then Talk.
- The strip under the header from 601 to 900 with six digits on each side of the experience, and to 1151 on a page with a menu:
  nothing runs into anything, nothing is cut.
- The weapons, the camp, the gypsy and the lodge at 390 and 1280, and the village with scripts off.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the page says is in tests/tooling/test_village_page_http.py. It needs what tests/browser/tap_targets.py needs
and uses its harness (tests/browser/village.js looks).

    python3 tests/browser/village.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'village.js'
# Three more accounts, 4 to 6: the player, and two who talk, one of them the newest. A module of the check's closes the talk and has
# an event here when a setting says so, and crawl-set.php, in the temporary copy alone, lets village.js change what a case needs.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'comment_post_limit'=>100,'allowclans'=>1,'enablecompanions'=>1,'pvp'=>1,'automaster'=>0] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawlvillage.php', '<?php
function crawlvillage_getmoduleinfo(){ return ["name"=>"Crawl","version"=>"1","author"=>"Tests","category"=>"Tests"]; }
function crawlvillage_dohook($hook, $args){ if (getsetting("crawl_closes", "0")) $args["block"] = "yes"; return $args; }
function crawlvillage_runevent($type, $link){ output("`^A pedlar sets down his pack, looks you over, and picks it up again.`n"); }');
db_query("INSERT INTO modules (modulename,active,version) VALUES ('crawlvillage',1,'1')");
db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawlvillage','blockcommentarea','crawlvillage_dohook',100,'')");
db_query("INSERT INTO module_event_hooks (event_type,modulename,event_chance) VALUES ('village','crawlvillage','100')");
$ago = static fn (float $minutes): string => date('Y-m-d H:i:s', time() - (int)($minutes * 60));
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (?,?,?,?,?)', true, [1,'Ember of the North','EMBER','','']);
foreach ([['CrawlRowan','Yeoman Rowan','Human',0,0],['CrawlLinnet','Farmgirl Linnet','Elf',0,0],['CrawlAlaric','Farmboy Alaric','Dwarf',1,10]] as $n=>[$login,$name,$race,$clan,$rank]) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login).'@example.invalid');
  if ($id !== $n + 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query('UPDATE accounts SET name=?,race=?,clanid=?,clanrank=?,specialty=?,lastnewday=?,lasthit=?,laston=?,alive=1,hitpoints=73,maxhitpoints=96,level=8,experience=5075,gold=1457,gems=6,turns=60,weapon=?,armor=?,dragonkills=0,restorepage=?,allowednavs=? WHERE acctid=?', true,
    [$name,$race,$clan,$rank,'MP',$day,$now,$ago(60),'Broadsword','Chain Mail','','a:0:{}',$id]);
}
savesetting('newestplayer','6');
db_query("UPDATE modules SET active=1 WHERE modulename='criersboard'");
db_query('DELETE FROM commentary');
foreach (['village','village-Human','village-Elf','village-Dwarf','village-Troll'] as $section)
  foreach ([[5,'Has anyone seen the travelling merchant today?',80],[6,'He went north about an hour ago.',70],[5,'The forest is thick with giants tonight. Watch your step.',42],[6,'Good. My hammer was getting bored.',38],[4,':sharpens a broadsword on the well.',20],[5,'Rowan, are you coming out with us?',9]] as [$author,$words,$minutes])
    db_query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', true, [$section,$author,$words,$ago($minutes)]);
foreach (['Romar','Glorfindal','Qexelcrag','Glukmoore'] as $village) db_query('REPLACE INTO module_settings (modulename,setting,value) VALUES (?,?,?)', true, ['cities',"newest-$village",'6']);
db_query("UPDATE module_settings SET value='100' WHERE modulename='crazyaudrey' AND setting='villagepercent'");
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-village.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_VILLAGE_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 45 else 0)


if __name__ == '__main__':
    main()
