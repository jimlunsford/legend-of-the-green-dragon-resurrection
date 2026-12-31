#!/usr/bin/env python3
"""The Crier's Board in a browser (maintenance task 69; docs/UI-DESIGN-SPEC.md, "The Crier's Board").

- The four tabs, each empty, with notices and on their second page; a follow's line; the replies' count; a locked box below
  the level; a name of 25 wide letters with a clan's short name, and a word of 280 letters with no space; a reported, a
  removed and a full notice; a refused notice, reply and reason; Take Down's question; reporting; who is blocked; one
  player's notices and their page: at thirteen sizes, nothing scrolls sideways, nothing cut, no word broken, every target on a
  phone 44px or more, text 4.5:1 or better, and no message in the console, the Content Security Policy's among them.
- The first screen of each tab at 390 x 844, over the tabs at the bottom, and at 1280 x 650: the box with Post, the four
  tabs and the first notice with its buttons.
- One player's notices: 16px between Follow and Block and the first of them.
- A refused notice and a refused reply on the second page at 390 x 844: the reason and its box on the first screen, with
  scripts and without; a new reply's page opens at it.
- With scripts off at 390 and 1280: the tabs, a notice pinned, Reply opened and sent, Follow, Take Down and Report.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_criersboard_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/board.js looks).

    python3 tests/browser/board.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'board.js'
# The drawings' player, account 4, and five more beside the crawl's three: 5 Page Maren, 6 Knight Brannock, 7 Baroness
# Hespera, 8 a name of 25 wide letters in a clan, 9 Farmboy Grub. crawl-set.php, in the temporary copy alone, lets board.js
# change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'allowclans'=>1] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
db_query("UPDATE modules SET active=1 WHERE modulename='criersboard'");
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (?,?,?,?,?)', true, [1,'Order of the Ember','EMBER','','']);
foreach ([4=>['Yeoman Rowan','Human',0,0], 5=>['Page Maren','Elf',0,0], 6=>['Knight Brannock','Dwarf',0,0], 7=>['Baroness Hespera','Human',0,0],
    8=>[str_repeat('W', 25),'Troll',1,31], 9=>['Farmboy Grub','Human',0,0]] as $n=>[$name,$race,$clan,$rank]) {
  $id = resurrection_create_account('CrawlBoard' . $n, 'Synthetic crawl player password', "crawlboard$n@example.invalid");
  if ($id !== $n) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query("UPDATE accounts SET name=?,race=?,clanid=?,clanrank=?,specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=?", true,
    [$name,$race,$clan,$rank,$day,$now,$now,$id]);
}
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-board.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_BOARD_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 50 else 0)


if __name__ == '__main__':
    main()
