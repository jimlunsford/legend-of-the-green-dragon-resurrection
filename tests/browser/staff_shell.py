#!/usr/bin/env python3
"""The staff shell at phone width with scripts off (Maintenance task 13, TESTS 8; docs/history/maintenance/MAINT13-20261202.md).

At 390 x 844 with JavaScript off, every staff page an administrator reaches by links from Staff home is no wider than
the screen and is in the shell, its Menu closed (a 44 px tap target) with the navigation inside it hidden; the Menu
opens with a tap and its entries work (Staff home, then Settings, then Back to the Game, by the real links); and at
1440 x 900 Staff home shows its navigation with the Menu closed. tests/tooling/test_ui_template.py checks the markup
and the stylesheet rules this rests on.

Then the parts of maintenance task 74 (docs/UI-DESIGN-SPEC.md, "Staff screens: the parts") on Staff Home, the staff chat, the Game Log,
Numbers and Referring Sites, and of maintenance task 75 on Accounts, one account (its first line open, then every one), a module's
preferences, the record and the repair, with ordinary rows and with the worst (an address of 2,000 letters, an entry with no space in it,
a name of 25 wide letters, an email of 128, a stored value of 4,096, markup), at eleven sizes from 320 to 1440 wide and, with scripts off, at 390 and 1280: nothing scrolls sideways, nothing
is cut, every target to 600 wide is 44px or more, text is 4.5:1 or better, every box has its label, and the console says nothing. The
first screen at 390 x 844 holds Moderation's choice, the board's row and the first three lines of talk, Staff Home's first three rows, the log's find with its first three entries, Accounts' find with its first
three accounts, and an account's first field with "Save the Account". That button stays on the screen, and nothing that has the focus is
under it. A refused save, a done one and the questions are looked at too, with scripts and without.

And of maintenance task 76: Moderation, a place of it, a clan hall, one where nobody spoke and one that is refused, its record, Bios,
Mottos and Links and the Crier's Board's two pages, each with rows, with the worst (a line of 200 letters without a space, a clan's name
of 50) and with nothing, and after each press: a tap anywhere on a row ticks it, but on its links; "Delete 2" says how many; the bar
stays on the screen and covers nothing that has the focus; a ban without a reason keeps the ticks; "Take It Down" opens with no script.

And of maintenance task 77: Petitions, one from a player, from a visitor with an address and without, with a reported letter and closed,
Bans, adding one, by itself, for a player and for a staff member, and Contributor Points, each with rows, with the worst (a word of 200
letters in a petition, a ban's reason of 255, a name of 25 wide letters, an address of 39, markup) and with nothing, and after each press
and each refusal: "Take It", "Close", "Set", an answer that is empty, too long and sent, the box of the card that is chosen, a refused ban,
"Use This", "Lift" with two bans on one address, and points refused, given and past the last one.

And of maintenance task 78: Settings, a find with one setting, many and none, and each of the ten groups with every line open, with ordinary values
and with the longest each setting holds, markup and color codes; the find's presses, a setting that is asked for in sight, what the script says is
not saved and the browser's question before leaving, several refusals at once, a save, the question with two that ask and with long texts, "Go Back"
and "Save It".

And of maintenance task 78b: Modules in each choice of "Show", with a line of several at once and one of each row's open, six modules' settings, Web
Maintenance and Account Mail, in each way they stand; every question; a refused save and a done one; "Uninstall" and "Install"; the address shown
once, "Copy It", and the same page read again, which makes no other. No mail is sent, and the pictures of an address are of the temporary copy's.

And of maintenance task 80: Creatures, Masters, Weapons and Armor, each list with "More" open, found, empty and on its second page; one of each and a
new one with every line open, refused in every box, changed meanwhile in every box, saved and asked about; the bandit sent to the graveyard; the
first and the last of a set; a level without a master. At their worst: names and weapons of 50 wide letters, words of 120, markup and color codes.

And of maintenance task 81: Mounts, Companions and Drinks, each list with "More" open and after each press; one of each and a new one with every line open
and with its first alone, refused and changed meanwhile in nearly every line, a module's among them, saved, asked about and deleted; and the drinks' pages
in the player's frame, for a player with the module's own preference. At their worst: names and kinds of 50 wide letters (a drink's 25), words of 120,
markup, color codes, the highest prices and five owners with the longest names.

And of maintenance task 82: Titles and Taunts, each list with "More" open, found, one of each and a new one filled, refused in every box, changed
meanwhile, saved, asked about and deleted; no title for no dragon kills; "Give" with nobody, with some, with a name too long and stopped halfway; and
Rude Words with its lines closed and open, the filter on and off, tried, each box refused, added to and taken from, the find, and words it can't use. At
their worst: a title of 25 wide letters, a taunt of 2,000 with no space, words of 120, markup and color codes.

And of maintenance task 82b: a message and a poll, papers in the player's frame, new, filled, looked at first, refused, changed meanwhile, posted and asked
about, "More Answers" to a hundred; Bounties, its three lists, the find, "Set One Yourself" refused, for several players and set, "Close" and "Tidy Up";
Texts to Translate, a part's list, one text new and translated, a mark too many, refused, saved, the next one, skipped and deleted; and the T over the village, whose
page leads back to it. At their worst: a title and an answer of 200 wide letters, a body of 1,000 with no space, a text of 60,000 bytes, a part's name of
255, names of 25 wide letters, the most gold there can be, markup and color codes.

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
// Maintenance task 76: something on each of the moderator's pages.
db_query("UPDATE modules SET active=1 WHERE modulename IN ('gallery','criersboard')");
db_query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,motdauthor,descauthor,customsay) VALUES (1,'Order of the Crawl','CRL','','We keep the fire.',0,0,'')");
db_query("UPDATE accounts SET clanid=1,clanrank=20,clanjoindate=? WHERE acctid=2", true, [$now]);
$ago = static fn (int $minutes): string => date('Y-m-d H:i:s', time() - 60 * $minutes);
for ($n = 0; $n < 40; $n++) db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)", true, [['inn','gardens'][$n % 2], 2 + $n % 2, "Line $n of the crawl.", $ago(400 - $n)]);
foreach ([['clan-1',2,'Only for the hall.'],['inn',0,'/gameA bell rings over the bar.'],['inn',3,':drops a boot on the table.']] as [$section,$author,$line]) db_query("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)", true, [$section,$author,$line,$now]);
$kept = static fn (int $id, string $line): string => serialize(['commentid' => $id, 'section' => 'inn', 'author' => '3', 'comment' => $line, 'postdate' => $now, 'name' => 'CrawlDead', 'login' => 'CrawlDead', 'clanrank' => '0', 'clanshort' => '']);
foreach ([$kept(900001, 'Buy gold cheap.'), 'broken', $kept(900002, ':waves a purse')] as $n => $comment) db_query("INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (1,?,?)", true, [$ago(60 + $n), $comment]);
db_query("UPDATE accounts SET bio='Keeps the forest road clear.',biotime=? WHERE acctid=2", true, [$now]);
db_query("UPDATE accounts SET bio='`iBlocked for inappropriate usage`i',biotime='9999-12-31 23:59:59' WHERE acctid=3");
foreach ([[2,'motto','Slow to anger.'],[2,'link1','https://example.com/crawl'],[2,'profiletime',$now],[3,'motto','`iBlocked for inappropriate usage`i'],[3,'mottoblocked','1'],[3,'profiletime',$now]] as [$who,$name,$value]) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('gallery',?,?,?)", true, [$name,$who,$value]);
foreach ([[1,3,0,'Buy gold cheap at my place.'],[2,2,0,'Looking for a clan.'],[3,3,2,'Mine is good.']] as [$id,$author,$parent,$line]) db_query("INSERT INTO criersboard (noticeid,author,parent,notice,postdate,removed) VALUES (?,?,?,?,?,0)", true, [$id,$author,$parent,$line,$ago(90 - $id)]);
foreach ([[1,2,'Selling gold.'],[1,1,''],[3,2,'Rude.']] as [$item,$who,$why]) db_query("INSERT INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)", true, [$item,$who,$why,$now]);
db_query("INSERT INTO criersboard (noticeid,author,parent,notice,postdate,removed) VALUES (4,3,0,'Gold! Gold!',?,1)", true, [$ago(200)]);
foreach ([[1,4,3,'Gold! Gold!',1,'Shouting.',0],[2,90,2,'I take that back.',0,'',0],[3,91,3,'Long gone.',1,'Again.',0],[4,92,3,'All is well.',1,'Hasty.',1]] as [$id,$item,$author,$line,$who,$why,$back])
  db_query("INSERT INTO criersboard_audit (auditid,item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby,restoredate) VALUES (?,?,?,0,?,?,1,?,?,?,?,?)", true, [$id,$item,$author,$line,$ago(200),$who,$why,$ago(100),$back,$back ? $now : null]);
// Maintenance task 77: petitions of every kind, bans on an address and on a browser, and points. What the presses take is put back by crawl-again.php.
db_query("UPDATE accounts SET lastip='198.51.100.7',uniqueid='0123456789abcdef0123456789abcdef' WHERE acctid=2"); db_query("UPDATE accounts SET lastip='198.51.100.9',uniqueid='0123456789abcdef0123456789abcdef',donation=3 WHERE acctid=3");
file_put_contents('crawl-again.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$worst = is_file("crawl-worst"); $ago = static fn (int $minutes): string => date("Y-m-d H:i:s", time() - 60 * $minutes); $day = static fn (int $days): string => date("Y-m-d", strtotime("+$days days")); $w = static fn (int $n, string $else): string => $worst ? str_repeat("W", $n) : $else;
$pdo->exec("DELETE FROM petitions"); $pdo->exec("DELETE FROM bans"); $pdo->exec("DELETE FROM mail WHERE subject LIKE \'%Petition%\'"); $pdo->exec("DELETE FROM commentary WHERE section LIKE \'pet-%\'"); $pdo->exec("UPDATE accounts SET donation=50,donationspent=20 WHERE acctid=2");
if ($worst) $pdo->exec("UPDATE accounts SET lastip=\'2001:0db8:1234:5678:9abc:def0:1234:5678\' WHERE acctid=2");
$put = $pdo->prepare("INSERT INTO petitions (petitionid,author,date,status,body,pageinfo,ip,id,closeuserid,closedate) VALUES (?,?,?,?,?,?,?,\'\',?,?)");
foreach ([[1, 2, 0, "[charname] = CrawlPlayer\n[email] = " . $w(110, "crawl") . "@example.org\n[description] = " . $w(200, "I bought a hat and it disappeared after the dragon.") . " <b>`4bold`0</b>\nCan I have it back?\n[abuse] = \n[house] = " . $w(200, "Number 4, by the well") . "\n", 0],
  [2, 0, 0, "[charname] = " . $w(60, "Tilda") . "\n[email] = " . $w(100, "tilda") . "@example.org\n[description] = I cannot log in.\n[abuse] = \n[unverified] = Character is not logged in.\n", 0], [3, 0, 5, "[charname] = Nobody\n[email] = \n[description] = Help.\n", 0],
  [4, 3, 1, "[charname] = CrawlDead\n[email] = dead@example.org\n[description] = He writes me this.\n[abuse] = Abusive Email Report:\nFrom: Farmboy Oswin\nBody:\n" . $w(255, "You smell of the marsh.") . "\n", 1], [5, 3, 2, "[charname] = CrawlDead\n[email] = \n[description] = Done.\n", 1]] as [$id, $who, $status, $body, $by])
  $put->execute([$id, $who, $ago(5000 - $id), $status, $body, "At " . $w(300, "the inn"), $w(40, "192.0.2.1"), $by, $by ? $ago(65) : null]);
$pdo->prepare("INSERT INTO commentary (section,author,comment,postdate) VALUES (\'pet-4\',1,?,?)")->execute([$w(200, "I asked him."), $ago(60)]);
$ban = $pdo->prepare("INSERT INTO bans (ipfilter,uniqueid,banexpire,banreason,banner,lasthit) VALUES (?,?,?,?,?,?)");
foreach ([["192.0.2.7", "", $day(0), "Spam.", null], ["192.0.2.7", "", $day(400), "More spam.", null], ["198.51.100.", "", $day(2), $w(240, "Broke the rules in the square.") . "<b>`4&", $ago(100)], ["", "0123456789abcdef0123456789abcdef", null, "Again.", null], [$worst ? "2001:0db8:1234:5678:9abc:def0:1234:5678" : "203.0.113.", "", $day(5), "", null]] as [$ip, $browser, $end, $why, $hit])
  $ban->execute([$ip, $browser, $end, $why, $w(50, "CrawlAdmin"), $hit]);
echo "ok";');
passthru(PHP_BINARY . ' crawl-again.php');
// In the temporary copy alone: the parts no page shows yet, and the worst rows, put in after the crawl of every page.
file_put_contents('crawl-parts.php', '<?php define("RESURRECTION_ENTRY", true); require_once __DIR__ . "/src/autoload.php"; require_once "common.php"; check_su_access(SU_EDIT_CONFIG); require_once "lib/superusernav.php";
superusernav(); require_once "lib/staff_parts.php"; page_header("Rows"); $post = resurrection_admin_post("Turn Off", "crawl-parts.php", resurrection_csrf_field());
$more = [resurrection_admin_link("Delete", "crawl-parts.php"), $post]; $rows = [];
foreach ([["Black Gelding", "One line", ["On", true]], [str_repeat("W", 25), str_repeat("w", 200), ["Turned Off", false]]] as [$name, $line, $state])
  $rows[] = resurrection_staff_row(["name" => $name, "line" => $line, "state" => $state, "number" => 1234567, "act" => $post, "more" => $more]);
rawoutput(resurrection_staff_heading("Rows of Every Kind", ["Add One", "crawl-parts.php"]) . resurrection_staff_rows($rows)); page_footer();');
file_put_contents('crawl-set.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); touch("crawl-worst"); $again = file_get_contents("http://" . $_SERVER["HTTP_HOST"] . "/crawl-again.php"); if ($again !== "ok") exit("again: " . $again);
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $now = date("Y-m-d H:i:s"); $wide = str_repeat("W", 25);
$pdo->prepare("UPDATE accounts SET name=? WHERE acctid IN (1,2)")->execute([$wide]); $pdo->exec("UPDATE accounts SET gentimecount=1234567890,gentime=123456789,gensize=4000000000 WHERE acctid=2");
foreach ([["https://example.com/" . str_repeat("w", 2000), "example.com", str_repeat("d", 255)], ["https://" . str_repeat("w", 50) . "/", str_repeat("W", 50), ""]] as [$uri, $site, $dest])
  $pdo->prepare("INSERT INTO referers (uri,count,last,site,dest,ip) VALUES (?,1234567,?,?,?,?)")->execute([$uri, $now, $site, $dest, str_repeat("f", 40)]);
$pdo->prepare("INSERT INTO gamelog (message,category,filed,date,who) VALUES (?,?,0,?,1)")->execute([str_repeat("W", 400), str_repeat("W", 50), $now]);
$pdo->prepare("UPDATE accounts SET emailaddress=?,uniqueid=?,weapon=?,title=? WHERE acctid=2")->execute([str_repeat("W", 116) . "@example.org", str_repeat("W", 32), str_repeat("W", 25), "<b>W</b>"]);
$pdo->prepare("UPDATE accounts SET name=?,prefs=?,bufflist=? WHERE acctid=3")->execute(["<i>" . str_repeat("W", 21), str_repeat("W", 4096), "<b>" . str_repeat("W", 5000)]);
$pdo->prepare("INSERT INTO debuglog (date,actor,target,message,field,value) VALUES (?,3,2,?,?,1234567.89)")->execute([$now, "<b>" . str_repeat("W", 250), str_repeat("W", 20)]);
$pdo->prepare("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,1,?,?)")->execute(["superuser", str_repeat("W", 200), $now]);
// The moderator\'s pages at their worst.
$pdo->prepare("UPDATE clans SET clanname=?,clanshort=? WHERE clanid=1")->execute([str_repeat("W", 50), "WWWWW"]);
$say = $pdo->prepare("INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)");
foreach (["inn", "clan-1", "rzwwwwwwwwwwwwwwwwww"] as $section) foreach ([[2, str_repeat("W", 200)], [3, "`4<b>" . str_repeat("w", 190)], [0, "/game" . str_repeat("W", 195)]] as [$who, $line]) $say->execute([$section, $who, $line, $now]);
$pdo->prepare("INSERT INTO moderatedcomments (moderator,moddate,comment) VALUES (1,?,?)")->execute([$now, serialize(["commentid" => 900009, "section" => "clan-1", "author" => "2", "comment" => str_repeat("W", 200), "postdate" => $now, "name" => $wide, "login" => "CrawlPlayer", "clanrank" => "20", "clanshort" => "WWWWW"])]);
$pdo->prepare("UPDATE accounts SET bio=?,biotime=? WHERE acctid=2")->execute([str_repeat("W", 200) . " `4<b>bold</b>", $now]);
$pref = $pdo->prepare("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES (\'gallery\',?,2,?) ON DUPLICATE KEY UPDATE value=VALUES(value)");
$pref->execute(["motto", str_repeat("W", 60)]); foreach ([1, 2, 3, 4, 5] as $n) $pref->execute(["link$n", "https://example.com/" . str_repeat("w", 180)]);
$pdo->prepare("REPLACE INTO criersboard (noticeid,author,parent,notice,postdate,removed) VALUES (5,2,0,?,?,0)")->execute([str_repeat("W", 280), $now]);
foreach ([1, 3] as $who) $pdo->prepare("REPLACE INTO criersboard_reports (item,reporter,reason,reportdate,closed) VALUES (5,?,?,?,0)")->execute([$who, str_repeat("W", 100), $now]);
$pdo->prepare("INSERT INTO criersboard_audit (item,author,parent,notice,postdate,reports,moderator,reason,auditdate,restoredby) VALUES (93,2,0,?,?,1234567,1,?,?,0)")->execute([str_repeat("W", 280), $now, str_repeat("W", 255), $now]);
// Settings at their longest (maintenance task 78): one word, markup, color codes, and a stored value each kind can\'t take.
$put = $pdo->prepare("INSERT INTO settings (setting,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)");
foreach (["serverurl" => "http://" . str_repeat("w", 200) . ".example.org/", "gameadminemail" => str_repeat("W", 255), "mailfromname" => str_repeat("W", 64), "sourceurl" => "ftp://" . str_repeat("w", 249), "impressum" => "<b>`4" . str_repeat("W", 250), "loginbanner" => str_repeat("W", 255),
  "superuseryommessage" => "</textarea><b>" . str_repeat("W", 200), "innname" => str_repeat("W", 25), "barkeep" => str_repeat("`4W", 85), "barmaid" => str_repeat("W", 255), "clanregistrar" => "<i>" . str_repeat("W", 200), "serverlanguages" => "en,English,xx," . str_repeat("W", 200),
  "defaultlanguage" => str_repeat("W", 200), "csp_mode" => str_repeat("W", 200), "turns" => str_repeat("9", 200), "maxgoldforinterest" => "2147483647", "gameoffsetseconds" => "450", "update_check" => "0"] as $name => $value) $put->execute([$name, $value]);
// Modules at their worst (maintenance task 78b): one of the game\'s own, one that isn\'t, and what a few settings hold.
if (!is_file("crawl-stands")) { $long = str_repeat("W", 50); $say = $pdo->prepare("UPDATE modules SET formalname=?,moduleauthor=?,description=?,installedby=? WHERE modulename=?");
  $say->execute([$long, "`^" . $long . "<br>`4" . str_repeat("w", 190), "<b>" . str_repeat("W", 250), str_repeat("W", 50), "crazyaudrey"]);
  $pdo->prepare("INSERT INTO modules (modulename,formalname,description,moduleauthor,active,filename,installdate,installedby,filemoddate,category,infokeys,version,download) VALUES (?,?,?,?,1,?,NOW(),?,NOW(),?,\'|settings|\',?,\'\')")->execute([$long, "<i>`4" . str_repeat("W", 200), str_repeat("w", 250), str_repeat("W", 250), $long . ".php", $long, str_repeat("W", 50), str_repeat("9", 10)]);
  foreach ([["crazyaudrey", "animals"], ["cities", "villagename"], ["darkhorse", "tavernname"], ["crazyaudrey", "sound"]] as [$module, $name]) $pdo->prepare("UPDATE module_settings SET value=? WHERE modulename=? AND setting=?")->execute(["<b>`4" . str_repeat("W", 240), $module, $name]);
  touch("crawl-stands"); }
echo "ok";');
// Maintenance task 78b: each way Web Maintenance and Account Mail stand. No mail is sent: what one left is put there.
file_put_contents('crawl-run.php', '<?php define("RESURRECTION_ENTRY", true); require_once __DIR__ . "/src/autoload.php"; require_once "common.php"; check_su_access(SU_EDIT_CONFIG); require_once "lib/account_mail.php"; $state = (string)($_GET["state"] ?? ""); $worst = is_file("crawl-stands");
$run = static fn (?int $ago, string $path = "cli", string $result = "complete") => savesetting("maintenance_last_run", $ago === null ? "" : json_encode(["time" => gmdate("Y-m-d H:i:s", time() - $ago), "path" => $path, "result" => $result]));
$log = static fn (string $purpose, string $result, int $ago) => db_query("INSERT INTO account_mail_log (date,purpose,acctid,addresskey,requesterkey,result) VALUES (?,?,1,\'\',\'\',?)", true, [date("Y-m-d H:i:s", time() - $ago), $purpose, $result]);
if ($state === "on") db_query("UPDATE modules SET active=1 WHERE modulename=\'crazyaudrey\'");
if ($state === "module") { db_query("UPDATE modules SET active=1 WHERE modulename=\'crazyaudrey\'"); if ($worst) db_query("UPDATE modules SET formalname=?,moduleauthor=?,description=? WHERE modulename=\'crazyaudrey\'", true, [str_repeat("W", 50), "`^" . str_repeat("w", 200), "<b>" . str_repeat("W", 250)]); }
if (in_array($state, ["never", "failed", "late", "schedule", "address", "off"], true)) {
  foreach (["webcron_enabled" => $state === "address" ? "1" : "0", "webcron_secret_hash" => $state === "address" ? str_repeat("a", 64) : "", "webcron_secret_made" => $state === "address" ? gmdate("Y-m-d H:i:s", time() - 9 * 86400) : "", "webcron_last_attempt" => $state === "address" ? sprintf("%010d", time() - 400) : ""] as $name => $value) savesetting($name, $value);
  match ($state) { "never", "off" => $run(null), "failed" => $run(300, "cli", "failed"), "late" => $run(4 * 86400, "web"), "schedule" => $run(7200), "address" => $run(400, "web") };
}
if (str_starts_with($state, "mail-")) {
  $address = "https://" . ($worst ? str_repeat("w", 60) . "." . str_repeat("w", 60) . "." : "") . "game.example.org/"; $sender = ($worst ? str_repeat("W", 60) : "game") . "@example.org";
  db_query("DELETE FROM account_mail_log"); db_query("DELETE FROM account_tokens"); foreach (["account_mail_proof", "account_mail_pending"] as $name) savesetting($name, "");
  db_query("UPDATE accounts SET emailaddress=? WHERE acctid=1", true, [$state === "mail-none" ? "" : ($worst ? str_repeat("W", 60) : "keeper") . "@example.org"]);
  savesetting("serverurl", $state === "mail-none" ? "" : $address); savesetting("gameadminemail", $state === "mail-none" ? "postmaster@localhost.com" : $sender); savesetting("account_mail", $state === "mail-stopped" ? "1" : "0"); savesetting("account_mail_staff", "1");
  $right = resurrection_account_mail_fingerprint($address, $sender); $proof = static fn (string $print) => savesetting("account_mail_proof", json_encode(["time" => gmdate("Y-m-d H:i:s", time() - 90000), "acctid" => 1, "fp" => $print]));
  if ($state === "mail-sent") { $log("mailtest", "sent", 120); db_query("INSERT INTO account_tokens (purpose,acctid,tokenhash,address,authversion,created,expires,opened) VALUES (\'mailtest\',1,?,\'\',0,?,?,0)", true, [str_repeat("b", 64), date("Y-m-d H:i:s", time() - 120), date("Y-m-d H:i:s", time() + 80000)]); savesetting("account_mail_pending", json_encode(["tokenid" => (int)db_query("SELECT MAX(tokenid) AS id FROM account_tokens")[0]["id"], "fp" => $right])); }
  if ($state === "mail-refused") $log("mailtest", "refused", 120);
  if ($state === "mail-changed" || $state === "mail-stopped") $proof(str_repeat("c", 64));
  if ($state === "mail-ready") { $proof($right); foreach ([100, 2000, 5000] as $ago) $log("recovery", "sent", $ago); $log("recovery", "refused", 300); }
}
echo "ok";');
// Maintenance task 80: the four tables as they are, at their worst, or changed by somebody else while a page is open.
file_put_contents('crawl-world.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$state = (string)($_GET["state"] ?? ""); $w = str_repeat("W", 50); $l = str_repeat("W", 120); $kinds = ["creatures" => ["creatureid", "creaturename"], "masters" => ["creatureid", "creaturename"], "weapons" => ["weaponid", "weaponname"], "armor" => ["armorid", "armorname"]];
if ($state === "again" || $state === "worst") foreach (array_keys($kinds) as $table) { $pdo->exec("DELETE FROM $table"); $pdo->exec("INSERT INTO $table SELECT * FROM crawl_$table"); }
if ($state === "worst") {
  foreach (["creatures" => 234, "masters" => 1, "weapons" => 1, "armor" => 1] as $table => $id) $pdo->prepare("UPDATE $table SET {$kinds[$table][1]}=? WHERE {$kinds[$table][0]}=?")->execute([$w, $id]);
  $pdo->prepare("UPDATE creatures SET creatureweapon=?,creaturelose=?,creaturewin=?,createdby=?,creaturehealth=2147483647,creatureattack=2147483647,creaturedefense=2147483647,creatureexp=2147483647,creaturegold=2147483647 WHERE creatureid IN (3,234)")->execute([$w, $l, "`4<b>" . substr($l, 0, 115), $w]);
  $pdo->prepare("UPDATE masters SET creatureweapon=?,creaturelose=?,creaturewin=?,creaturehealth=2147483647 WHERE creatureid=1")->execute([$w, $l, $l]); $pdo->exec("UPDATE weapons SET value=2147483647,damage=2147483647 WHERE weaponid=1");
}
$of = (string)($_GET["of"] ?? "");
if ($state === "meanwhile") {
  foreach (["creature" => ["creatures", 234], "master" => ["masters", 1], "weapon" => ["weapons", 5], "armor" => ["armor", 5]] as $what => [$table, $id]) if ($what === $of) $pdo->prepare("UPDATE $table SET {$kinds[$table][1]}=? WHERE {$kinds[$table][0]}=?")->execute(["Theirs " . bin2hex(random_bytes(4)) . str_repeat("w", 28), $id]);
  if ($of === "creature") $pdo->prepare("UPDATE creatures SET creatureweapon=?,creaturelose=?,creaturewin=?,creaturelevel=9,graveyard=1 WHERE creatureid=234")->execute([strtolower($w), strtolower($l), "<i>`4" . strtolower(substr($l, 0, 115))]);
  if ($of === "master") $pdo->prepare("UPDATE masters SET creatureweapon=?,creaturelose=?,creaturewin=? WHERE creatureid=1")->execute([strtolower($w), strtolower($l), strtolower($l)]);
  if ($of === "weapon") $pdo->exec("UPDATE weapons SET damage=9,value=9,level=2 WHERE weaponid=5"); if ($of === "armor") $pdo->exec("UPDATE armor SET defense=9,value=9 WHERE armorid=5");
}
if ($state !== "meanwhile") { $pdo->exec("REPLACE INTO creatures (creatureid,creaturename,creatureweapon,creaturelevel,forest,graveyard) VALUES (901,NULL,NULL,1,1,0)"); $pdo->exec("REPLACE INTO weapons (weaponid,weaponname,damage,level) VALUES (901,NULL,3,0)"); }
echo "ok";');
foreach (['creatures','masters','weapons','armor'] as $table) db_query("CREATE TABLE crawl_$table AS SELECT * FROM $table");
db_query("INSERT INTO creatures (creatureid,creaturename,creatureweapon,creaturelevel,forest,graveyard) VALUES (901,NULL,NULL,1,1,0)"); db_query("INSERT INTO weapons (weaponid,weaponname,damage,level) VALUES (901,NULL,3,0)");
// Maintenance task 81: mounts, companions and drinks, what the modules keep for them and who owns what, as they are, at their worst, or changed meanwhile.
file_put_contents('crawl-things.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$state = (string)($_GET["state"] ?? ""); $of = (string)($_GET["of"] ?? ""); $w = str_repeat("W", 50); $l = str_repeat("W", 120); $m = "`4<b>" . substr($l, 0, 115);
$run = static fn (string $sql, array $with = []) => $pdo->prepare($sql)->execute($with);
// The player is under the bans that the pages of maintenance task 77 show, which are off for this.
if ($state === "player") { $run("DELETE FROM bans"); $run("REPLACE INTO module_userprefs (modulename,setting,userid,value) VALUES (\'drinks\',\'canedit\',2,\'1\')"); }
if (in_array($state, ["again", "worst", "off"], true)) {
  foreach (["mounts", "companions", "drinks", "module_objprefs"] as $table) { $run("DELETE FROM $table"); $run("INSERT INTO $table SELECT * FROM crawl_$table"); }
  $run("UPDATE accounts a JOIN crawl_owners o ON a.acctid=o.acctid SET a.hashorse=o.hashorse,a.bufflist=o.bufflist,a.companions=o.companions,a.gems=o.gems,a.goldinbank=o.goldinbank"); $run("DELETE FROM accounts WHERE login LIKE \'crawlown%\'");
  $run("UPDATE modules SET active=? WHERE modulename=\'cities\'", [$state === "off" ? 0 : 1]);
}
if ($state === "worst") {
  $run("UPDATE mounts SET mountname=?,mountdesc=?,mountcategory=?,mountcostgems=2147483647,mountcostgold=2147483647,mountfeedcost=2147483647,mountdkcost=2147483647,mountforestfights=-2147483648,newday=?,recharge=?,partrecharge=?,mountlocation=? WHERE mountid=1", [$w, $l, $w, $l, $m, $l, str_repeat("W", 25)]);
  $buff = ["name" => $w, "rounds" => "100000", "schema" => "mounts", "atkmod" => "123456789.123456789", "defmod" => "0.000001", "regen" => "-123456", "minioncount" => "1000", "minbadguydamage" => "1", "maxbadguydamage" => "123456789", "lifetap" => "12345", "damageshield" => "1234", "badguydmgmod" => "0.00001", "badguyatkmod" => "0.00001", "badguydefmod" => "0.00001", "roundmsg" => $l, "wearoff" => $m, "effectmsg" => $l, "effectnodmgmsg" => $l, "effectfailmsg" => $m];
  $run("UPDATE mounts SET mountbuff=? WHERE mountid=1", [serialize($buff)]);
  for ($n = 1; $n < 8; $n++) $run("INSERT INTO accounts (login,name,password,superuser,emailaddress,lastip,uniqueid,regdate,restorepage,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd,hashorse) VALUES (?,?,\'x\',0,\'\',\'\',?,NOW(),\'\',\'\',\'a:0:{}\',\'\',\'\',\'a:0:{}\',\'\',\'\',\'\',NOW(),NOW(),NOW(),1)", ["crawlown$n", str_repeat("W", 24) . $n, "crawlown$n"]);
  $run("UPDATE companions SET name=?,category=?,description=?,companioncostgems=2147483647,companioncostgold=2147483647,companioncostdks=127,maxhitpoints=1000000,maxhitpointsperlevel=1000000,attack=1000000,defense=1000000,jointext=?,dyingtext=?,companionlocation=? WHERE companionid=1", [$w, $w, $l, $l, $m, str_repeat("W", 25)]);
  $run("UPDATE drinks SET name=?,remarks=?,costperlevel=2147483647,buffname=?,buffroundmsg=?,buffwearoff=?,buffeffectmsg=?,buffeffectnodmgmsg=?,buffeffectfailmsg=?,buffatkmod=\'999999.999999\',buffdmgshield=\'999999.999999\',buffrounds=127 WHERE drinkid=1", [substr($w, 0, 25), $l, $w, str_repeat("W", 75), str_repeat("W", 75), $l, $l, $m]);
}
if ($state === "meanwhile") {
  $t = "Theirs " . bin2hex(random_bytes(4)); $e = strtolower($l);
  if ($of === "mount") { $buff = unserialize($pdo->query("SELECT mountbuff FROM mounts WHERE mountid=1")->fetchColumn()); $run("UPDATE mounts SET mountname=?,mountcostgems=99,newday=?,mountcategory=?,mountbuff=? WHERE mountid=1", [$t . str_repeat("w", 35), $e, strtolower($w), serialize(["rounds" => "77", "atkmod" => "1.7", "roundmsg" => "<i>`4" . substr($e, 0, 115)] + $buff)]); $run("REPLACE INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (\'cities\',\'mounts\',\'extratravel\',1,\'9\')"); }
  if ($of === "companion") $run("UPDATE companions SET name=?,maxhitpoints=77,dyingtext=? WHERE companionid=1", [$t . str_repeat("w", 35), $e]);
  if ($of === "drink") { $run("UPDATE drinks SET name=?,costperlevel=77,buffrounds=77,buffroundmsg=? WHERE drinkid=1", [$t . str_repeat("w", 10), substr($e, 0, 75)]); $run("REPLACE INTO module_objprefs (modulename,objtype,setting,objid,value) VALUES (\'cities\',\'drinks\',\'servedcapital\',1,\'0\')"); }
}
if (in_array($state, ["again", "worst"], true)) {
  $run("INSERT INTO mounts (mountid,mountname,mountdesc,mountcategory,mountbuff,mountactive,newday,recharge,partrecharge,mountlocation) VALUES (91,\'\',NULL,\'\',\'broken\',1,\'\',\'\',\'\',\'all\')");
  $run("INSERT INTO companions (companionid,name,category,description,abilities,companionactive,jointext,dyingtext) VALUES (91,\'`4 \',\'\',\'\',\'broken\',1,\'\',\'\')");
  $run("INSERT INTO drinks (drinkid,name,active,costperlevel,hpchance,turnchance,alwayshp,alwaysturn,drunkeness,harddrink,hpmin,hpmax,hppercent,turnmin,turnmax,remarks,buffname,buffrounds,buffroundmsg,buffwearoff,buffatkmod,buffdefmod,buffdmgmod,buffdmgshield,buffeffectfailmsg,buffeffectnodmgmsg,buffeffectmsg) VALUES (91,\'\',1,0,0,0,0,0,0,0,0,0,0,0,0,\'\',\'\',0,\'\',\'\',\'-1\',\'\',\'\',\'\',\'\',\'\',\'\')");
}
echo "ok";');
foreach (['mounts','companions','drinks','module_objprefs'] as $table) db_query("CREATE TABLE crawl_$table AS SELECT * FROM $table");
db_query("CREATE TABLE crawl_owners AS SELECT acctid,hashorse,bufflist,companions,gems,goldinbank FROM accounts");
// Maintenance task 82: titles, taunts, the filter's two lists and the players' titles, as they are, at their worst, or changed meanwhile.
file_put_contents('crawl-words.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$state = (string)($_GET["state"] ?? ""); $of = (string)($_GET["of"] ?? ""); $w = str_repeat("W", 25); $l = str_repeat("W", 120);
$run = static fn (string $sql, array $with = []) => $pdo->prepare($sql)->execute($with);
$list = static function (string $nasty, string $good) use ($run): void { $run("DELETE FROM nastywords"); $run("INSERT INTO nastywords (words,type) VALUES (?,\'nasty\'),(?,\'good\')", [$nasty, $good]); };
if ($state === "again" || $state === "worst") {
  foreach (["titles", "taunts"] as $table) { $run("DELETE FROM $table"); $run("INSERT INTO $table SELECT * FROM crawl_$table"); }
  $run("INSERT INTO titles (titleid,dk,ref,male,female) VALUES (901,-5,\'\',\'`4 \',\'\')"); $run("INSERT INTO taunts (tauntid,taunt,editor) VALUES (901,\'100% <b>sure</b>, says %W.\',NULL)");
  $list("*orc* gob* troll ogre", "torch force"); $run("UPDATE settings SET value=\'1\' WHERE setting=\'soap\'"); $run("DROP TRIGGER IF EXISTS crawl_stop");
}
if ($state === "worst") {
  $run("UPDATE titles SET dk=2147483647 WHERE titleid=5"); $run("UPDATE titles SET male=?,female=? WHERE titleid IN (1,5)", [$w, "`4<b>" . substr($w, 0, 20)]);
  $run("UPDATE taunts SET taunt=?,editor=? WHERE tauntid=1", ["`4<b>" . str_repeat("W", 2000) . " %W revenge", str_repeat("W", 50)]);
  $list("*orc* " . $l . " *" . strtolower($l) . "* " . implode(" ", array_map(static fn (int $n): string => "word$n", range(1, 200))), "torch force " . strtolower($l));
}
if ($state === "meanwhile") { $t = bin2hex(random_bytes(4)); if ($of === "title") $run("UPDATE titles SET dk=dk+9,male=?,female=? WHERE titleid=1", [$t . str_repeat("w", 17), "<i>`4" . $t . str_repeat("w", 12)]); else $run("UPDATE taunts SET taunt=? WHERE tauntid=1", [$t . strtolower($l) . "<i>`4" . $l]); }
if ($state === "missing") $run("DELETE FROM titles WHERE dk<=0");
if ($state === "stop" || $state === "go") {
  $run("DELETE FROM titles"); $run("INSERT INTO titles SELECT * FROM crawl_titles"); $run("DROP TRIGGER IF EXISTS crawl_stop"); $run("DELETE FROM accounts WHERE login=\'crawllong\'"); $run("UPDATE accounts SET dragonkills=1,title=\'Nobody\',ctitle=\'\' WHERE acctid<4");
  $run("INSERT INTO accounts (login,name,title,dragonkills,password,superuser,emailaddress,lastip,uniqueid,regdate,restorepage,badguy,companions,allowednavs,specialmisc,bufflist,dragonpoints,prefs,donationconfig,laston,lasthit,lastmotd) VALUES (\'crawllong\',?,\'No\',1,\'x\',0,\'\',\'\',\'crawllong\',NOW(),\'\',\'\',\'a:0:{}\',\'\',\'\',\'a:0:{}\',\'\',\'\',\'\',NOW(),NOW(),NOW())", ["No " . str_repeat("W", 57)]);
  if ($state === "stop") $run("CREATE TRIGGER crawl_stop BEFORE UPDATE ON accounts FOR EACH ROW IF NEW.title=\'Page\' THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT=\'stop\'; END IF");
}
if ($state === "broken") $list("*orc* ( bad[ + " . $l . ") x?", "torch"); if ($state === "off") $run("UPDATE settings SET value=\'0\' WHERE setting=\'soap\'");
echo "ok";');
foreach (['titles','taunts'] as $table) db_query("CREATE TABLE crawl_$table AS SELECT * FROM $table");
// Maintenance task 82b: messages, polls, bounties and texts to translate, as they are, at their worst, changed meanwhile, or none.
file_put_contents('crawl-notices.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$state = (string)($_GET["state"] ?? ""); $of = (string)($_GET["of"] ?? ""); $worst = $state === "worst"; $w = str_repeat("W", 200); $h = str_repeat("W", 1000);
$run = static fn (string $sql, array $with = []) => $pdo->prepare($sql)->execute($with); $ago = static fn (int $days): string => date("Y-m-d H:i:s", time() - $days * 86400);
if (in_array($state, ["again", "worst", "none"], true)) foreach (["motd", "pollresults", "bounty", "untranslated", "translations"] as $table) $run("DELETE FROM $table");
if ($state === "again" || $worst) {
  // The worst settings have a language of their own, in which nothing would wait.
  $run("UPDATE settings SET value=\'en\' WHERE setting=\'defaultlanguage\'");
  $run("INSERT INTO motd (motditem,motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (901,?,?,?,0,1),(902,?,?,?,1,1)", [$worst ? "`4<" . substr($w, 0, 197) : "The bridge is open", $worst ? "<b>`4" . $h : "Cross it at `^dawn`0.", $ago(3),
    $worst ? $w : "Which festival?", serialize(["body" => $worst ? $h : "Choose.", "opt" => $worst ? [$w, "<b>`4" . $w, "", $w, ""] : ["Harvest", "Frost", "", "", ""]]), $ago(9)]);
  $run("INSERT INTO pollresults (choice,account,motditem) VALUES (0,3,902),(1,2,902)");
  $gold = $worst ? 499999999 : 900;
  foreach ([[2, 0, 0, 0, 1], [2, 3, 0, 0, 0], [3, 2, 0, 0, 0], [888888, 888889, 0, 0, 5], [2, 0, 1, 3, 9], [3, 0, 1, 0, 40], [2, 0, 1, 888888, 60]] as [$target, $setter, $status, $winner, $days])
    $run("INSERT INTO bounty (amount,target,setter,setdate,status,winner,windate) VALUES (?,?,?,?,?,?,?)", [$gold, $target, $setter, $ago($days), $status, $winner, $status ? $ago($days - 1) : null]);
  $run("INSERT INTO bounty (amount,target,setter,setdate,status) VALUES (5,3,2,?,0)", [date("Y-m-d H:i:s", time() + 7200)]);
  if ($worst) for ($n = 0; $n < 200; $n++) $run("INSERT INTO bounty (amount,target,setter,setdate,status) VALUES (1,2,0,?,0)", [$ago(2)]);
  $part = $worst ? str_repeat("W", 255) : "crawlpart";
  foreach ([[$part, "You have %s gold."], [$part, "`4A torch`0 burns.`n"], [$part, $worst ? "<b>" . substr(str_repeat("Some words of it, " . str_repeat("W", 60) . " ", 800), 0, 60000) : "Two\nlines"], ["zcrawl", "The last one"]] as [$ns, $text]) $run("INSERT INTO untranslated (intext,language,namespace) VALUES (?,\'en\',?)", [$text, $ns]);
  for ($n = 0; $n < 40; $n++) $run("INSERT INTO translations (language,uri,intext,outtext,author,version) VALUES (\'en\',?,?,?,?,\'\')", [$part, "Done " . sprintf("%02d", $n), $worst ? $w : "Fait $n", $worst ? substr($w, 0, 50) : "CrawlAdmin"]);
}
if ($state === "meanwhile") { $t = bin2hex(random_bytes(4)); if ($of === "message") $run("UPDATE motd SET motdtitle=?,motdbody=? WHERE motditem=901", [$t . "<i>`4" . substr($w, 0, 150), $t . "<i>`4" . $h]); else $run("UPDATE translations SET outtext=? WHERE intext=\'Done 00\'", [$t . "<i>`4" . $h]); }
echo "ok";');
// And with nothing on any of them.
file_put_contents('crawl-none.php', '<?php define("RESURRECTION_ENTRY", true); require "dbconnect.php"; [$host, $port] = explode(":", $DB_HOST . ":3306"); $pdo = new PDO("mysql:host=$host;port=$port;dbname=$DB_NAME", $DB_USER, $DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("UPDATE accounts SET donation=0,donationspent=0,lastip=\'\',uniqueid=\'\'");
foreach (["commentary", "moderatedcomments", "criersboard", "criersboard_reports", "criersboard_audit", "petitions", "bans"] as $table) $pdo->exec("DELETE FROM $table"); $pdo->exec("DELETE FROM module_userprefs WHERE modulename=\'gallery\'"); $pdo->exec("UPDATE accounts SET bio=\'\',biotime=NULL"); echo "ok";');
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
    if len(result['parts']) < 1900:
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
