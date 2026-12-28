#!/usr/bin/env python3
"""Mail, and papers as pages of the game, in a browser (maintenance task 70; docs/UI-DESIGN-SPEC.md, "Papers" and "Your mail").

- Every page of the mail, its question, its refusals and what a sent letter shows, with a name of 25 wide letters and a
  subject of 255 with no space too, at eleven sizes from 320 to 1440 and at 844 x 390: nothing scrolls sideways, nothing cut,
  no word broken, every target on a phone 44px or more, text 4.5:1 or better, one gold button at most, no menu and no scene,
  and no message in the console, the Content Security Policy's among them.
- The Message of the day, the petition, the F.A.Q., its parts and the primer at the same sizes: the frame holds them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650.
- The header's three and the ? key open in the same tab, and Back to the Game brings the village back.
- The same pages with scripts off at 390 and 1280, where picking, answering, a refusal and sending go through.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say and do is in tests/tooling/test_papers_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/papers.js looks).

    python3 tests/browser/papers.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import subprocess
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'papers.js'
# The drawings' player, account 4, who writes to them, 5, and one of 25 wide letters, 6, beside the crawl's three.
# crawl-set.php, in the temporary copy alone, lets papers.js change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'mail_send_limit'=>1000] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
foreach (['CrawlRowan' => [4, 'Yeoman Rowan', 'Human'], 'CrawlMaren' => [5, 'Page Maren', 'Elf'], 'CrawlWide' => [6, 'Wide', 'Dwarf']] as $login => [$want, $name, $race]) {
    $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login) . '@example.invalid');
    if ($id !== $want) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
    db_query("UPDATE accounts SET name=?,race=?,specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=?", true, [$name, $race, $day, $now, $now, $id]);
}
"""


def constant(tree, name):
    """A constant of the game's own (lib/constants.php)."""
    code = 'define("RESURRECTION_ENTRY", true); require "lib/constants.php"; echo constant($argv[1]);'
    return subprocess.run(['php', '-r', code, name], cwd=tree, capture_output=True, text=True, check=True).stdout


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-papers.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_PAPERS_PICTURES'] = str(Path(args.pictures).resolve())
    for variable, name in (('RZ_GAMEMASTER', 'SU_IS_GAMEMASTER'), ('RZ_YOM_WARNING', 'SU_GIVES_YOM_WARNING')):
        os.environ[variable] = constant(args.tree, name)
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
