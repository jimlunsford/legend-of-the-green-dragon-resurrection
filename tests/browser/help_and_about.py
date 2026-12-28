#!/usr/bin/env python3
"""The help and About, in a browser (maintenance task 72; docs/UI-DESIGN-SPEC.md, "The help" and "About").

- Every state of the eleven pages, with a host's module on each hook, a module's name of 80 letters and a name of a setting as
  long, with no space, at eleven sizes from 320 to 1440 and at 844 x 390: nothing scrolls sideways, nothing cut, no word broken
  but an address, every target on a phone 44px or more, text 4.5:1 or better, and no message in the console, the Content
  Security Policy's among them.
- The first screens at 390 x 844, over the tabs, and at 1280 x 650, against what they must hold.
- A question opens and closes by its line, by a finger, a mouse and a key; a link to a part of the primer brings its heading
  into view.
- The same pages with scripts off at 390 and 1280, where a question opens too.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. What the pages say and do is in tests/tooling/test_help_and_about_http.py. It needs what
tests/browser/tap_targets.py needs and uses its harness (tests/browser/help_and_about.js looks).

    python3 tests/browser/help_and_about.py [--tree DIR] [--out FILE] [--pictures DIR]

--pictures keeps a picture of every page it looks at. Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'help_and_about.js'
# The drawings' player, account 4. A host's module, off until a case turns it on: it speaks in the help's three hooks and adds
# settings. crawl-set.php, in the temporary copy alone, lets help_and_about.js change what a case needs.
SEED = r"""
foreach (['villagechance'=>0,'innchance'=>0,'LOGINTIMEOUT'=>86400] as $k=>$v) savesetting($k, (string)$v);
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (json_decode(file_get_contents("php://input"), true) as [$query, $values]) $pdo->prepare($query)->execute($values); echo "ok";');
file_put_contents('modules/crawlhost.php', '<?php
function crawlhost_getmoduleinfo(){ return ["name"=>"Crawl Host","version"=>"1","author"=>"Tests","category"=>"Tests"]; }
function crawlhost_dohook($hook, $args){
    if ($hook === "faq-pretoc") output("`^The host\'s `\$first`^ line.`n");
    if ($hook === "faq-toc") output("&#149;<a href=\'petition.php?op=primer\'>`@The Host\'s Own Questions</a><br/>", true);
    if ($hook === "faq-posttoc") output("`2The host\'s last line.`n");
    if ($hook === "showsettings") {
        $args["settings"] = array_merge($args["settings"], ["The Host\'s Settings,title", "crawla"=>"A plain value,viewonly", "crawlb"=>"A value with <b>HTML</b> in it,viewonly", str_repeat("W", 80)=>str_repeat("W", 80).",viewonly", "crawlc"=>"One that is not there,viewonly"]);
        $args["values"] = array_merge($args["values"], ["crawla"=>"12", "crawlb"=>"<i>so</i> `^yellow", str_repeat("W", 80)=>str_repeat("w", 80)]);
    }
    return $args;
}');
db_query("INSERT INTO modules (modulename,active,version,formalname,moduleauthor,category,download) VALUES ('crawlhost',0,'1','Crawl Host','Tests','Tests','')");
foreach (['faq-pretoc','faq-toc','faq-posttoc','showsettings'] as $hook) db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawlhost',?,'crawlhost_dohook',100,'')", true, [$hook]);
$id = resurrection_create_account('CrawlRowan', 'Synthetic crawl player password', 'crawlrowan@example.invalid');
if ($id !== 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
db_query("UPDATE accounts SET name='Yeoman Rowan',title='Yeoman',race='Human',specialty='MP',level=8,dragonkills=0,dragonpoints='a:0:{}',alive=1,location='Degolburg',lastnewday=?,lasthit=?,laston=?,restorepage='village.php',allowednavs='a:0:{}',bufflist='a:0:{}',companions='a:0:{}' WHERE acctid=4", true, [$day, $now, $now]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-help-and-about.json')
    if args.pictures:
        Path(args.pictures).mkdir(parents=True, exist_ok=True)
        os.environ['RZ_HELP_PICTURES'] = str(Path(args.pictures).resolve())
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 60 else 0)


if __name__ == '__main__':
    main()
