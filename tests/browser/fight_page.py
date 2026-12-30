#!/usr/bin/env python3
"""The fight page in a browser (maintenance task 52; docs/UI-DESIGN-SPEC.md, "The fight page").

- F, R and 1 press the page's own buttons: one POST each, to that button's address with its own token. Nothing happens with
  Alt, Ctrl or the Command key, or while typing; a key held down presses once, on the page after it too.
- A double tap, or a second button, while the next page loads sends one form. The page the browser's Back gives, and one it
  brings back whole, has buttons that work.
- The first screen, with one foe and a round of two lines: at 390 x 844 the round's lines end above the bar, which stands
  over the tabs; at 1280 x 650 the cards, the bar and the lines all show. At 390 x 470 the bar stands in the page.
- Nothing scrolls sideways, no Content Security Policy message, and with scripts off every button still works.
- With a module that gives gold as each page ends, on a phone, with scripts off and on: the first press of every kind of
  round counts, in the forest, on the road, with a master and with a player, and so does the attack that begins the last
  (maintenance task 89).

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the
task's evidence doc. The markup and the scripts' rules are in tests/tooling/test_fight_page_http.py and test_ui_battle.py.
It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/fight-page.js presses).

    python3 tests/browser/fight_page.py [--tree DIR] [--out FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'fight-page.js'
# The crawl's player (account 2) in a forest fight with one foe that lasts, with special abilities and automatic fighting.
SEED = r"""
foreach (['autofight'=>1,'autofightfull'=>1] as $k=>$v) savesetting($k, (string)$v);
$foe = db_query("SELECT * FROM creatures WHERE creatureid=304")[0];
$foe = ['creatureid'=>304,'creaturename'=>$foe['creaturename'],'creaturelevel'=>8,'creatureweapon'=>$foe['creatureweapon'],'creaturelose'=>'','creaturewin'=>'','creaturegold'=>1,'creatureexp'=>1,
  'creaturehealth'=>90000,'creaturemaxhealth'=>90000,'creatureattack'=>8,'creaturedefense'=>8,'creatureaiscript'=>'','playerstarthp'=>90000,'diddamage'=>0,'dead'=>false,'istarget'=>true];
db_query("UPDATE accounts SET hitpoints=90000,maxhitpoints=90000,attack=16,defense=16,level=8,badguy=?,companions='a:0:{}',bufflist='a:0:{}' WHERE acctid=2", true,
  [serialize(['enemies'=>[$foe],'options'=>['type'=>'forest','maxattacks'=>4,'didsurprise'=>1,'encounter'=>str_repeat('ab',16)]])]);
// The module that gives gold as a page ends, once its setting is on, and whose own page stores a fight of each kind.
file_put_contents('modules/crawlgold.php', <<<'CODE'
<?php
function crawlgold_getmoduleinfo(){ return ['name'=>'Crawl Gold','version'=>'1','author'=>'Tests','category'=>'Tests']; }
function crawlgold_dohook($hook, $args){ global $session; if (getsetting('crawl_gold', 0) && !empty($session['user']['acctid'])) $session['user']['gold'] += 7; return $args; }
function crawlgold_run(){
	global $session;
	$kind = httpget('kind');
	savesetting('crawl_gold', $kind === 'off' ? '0' : '1');
	$foe = db_query('SELECT * FROM creatures WHERE creatureid=304')[0];
	$foe = ['creatureid'=>304,'creaturename'=>$foe['creaturename'],'creaturelevel'=>8,'creatureweapon'=>$foe['creatureweapon'],'creaturelose'=>'','creaturewin'=>'','creaturegold'=>1,'creatureexp'=>1,
		'creaturehealth'=>90000,'creaturemaxhealth'=>90000,'creatureattack'=>8,'creaturedefense'=>8,'creatureaiscript'=>'','playerstarthp'=>90000,'diddamage'=>0,'dead'=>false,'istarget'=>true];
	$foes = $kind === 'targets' ? [$foe, ['istarget'=>false] + $foe] : [$foe];
	foreach (['hitpoints'=>90000,'maxhitpoints'=>90000,'attack'=>16,'defense'=>16,'level'=>8,'experience'=>99999,'seenmaster'=>0,'playerfights'=>10,'badguy'=>''] as $name => $value) $session['user'][$name] = $value;
	if (in_array($kind, ['forest', 'targets', 'road'], true)) $session['user']['badguy'] = serialize(['enemies'=>$foes,'options'=>['type'=>$kind === 'road' ? 'travel' : 'forest','maxattacks'=>4,'didsurprise'=>1,'encounter'=>str_repeat('ab',16)]]);
	db_query("UPDATE modules SET active=? WHERE modulename='cities'", true, [$kind === 'road' ? 1 : 0]);
	if ($kind === 'road') foreach (['paidcost'=>'1','destination'=>'Qexelcrag'] as $name => $value) set_module_pref($name, $value, 'cities');
	if ($kind === 'player') db_query("UPDATE accounts SET alive=1,hitpoints=90000,gold=70,experience=9000,pvpflag='2000-01-01 00:00:00',location=? WHERE login='CrawlFoe'", true, [$session['user']['location']]);
	page_header('Crawl Gold'); output('Ready.'); addnav('Go On', 'village.php'); page_footer();
}
CODE);
db_query("INSERT INTO modules (modulename,active,version,formalname) VALUES ('crawlgold',1,'1','Crawl Gold')");
db_query("INSERT INTO module_hooks (modulename,location,`function`,priority,whenactive) VALUES ('crawlgold','everyfooter','crawlgold_dohook',50,'')");
$victim = resurrection_create_account('CrawlFoe', 'Synthetic crawl player password', 'crawlfoe@example.invalid');
db_query("UPDATE accounts SET name='CrawlFoe',race='Elf',level=8,maxhitpoints=90000,attack=8,defense=8,weapon='Rusty Halberd',age=20,loggedin=0,laston='2020-01-01 00:00:00' WHERE acctid=?", true, [$victim]);
foreach ([['skill','9'],['uses','500']] as [$s,$v]) db_query("INSERT INTO module_userprefs (modulename,setting,userid,value) VALUES ('specialtymysticpower',?,2,?) ON DUPLICATE KEY UPDATE value=VALUES(value)", true, [$s,$v]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-fight-page.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 60 else 0)


if __name__ == '__main__':
    main()
