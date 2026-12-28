#!/usr/bin/env python3
"""The staff shell at phone width with scripts off (Maintenance task 13, TESTS 8; docs/history/maintenance/MAINT13-20261202.md).

At 390 x 844 with JavaScript off, every staff page an administrator reaches by links from Staff home is no wider than
the screen and is in the shell, its Menu closed (a 44 px tap target) with the navigation inside it hidden; the Menu
opens with a tap and its entries work (Staff home, then Settings, then Back to the game, by the real links); and at
1440 x 900 Staff home shows its navigation with the Menu closed. tests/tooling/test_ui_template.py checks the markup
and the stylesheet rules this rests on.

Then the parts of maintenance task 74 (docs/UI-DESIGN-SPEC.md, "Staff screens: the parts") on Staff Home, the staff chat, the Game Log,
Numbers and Referring Sites, and of maintenance task 75 on Accounts, one account (its first line open, then every one), a module's
preferences, the record and the repair, with ordinary rows and with the worst (an address of 2,000 letters, an entry with no space in it,
a name of 25 wide letters, an email of 128, a stored value of 4,096, markup), at eleven sizes from 320 to 1440 wide and, with scripts off, at 390 and 1280: nothing scrolls sideways, nothing
is cut, every target to 600 wide is 44px or more, text is 4.5:1 or better, every box has its label, and the console says nothing. The
first screen at 390 x 844 holds Staff Home's first three rows, the log's find with its first three entries, Accounts' find with its first
three accounts, and an account's first field with "Save the Account". That button stays on the screen, and nothing that has the focus is
under it. A refused save, a done one and the questions are looked at too, with scripts and without.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. It needs what tests/browser/tap_targets.py needs (Node with Playwright and its Chromium on
NODE_PATH, `php` on PATH, an empty disposable database named by RESURRECTION_TEST_DB_HOST, _USER, _PASSWORD and _NAME)
and uses its harness: a copy of the tree installed with the recommended modules, its crawl accounts and content,
served with `php -S` (tests/browser/staff-shell.js does the crawl).

    python3 tests/browser/staff_shell.py [--tree DIR] [--out FILE] [--results FILE] [--pictures DIR]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import json
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'staff-shell.js'
WIDTH = 390
# The crawl's administrator is the installer's, which lacks the translator flag: with it, the crawl reaches every staff
# page of the inventory, Untranslated texts too.
SEED = 'db_query("UPDATE accounts SET superuser=superuser|? WHERE login=\'CrawlAdmin\'", true, [SU_IS_TRANSLATOR]);\n' + r"""
foreach ([['https://example.com/a', 'example.com', 41], ['https://example.com/b', 'example.com', 3], ['https://example.org/', 'example.org', 6]] as [$uri, $site, $count])
  db_query("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,?,?,?,'home.php','192.0.2.1')", true, [$uri, $count, $now, $site]);
db_query("UPDATE accounts SET referer=1 WHERE login='CrawlPlayer'");
db_query("UPDATE accounts SET prefs='broken',bufflist='broken' WHERE login='CrawlDead'");
foreach ([[2,0,'found a gem in the dirt','gems',1],[2,3,'gave 50 gold','gold',50],[1,2,'Administrator changed account password','',0]] as [$actor,$target,$message,$field,$value])
  db_query("INSERT INTO debuglog (date,actor,target,message,field,value) VALUES (?,?,?,?,?,?)", true, [$now,$actor,$target,$message,$field,$value]);
