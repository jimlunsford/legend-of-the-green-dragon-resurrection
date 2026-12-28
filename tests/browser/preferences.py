#!/usr/bin/env python3
"""Preferences in a browser (maintenance task 73; docs/UI-DESIGN-SPEC.md, "Preferences").

- The page with each part open and with all of them, saved and refused in each way, with the longest address, name and words, with
  account mail on, the staff's part, three languages, a module's parts, the dead's page and the question before a character is deleted,
  at twelve sizes: nothing scrolls sideways, nothing cut, no word broken, every target on a phone 44px or more, text 4.5:1 or
  better, and no message in the console, the Content Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650, for the page, a refused password and the question.
- A refused part and a saved one open at their line, with the part's name over it, with scripts and without.
- A second press of a button sends nothing.
- The same pages with scripts off at 390 and 1280, where a line opens, a part is saved and refused, and a character is deleted.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say is in tests/tooling/test_preferences_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/preferences.js looks).

    python3 tests/browser/preferences.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'preferences.js'
# The drawings' player, account 4, beside the crawl's three. crawl-set.php, in the temporary copy alone, lets preferences.js change
# what a case needs; a module there stands for a host's with preferences of its own.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400,'selfdelete'=>1,'signin_fail_pair'=>1000,'signin_fail_address'=>1000,'signin_fail_account'=>1000] as $k=>$v) savesetting($k, (string)$v);
savesetting('serverurl', 'https://game.example.org/'); savesetting('gameadminemail', 'game@example.org');
savesetting('account_mail_proof', json_encode(['time'=>'2026-11-12 10:00:00','acctid'=>1,'fp'=>hash('sha256', "https://game.example.org/\ngame@example.org")]));
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawlarena.php', '<?php function crawlarena_getmoduleinfo(){return ["name"=>"The Arena","version"=>"1","author"=>"Crawl","category"=>"Crawl","prefs"=>["Arena Preferences,title",
"A word on the arena,note","user_cheer"=>"Cheer for others,bool|1","user_word"=>"Your battle cry,string,30|Onward","user_side"=>"Where you sit,enum,0,In the shade,1,In the sun|0"]];}
function crawlarena_dohook($hook,$args){return $args;} function crawlarena_run(){}');
db_query("INSERT INTO modules (modulename,active,version,infokeys,formalname) VALUES ('crawlarena',0,'1','|prefs|','The Arena')");
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'rowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}' WHERE acctid=4", true, [$day, $now, $now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-preferences.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_PREFERENCES_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 40 else 0)


if __name__ == '__main__':
    main()
