#!/usr/bin/env python3
"""Moderation in a browser (maintenance task 99; docs/UI-DESIGN-SPEC.md, "Moderation").

- The four tabs, what opens under "Take It Down", and the page a post's dots open, at 320, 390, 768 and 1366 wide: what stands over what, nothing wider than the page, every target
  of 44px on the phones, and no message in the console.
- "Take It Down" opened with Enter, its box with the focus, closed by Cancel with the focus back; the dots gone through with Tab and closed with Escape; a press that is refused, with
  what was typed and ticked kept; "Take Down 2"; "Keep It", "Put It Back" and "Let Them Write Again".
- Everything Said's bar on a page of 25 lines, at 320 and 390x844 and 1366x900, with a script and without: with nothing ticked no box that asks why; with the first line ticked the
  box and both buttons on the screen, the buttons in one row (at 320 they may stand one over the other); nothing that gets the focus behind it; and the box with what is wrong after
  an empty reason. Its 36 lines are there when that part is run.
- The same without scripts.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's evidence doc. What the pages say is in
tests/tooling/test_staffs_side_http.py. It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/moderation.js looks). With RZ_SHOTS, a folder,
it leaves a picture of each page there.

    python3 tests/browser/moderation.py [--tree DIR] [--out FILE] [--parts 320,390,768,1366,bar,keys,bare]

Each part can run alone, on a database of its own, so they can run at the same time.

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'moderation.js'
# The drawing's own players, 4 to 13, with what they said, what they put on their pages and what was reported of both; the administrator, who is Farmboy Keeper.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>0,'comment_post_limit'=>1000,'villagename'=>'Degolburg'] as $k=>$v) savesetting($k, (string)$v);
$ago = static fn (float $minutes): string => date('Y-m-d H:i:s', time() - (int)($minutes * 60));
db_query("UPDATE accounts SET name='Farmboy Keeper',title='Farmboy' WHERE acctid=1");
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (1,?,?,?,?)', true, ['Ember of the North','EMBER','','']);
$who = [];
foreach ([['Wystan','Knight','Troll',0],['Ysolde','Farmgirl','Human',0],['Tamsin','Farmgirl','Human',0],['Garrick','Duke','Human',0],['Maren','Page','Elf',0],['Corwin','Yeoman','Elf',0],['Oswin','Farmboy','Dwarf',0],['Linnet','Farmgirl','Elf',0],['Rowan','Yeoman','Human',1],['Hespera','Baroness','Human',0]] as [$name,$title,$race,$clan]) {
  $id = $who[$name] = resurrection_create_account('Mod'.$name, 'Synthetic crawl player password', 'mod'.strtolower($name).'@example.invalid');
  db_query('UPDATE accounts SET name=?,title=?,race=?,clanid=?,clanrank=?,uniqueid=?,specialty=?,lastnewday=?,lasthit=?,laston=?,alive=1,hitpoints=50,maxhitpoints=50,level=8,dragonkills=1,dragonpoints=?,prefs=?,restorepage=?,allowednavs=? WHERE acctid=?', true,
    ["$title $name",$title,$race,$clan,$clan ? 20 : 0,'browser'.$name,'MP',$day,$now,$ago(600),'a:1:{i:0;s:2:"ff";}','a:0:{}','village.php','a:0:{}',$id]);
}
foreach (['commentary','petitions','mail'] as $table) db_query('DELETE FROM ' . $table);
db_query("INSERT INTO petitions (author,date,status,body,pageinfo,ip,id) VALUES (?,?,0,?,'','127.0.0.1','crawl')", true, [$who['Oswin'],$ago(2),"[charname] Oswin\n[description] I am stuck in the forest."]);
db_query("INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (?,1,'A word','Good evening.',?,0)", true, [$who['Maren'],$ago(9)]);
$says = static function (string $section, string $name, string $words, float $minutes, int $post = 0) use ($who, $ago): int {
  db_query('INSERT INTO commentary (section,author,comment,postdate,parent,answered) VALUES (?,?,?,?,?,?)', true, [$section,$who[$name],$words,$ago($minutes),$post,$post === 0 ? 0 : (int)db_query('SELECT author FROM commentary WHERE commentid=?', true, [$post])[0]['author']]);
  return (int)db_insert_id();
};
$swords = $says('village','Wystan','Buy my swords, you fools. WWW dot cheap swords.',125);
$asks = $says('inn','Oswin','How do I get past Mireraband? He keeps flattening me.',70);
$says('gardens','Linnet',':sits by the hedge.',62);
$says('at-forest','Wystan','Swords. Cheap. Ask me.',55);
$learn = $says('inn','Corwin','Then learn to fight.',40,$asks);
$says('village','Rowan','Two minutes. I need to see the healer.',20);
foreach ([[$swords,'Ysolde','He says it in every place.',120],[$swords,'Tamsin','',110],[$learn,'Oswin','Mean for no reason.',38]] as [$line,$by,$why,$minutes]) db_query('INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', true, [$line,$who[$by],$why,$ago($minutes)]);
$page = static function (string $name, string $motto, string $words, array $links, float $minutes, int $off = 0) use ($who, $ago): void {
  db_query('INSERT INTO account_pages (acctid,motto,mottoblocked,link1,link2,changed) VALUES (?,?,?,?,?,?)', true, [$who[$name],$motto,$off,$links[0] ?? '',$links[1] ?? '',$ago($minutes)]);
  db_query('UPDATE accounts SET bio=?,biotime=? WHERE acctid=?', true, [$words,$words === '' ? null : $ago($minutes),$who[$name]]);
};
$page('Garrick','Ember are cowards',"Twelve dragons. Nobody here comes close, least of all the healer's little friends.",['https://garrick.example/wall-of-shame'],65);
$page('Hespera','Nine down. One to go.','I hunt dragons and collect good chairs.',['https://hespera.example','https://hespera.example/chairs'],190);
$page('Rowan','','Keeps the forest road clear. Ask me about the Haberdashery.',[],2900);
$page('Oswin','`iBlocked for inappropriate usage`i','',[],5800,1);
db_query('INSERT INTO account_page_reports (acctid,reporter,reason,reportdate,closed,`was`) VALUES (?,?,?,?,0,?)', true, [$who['Garrick'],$who['Maren'],'The link is a list of names.',$ago(90),json_encode(['motto'=>'Ember are thieves and cowards','words'=>"Twelve dragons. Nobody here comes close, least of all the healer's little friends.",'links'=>['https://garrick.example/wall-of-shame']])]);
db_query('INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,1,?,?,?)', true, [$who['Oswin'],$ago(5800),'Not in here.',json_encode(['motto'=>'Dwarves only.'])]);
db_query('INSERT INTO moderatedpages (acctid,moderator,moddate,reason,parts) VALUES (?,1,?,?,?)', true, [$who['Garrick'],$ago(5),'No lists of names.',json_encode(['motto'=>'Ember are liars','links'=>['https://garrick.example/list']])]);
$copy = static fn (int $id, string $section, string $name, string $title, string $words, float $minutes): string => serialize(['commentid'=>$id,'section'=>$section,'author'=>$who[$name],'comment'=>$words,'postdate'=>$ago($minutes),'parent'=>0,'name'=>"$title $name",'login'=>'Mod'.$name,'clanrank'=>0,'clanshort'=>null]);
db_query('INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author,byauthor,reason,banned) VALUES (1,?,?,9001,?,0,?,1)', true, [$ago(0.3),$copy(9001,'village','Wystan','Knight','Swords here. Best swords.',200),$who['Wystan'],"It broke the game's rules."]);
db_query('INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author,byauthor) VALUES (?,?,?,9002,?,1)', true, [$who['Corwin'],$ago(125),$copy(9002,'inn','Corwin','Yeoman','Go cry to Cedrik about it.',130),$who['Corwin']]);
db_query('INSERT INTO moderatedcomments (moderator,moddate,comment,commentid,author,byauthor) VALUES (1,?,?,9003,?,0)', true, [$ago(4000),$copy(9003,'gardens','Linnet','Farmgirl','An old one, from before anybody said why.',4100),$who['Linnet']]);
"""

# For "bar": lines enough to fill a page of 25 and begin a second, at a place of their own.
MANY = r"""
for ($n = 1; $n <= 36; $n++) $says('waiting', $n % 2 ? 'Rowan' : 'Linnet', "Line $n of many, said while we wait.", 900 - $n);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--parts', default='')
    args = parser.parse_args()
    os.environ['RZ_PARTS'] = args.parts
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-moderation.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED + (MANY if not args.parts or 'bar' in args.parts.split(',') else ''))
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or (not args.parts and len(steps) < 90) or not steps else 0)


if __name__ == '__main__':
    main()