db_query("INSERT INTO accounts_output (acctid,output) VALUES (2,?) ON DUPLICATE KEY UPDATE output=VALUES(output)", true, ['<html><head><title>Degolburg Square</title></head></html>']);
// In the temporary copy alone: the parts no page shows yet, and the worst rows, put in after the crawl of every page.
file_put_contents('crawl-parts.php', '<?php define("RESURRECTION_ENTRY", true); require_once __DIR__ . "/src/autoload.php"; require_once "common.php"; check_su_access(SU_EDIT_CONFIG); require_once "lib/superusernav.php";
superusernav(); require_once "lib/staff_parts.php"; page_header("Rows"); $post = resurrection_admin_post("Turn Off", "crawl-parts.php", resurrection_csrf_field());
$more = [resurrection_admin_link("Delete", "crawl-parts.php"), $post]; $rows = [];
foreach ([["Black Gelding", "One line", ["On", true]], [str_repeat("W", 25), str_repeat("w", 200), ["Turned Off", false]]] as [$name, $line, $state])
  $rows[] = resurrection_staff_row(["name" => $name, "line" => $line, "state" => $state, "number" => 1234567, "act" => $post, "more" => $more]);
rawoutput(resurrection_staff_heading("Rows of Every Kind", ["Add One", "crawl-parts.php"]) . resurrection_staff_rows($rows)); page_footer();');
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306");
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $now = date("Y-m-d H:i:s"); $wide = str_repeat("W", 25);
$pdo->prepare("UPDATE accounts SET name=? WHERE acctid IN (1,2)")->execute([$wide]); $pdo->exec("UPDATE accounts SET gentimecount=1234567890,gentime=123456789,gensize=4000000000 WHERE acctid=2");
foreach ([["https://example.com/" . str_repeat("w", 2000), "example.com", str_repeat("d", 255)], ["https://" . str_repeat("w", 50) . "/", str_repeat("W", 50), ""]] as [$uri, $site, $dest])
  $pdo->prepare("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,1234567,?,?,?,?)")->execute([$uri, $now, $site, $dest, str_repeat("f", 40)]);
$pdo->prepare("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,1)")->execute([str_repeat("W", 400), str_repeat("W", 50), $now]);
$pdo->prepare("UPDATE accounts SET emailaddress=?,uniqueid=?,weapon=?,title=? WHERE acctid=2")->execute([str_repeat("W", 116) . "@example.org", str_repeat("W", 32), str_repeat("W", 25), "<b>W</b>"]);
$pdo->prepare("UPDATE accounts SET name=?,prefs=?,bufflist=? WHERE acctid=3")->execute(["<i>" . str_repeat("W", 21), str_repeat("W", 4096), "<b>" . str_repeat("W", 5000)]);
$pdo->prepare("INSERT INTO debuglog (date,actor,target,message,field,value) VALUES (?,3,2,?,?,1234567.89)")->execute([$now, "<b>" . str_repeat("W", 250), str_repeat("W", 20)]);
$pdo->prepare("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,1,?,?)")->execute(["superuser", str_repeat("W", 200), $now]); echo "ok";');
"""
# Pages of the staff scripts that are not in the shell by design: none. (Popups, the MoTD window and the translator
# tool, are not staff scripts here.)


def check(result):
    failures = []
    pages = result['pages']
    errors = [p for p in pages if 'error' in p]
    shown = [p for p in pages if 'error' not in p]
    wide = [p for p in shown if p['scrollWidth'] > WIDTH]
    outside = [p for p in shown if not p['staff']]
    menu = [p for p in shown if p['staff'] and not (p['open'] is False and p['summary'] and p['summary']['shown'] and p['summary']['h'] >= 44
                                                    and p['entriesShown'] == 0 and p['entries'] > 0)]
    print(f"at {WIDTH} x 844, scripts off: staff pages {len(shown)}, widest {max((p['scrollWidth'] for p in shown), default=0)} px; "
          f"wider than the screen: {len(wide)}; not in the shell: {len(outside)}; Menu not closed or not a 44 px target: {len(menu)}; "
          f"not loaded: {len(errors)}")
    for label, found in (('wider than the screen', wide), ('not in the shell', outside), ('the Menu', menu), ('not loaded', errors)):
        for p in found:
            failures.append(f"{label}: {p['path']} {json.dumps({k: p.get(k) for k in ('final', 'title', 'scrollWidth', 'open', 'summary', 'error')})}")
    for step in result['menu']:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']} ({step['url']}, scroll width {step['scrollWidth']})")
        if not step['ok']:
            failures.append(f"the Menu: {step['step']}")
    if len(result['menu']) != 7:
        failures.append(f"the Menu: {len(result['menu'])} of 7 steps ran")
    desktop = result['desktop']
    print(f"  {'ok ' if desktop['ok'] else 'FAIL'} at 1440 x 900, Staff home shows its {desktop['entriesShown']} entries with the Menu closed")
    if not desktop['ok']:
        failures.append('the desktop: ' + json.dumps(desktop))
    for step in result['parts']:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}")
        if not step['ok']:
            failures.append(f"{step['step']}: {json.dumps(step['found'])[:1500]}")
    if len(result['parts']) < 80:
        failures.append(f"the parts: {len(result['parts'])} checks ran")
    print('  at 390 x 844, in pixels from the top: ' + '; '.join(result['first']))
    for line in failures:
        print('  ' + line)
    return 1 if failures else 0


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--pictures', default=None, help='keep a picture of every page of the parts it looks at')
    parser.add_argument('--results', default=None, help='check a saved crawl instead of crawling')
    args = parser.parse_args()
    if args.results:
        result = json.loads(Path(args.results).read_text())
    else:
        if args.pictures:
            Path(args.pictures).mkdir(parents=True, exist_ok=True)
            os.environ['RZ_STAFF_PICTURES'] = str(Path(args.pictures).resolve())
        out = args.out or os.path.join(tempfile.gettempdir(), 'rz-staff-shell.json')
        result = tap_targets.crawl(Path(args.tree).resolve(), WIDTH, out, crawler=CRAWLER, seed=SEED)
        print(f'crawl saved to {out}')
    sys.exit(check(result))


if __name__ == '__main__':
    main()
