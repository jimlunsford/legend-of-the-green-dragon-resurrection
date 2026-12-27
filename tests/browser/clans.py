#!/usr/bin/env python3
"""The clans' pages in a browser (maintenance task 68; docs/UI-DESIGN-SPEC.md, "The clan halls" and the pages after it).

- The lobby of a player in no clan and of one who asked, taking it back, starting a clan (enough, short, refused, started),
  the hall, the members with "Manage" open, a member's view, the questions before removing, turning down and leaving, the
  page after leaving, the clan's words (refused, saved over, blocked), the clans and one of them, with the longest names,
  at twelve sizes: nothing scrolls sideways, nothing cut, no word broken, every target on a phone 44px or more, text 4.5:1
  or better, and no message in the console, the Content Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- A refused clan name and a too long text at 390 x 844: the reason and its box on the first screen, with scripts and without.
- The same pages with scripts off at 390 and 1280, where asking, taking it back, "Manage", starting, saving and leaving work.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_clan_pages_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/clans.js looks).

    python3 tests/browser/clans.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'clans.js'
# The drawings' players: Yeoman Rowan (account 4) leads the Order of the Ember; Farmgirl Tamsin (5) is in no clan. The others
# only stand in the lists. crawl-set.php, in the temporary copy alone, lets clans.js change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'villagename'=>'Degolburg'] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
$people = [4=>['CrawlRowan','Yeoman Rowan','Human',8,1], 5=>['CrawlTamsin','Farmgirl Tamsin','Human',1,0], 6=>['CrawlMaren','Page Maren','Elf',12,2], 7=>['CrawlBran','Knight Brannock','Dwarf',15,4],
    8=>['CrawlYsolde','Farmgirl Ysolde','Troll',4,0], 9=>['CrawlGarrick','Duke Garrick','Human',20,12], 10=>['CrawlOswin','Farmboy Oswin','Dwarf',3,0]];
foreach ($people as $want => [$login, $name, $race, $level, $kills]) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
  if ($id !== $want) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query("UPDATE accounts SET name=?,race=?,specialty='MP',level=?,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=?",
    true, [$name, $race, $level, $day, $now, $now, $id]);
  db_query('UPDATE accounts SET dragonkills=? WHERE acctid=?', true, [$kills, $id]);
}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-clans.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_CLANS_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
