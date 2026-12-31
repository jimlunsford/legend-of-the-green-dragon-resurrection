#!/usr/bin/env python3
"""The pages of the dead in a browser (maintenance task 62; docs/UI-DESIGN-SPEC.md, "The pages of the dead").

- The Shades with talk and without; the graveyard with torments and with none; a round; a win under and over 100 favor, a
  loss, a flight; the mausoleum at 0, 40 and 140 favor, after a restoration and after his curse; who to haunt with nobody,
  one and several found; a haunting that works and one that fails; the resurrected page: at fourteen sizes nothing scrolls
  sideways, nothing is cut, no word is broken, every target on a phone is 44px or more, text is 4.5:1 or better, and
  nothing is in the console, the Content Security Policy's messages among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The same pages with scripts off at 390 and 1280, where the presses go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_dead_pages_http.py. It needs what tests/browser/tap_targets.py
needs and uses its harness (tests/browser/dead.js looks).

    python3 tests/browser/dead.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'dead.js'
# One dead player, account 4, beside the crawl's administrator, with the drawings' state: a level 4 Troll of the Dark Arts,
# 6 torments, 40 favor, 50 of 70 soul points. Three others to haunt. crawl-set.php, in the temporary copy alone, lets
# dead.js change what a case needs, and set the stored foe's hit points so that a torment ends as the case says (the creature
# too, the one the drawings have, since which one a search finds is up to the dice).
SEED = r"""
foreach (['gravechance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) {
  if ($query === "FOE") { $row = $pdo->query("SELECT badguy FROM accounts WHERE acctid=4")->fetch(); $foe = unserialize($row["badguy"]); $foe["enemies"][0]["creaturehealth"] = (int)$values[0];
    $known = $pdo->query("SELECT creatureid,creaturename,creatureweapon,creaturelose,creaturewin FROM creatures WHERE creaturename=\"Decaying Skeleton\" AND graveyard=1")->fetch(PDO::FETCH_ASSOC);
    $foe["enemies"][0] = array_merge($foe["enemies"][0], array_map("strval", $known), ["creatureid" => (int)$known["creatureid"]]);
    $pdo->prepare("UPDATE accounts SET badguy=? WHERE acctid=4")->execute([serialize($foe)]); continue; }
  $pdo->prepare($query)->execute($values); } echo "ok";');
$id = resurrection_create_account('CrawlYsolde', 'Synthetic crawl player password', 'crawlysolde@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET name='Farmgirl Ysolde',title='Farmgirl',race='Troll',specialty='DA',sex=1,level=4,dragonkills=0,dragonpoints='a:0:{}',alive=0,hitpoints=0,maxhitpoints=40,"
  . "soulpoints=50,gravefights=6,deathpower=40,experience=1100,attack=12,defense=12,weapon='Spiked Club',weapondmg=4,armor='Hide Vest',armordef=4,gold=0,goldinbank=1000,gems=2,age=2,"
  . "location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='shades.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", true, [$day, $now, $now]);
foreach ([['CorwinOne', 'Yeoman Corwin', 'Elf', 9], ['CorwinTwo', 'Squire Corra', 'Human', 5], ['CorwinSix', 'Page Cormac', 'Dwarf', 3]] as [$login, $name, $race, $level]) {
  $other = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  db_query("UPDATE accounts SET name=?,race=?,level=?,hauntedby='' WHERE acctid=?", true, [$name, $race, $level, $other]);
}
db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES ('shade',4,'It is cold down here.',?), ('shade',4,'You get used to it.',?)", true, [$now, $now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-dead.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_DEAD_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 30 else 0)


if __name__ == '__main__':
    main()
