#!/usr/bin/env python3
"""Players and their lists in a browser (maintenance task 57; docs/UI-DESIGN-SPEC.md, "A player in a list", "The warriors", "The
Hall of Fame", "The player fight's list" and "A player's page").

- A player's page (another's, one's own, one of nobody's clan with nothing to tell, one with a module's lines, a staff member's
  view), each view of the warriors, a search with one, none and a visitor's list, the Hall of Fame's seven rankings, the player
  fight's list in the fields and in the inn, with and without a fight left, and a refused attack, at twelve sizes: nothing
  scrolls sideways, nothing cut, no word broken, every target on a phone 44px or more, text 4.5:1 or better, two rows a line from 601 pixels and
  one below, and no message in the console, the Content Security Policy's among them.
- The first screens of the four pages at 390 x 844 and 1280 x 650.
- The four pages with scripts off, where a view, a ranking, a player and an attack still open.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say is in tests/tooling/test_player_pages_http.py. It needs what tests/browser/tap_targets.py needs
and uses its harness (tests/browser/players.js looks).

    python3 tests/browser/players.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'players.js'
# Thirteen players, 4 to 16, beside the crawl's administrator; its two others are locked, so they are on no list. crawl-set.php, in
# the temporary copy alone, lets players.js change what a case needs, and a module of the check's prints its lines when a setting says so.
SEED = r"""
foreach (['comment_post_limit'=>100,'allowclans'=>1,'pvp'=>1,'pvpimmunity'=>5,'maxlistsize'=>100,'LOGINTIMEOUT'=>86400,'innchance'=>0,'villagechance'=>0] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawlplayers.php', '<?php
function crawlplayers_getmoduleinfo(){ return ["name"=>"Crawl","version"=>"1","author"=>"Tests","category"=>"Tests"]; }
function crawlplayers_dohook($hook, $args){ if (!getsetting("crawl_lines", "0")) return $args;
if ($hook == "biostat") { output("`^Favorite drink: `@Romar Ale`n`^Marriages: `@None that lasted`n"); }
if ($hook == "bioinfo") { output("`^Sworn to: `@The Order of the Slightly Bent Sword`n"); }
return $args; }');
db_query("INSERT INTO modules (modulename,active,version) VALUES ('crawlplayers',1,'1')");
foreach (['biostat','bioinfo'] as $hook) db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawlplayers',?,'crawlplayers_dohook',100,'')", true, [$hook]);
db_query('UPDATE accounts SET locked=1 WHERE acctid IN (2,3)');
db_query("UPDATE accounts SET name='Admin Crawl',level=1,race='Human',dragonkills=0,laston=? WHERE acctid=1", true, [date('Y-m-d H:i:s', time() - 3 * 86400)]);
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (?,?,?,?,?)', true, [1,'Order of the Ember','EMBER','','']);
$ago = static fn (float $days): string => date('Y-m-d H:i:s', time() - (int)($days * 86400));
foreach ([
  // name, title, race, level, kills, days, best, clan, rank, alive, hit points, online, last on, place, portrait
  ['Yeoman Rowan','Yeoman','Human',8,1,9,31,1,10,1,73,1,0,'Degolburg',''],
  ['Page Maren','Page','Elf',12,2,22,14,1,20,1,120,1,0,'Degolburg',''],
  ['Knight Brannock','Knight','Dwarf',15,4,30,18,0,0,1,150,1,0,'Degolburg',''],
  ['Yeoman Corwin','Yeoman','Elf',9,1,11,40,0,0,1,90,1,0,'Degolburg','c:285'],
  ['Farmboy Keeper','Farmboy','Human',5,0,3,0,0,0,1,50,1,0,'Degolburg','c:297'],
  ['Farmgirl Ysolde','Farmgirl','Troll',4,0,8,0,0,0,0,0,1,0,'Degolburg',''],
  ['Farmboy Alaric','Farmboy','Elf',1,0,1,0,0,0,0,6,1,0,'Degolburg',''],
  ['Farmgirl Tamsin','Farmgirl','Human',1,0,1,0,0,0,1,10,1,0,'Degolburg','c:31'],
  ['Duke Garrick','Duke','Human',13,12,5,9,1,30,1,140,0,2,'Glorfindal',''],
  ['Baroness Hespera','Baroness','Human',11,9,17,12,0,0,1,120,0,5,"The Boar's Head Inn",''],
  ['Yeoman Brienne','Yeoman','Human',10,1,6,55,1,10,1,100,0,1,'Degolburg',''],
  ['Page Wystan','Page','Dwarf',7,2,13,21,0,0,1,70,0,1,'Degolburg','c:43'],
  ['`%Lady `#Isolde`0 the Uncommonly Long-Winded','Page','',9,2,13,90,0,0,1,70,0,40,"The Boar's Head Inn",''],
] as $n=>[$name,$title,$race,$level,$kills,$age,$best,$clan,$rank,$alive,$hit,$online,$last,$place,$shown]) {
  $login = 'Crawl' . preg_replace('/\W/', '', explode(' ', full_sanitize($name))[1]);
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login).'@example.invalid');
  if ($id !== $n + 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query('UPDATE accounts SET name=?,title=?,race=?,level=?,dragonkills=?,dragonpoints=?,dragonage=?,bestdragonage=?,clanid=?,clanrank=?,alive=?,hitpoints=?,maxhitpoints=GREATEST(96,?),loggedin=?,laston=?,location=?,boughtroomtoday=?,specialty=?,lastnewday=?,lasthit=?,sex=?,experience=5075,gold=1457+100*?,gems=6,turns=60,playerfights=3,age=20,weapon=?,armor=?,restorepage=?,allowednavs=?,resurrections=?,charm=?,pvpflag=? WHERE acctid=?', true,
    [$name,$title,$race,$level,$kills,serialize(array_fill(0,$kills,'ff')),$age,$best,$clan,$rank,$alive,$hit,$hit,$online,$ago($last),$place,(int)str_contains($place,'Inn'),['MP','DA','TS'][$n%3],$day,$now,(int)in_array($n,[1,5,7,9,10,12],true),$n,'Broadsword','Chain Mail','','a:0:{}',$n%4,$n,'2000-01-01 00:00:00',$id]);
  if ($shown !== '') foreach (['shown'=>$shown,"o:$shown"=>'1'] as $setting=>$value) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,?)", true, [$setting,$id,$value]);
}
db_query("UPDATE accounts SET bio='I hunt at dusk.' WHERE acctid=5");
foreach ([[0,"`4%s`3 defeated `4%s`3 in fair combat in the fields of %s.",['Page Maren','Farmboy Grimbold','Degolburg']],[0,"`%%s`3 has slain the Green Dragon and is now known as `^%s`3.",['Maren','Page']],[1,"`%%s`5 has been slain in the forest by %s.`n%s`0",['Page Maren','Giant Zombie','`5"`6Tastes like chicken.`5" says the zombie.']],[9,"`%%s`3 has earned the title `#%s`3.",['Maren','Farmgirl']]] as [$days,$text,$arguments])
  db_query("INSERT INTO news (newstext,newsdate,accountid,arguments,tlschema) VALUES (?,?,?,?,?)", true, [$text,date('Y-m-d', time() - $days * 86400),5,serialize($arguments),'news']);
db_query("UPDATE modules SET active=1 WHERE modulename='criersboard'");
db_query('INSERT INTO criersboard (parent,author,notice,postdate) VALUES (0,5,?,?)', true, ['Who took my good boots? I will find you.',$ago(0.1)]);
db_query('INSERT INTO criersboard_follows (follower,followed,followdate) VALUES (6,5,?)', true, [$now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-players.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_PLAYERS_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
