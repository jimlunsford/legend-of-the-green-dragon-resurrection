#!/usr/bin/env python3
"""The pages of the Green Dragon in a browser (maintenance task 63; docs/UI-DESIGN-SPEC.md, "The pages of the Green Dragon").

- Her cave with charm and with none; a fight begun, a round, a round with an ability; her fall and your loss; what she
  says, flawless and not; one point and four, a total that is wrong, the race page with the points' words on top; a
  haunting, a restoration and a flight; the panel of a player come back to life: at twelve sizes nothing scrolls sideways,
  nothing is cut, no word is broken, every target on a phone is 44px or more, text is 4.5:1 or better, and nothing is in
  the console, the Content Security Policy's messages among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_dragon_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/dragon.js looks).

    python3 tests/browser/dragon.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'dragon.js'
# One player, account 4, beside the crawl's administrator, with the drawings' state: a level 15 Dwarf of the Thieving
# Skills, 13 turns, 5,120 gold, 18 gems, a pony, charm 10. Three others to haunt. crawl-set.php, in the temporary copy
# alone, lets dragon.js change what a case needs, and store the dragon's fight or her fall.
SEED = r"""
foreach (['gravechance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) {
  if ($query === "DRAGON") { [$health, $hurt] = $values;
    $foe = ["creaturename"=>"`@The Green Dragon`0","creaturelevel"=>18,"creatureweapon"=>"Great Flaming Maw","creatureattack"=>45,"creaturedefense"=>25,"creaturehealth"=>$health,"creaturemaxhealth"=>320,"diddamage"=>$hurt,"type"=>"dragon"];
    $pdo->prepare("UPDATE accounts SET badguy=? WHERE acctid=4")->execute([serialize(["enemies"=>[$foe],"options"=>["type"=>"dragon","maxattacks"=>4,"didsurprise"=>1,"dragonEncounter"=>str_repeat("ab",16)]])]); continue; }
  if ($query === "FALL") { $pdo->prepare("UPDATE accounts SET badguy=? WHERE acctid=4")->execute([serialize(["dragonVictory"=>(bool)$values[0],"dragonkills"=>0,"dragonEncounter"=>str_repeat("ab",16)])]); continue; }
  if ($query === "FOE") { $row = $pdo->query("SELECT badguy FROM accounts WHERE acctid=4")->fetch(); $foe = unserialize($row["badguy"]); $foe["enemies"][0]["creaturehealth"] = (int)$values[0]; $pdo->prepare("UPDATE accounts SET badguy=? WHERE acctid=4")->execute([serialize($foe)]); continue; }
  $pdo->prepare($query)->execute($values); } echo "ok";');
$id = resurrection_create_account('CrawlBrannock', 'Synthetic crawl player password', 'crawlbrannock@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET lastnewday=?,lasthit=?,laston=?,allowednavs='a:0:{}',restorepage='village.php',location='Degolburg' WHERE acctid=4", true, [$day, $now, $now]);
foreach ([['CorwinOne', 'Yeoman Corwin', 'Elf', 9], ['CorwinTwo', 'Squire Corra', 'Human', 5], ['CorwinSix', 'Page Cormac', 'Dwarf', 3]] as [$login, $name, $race, $level]) {
  $other = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  db_query("UPDATE accounts SET name=?,race=?,level=?,hauntedby='' WHERE acctid=?", true, [$name, $race, $level, $other]);
}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-dragon.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_DRAGON_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 30 else 0)


if __name__ == '__main__':
    main()
