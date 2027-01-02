#!/usr/bin/env python3
"""A name in a line, and the list of players while one is written, in a browser (maintenance task 100; docs/UI-DESIGN-SPEC.md, "Commentary").

- The feed, Replies and the inn with the drawing's players and lines at 320, 390, 768 and 1366 wide: the names, "Named you", what a name opens, every control a target of 44px on the phones that a
  finger on its middle reaches, nothing wider than the page, and no message in the console.
- The list in the feed's box, a place's and a reply's at each width, by touch on the phones: where it stands, that the phone's bar doesn't cover it, its rows, what a screen reader is told, and what taking
  one leaves in the box.
- Each key; a key that comes before the answer, an answer that comes late or isn't one; the box's 280 letters; a closed place, which has none; and the page without fetch and without a script.

It asks no page for leave: every page is opened by its link, without the crawl's header that passes the game's navigation check.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's evidence doc. What the pages say is in
tests/tooling/test_post_names_http.py. It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/names.js looks). With RZ_SHOTS, a folder, it leaves a
picture of each page there.

    python3 tests/browser/names.py [--tree DIR] [--out FILE] [--parts 320,390,768,1366,keys,rest]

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

CRAWLER = Path(__file__).resolve().parent / 'names.js'
# The drawing's seven players, accounts 4 to 10, in its clan, with what they said.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>0,'comment_post_limit'=>1000] as $k=>$v) savesetting($k, (string)$v);
$ago = static fn (float $minutes): string => date('Y-m-d H:i:s', time() - (int)($minutes * 60));
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (1,?,?,?,?)', true, ['Ember of the North','EMBER','','']);
$who = [];
foreach ([['NameRowan','Yeoman','Rowan','Human',1,10,1],['NameMaren','Page','Maren','Elf',1,10,1],['NameBrannock','Knight','Brannock','Dwarf',1,10,1],['NameHespera','Baroness','Hespera','Human',0,0,1],['NameOswin','Farmboy','Oswin','Dwarf',0,0,0],['NameCorwin','Yeoman','Corwin','Elf',0,0,0],['NameBrienne','Farmgirl','Brienne','Human',0,0,0]] as $n=>[$login,$title,$name,$race,$clan,$rank,$kills]) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login).'@example.invalid');
  if ($id !== $n + 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query('UPDATE accounts SET name=?,title=?,race=?,clanid=?,clanrank=?,prefs=?,specialty=?,lastnewday=?,lasthit=?,laston=?,alive=1,hitpoints=82,maxhitpoints=96,level=8,experience=4980,gold=1247,gems=6,turns=14,attack=16,defense=16,weapon=?,armor=?,dragonkills=?,dragonpoints=?,donation=100,restorepage=?,allowednavs=? WHERE acctid=?', true,
    ["$title $name`0",$title,$race,$clan,$rank,'a:0:{}','MP',$day,$now,$ago(600 + $n),'Broadsword','Chain Mail',$kills,$kills ? 'a:1:{i:0;s:2:"ff";}' : 'a:0:{}','village.php','a:0:{}',$id]);
  $who[$name] = $id;
}
db_query('DELETE FROM commentary');
$says = static function (string $section, string $name, string $words, float $minutes, array $calls = [], array $post = [0, 0]) use ($who, $ago): array {
  db_query('INSERT INTO commentary (section,author,comment,postdate,parent,answered) VALUES (?,?,?,?,?,?)', true, [$section, $who[$name], $words, $ago($minutes), ...$post]);
  $line = (int)db_insert_id();
  foreach ($calls as $called) db_query('INSERT INTO commentary_names (commentid,acctid,name) VALUES (?,?,?)', true, [$line, $who[$called], $called]);
  return [$line, $who[$name]];
};
$likes = static function (array $line, int $count, bool $rowan = false) use ($who): void { for ($n = 0; $n < $count; $n++) db_query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,?)', true, [$line[0], $rowan && $n === 0 ? $who['Rowan'] : 900000 + $n, date('Y-m-d H:i:s')]); };
for ($n = 0; $n < 26; $n++) $says(['village','inn','gardens'][$n % 3], ['Hespera','Oswin'][$n % 2], "An older word, number $n.", 2000 - $n);
$a = $says('at-forest','Rowan','Looking for two for the hunt at dusk. Level 8 and up. Bring your own potions.',61); $likes($a, 3);
$says('at-forest','Corwin','I am in. Level 9, and I have potions.',30,[],$a);
$likes($says('gardens','Corwin','@Maren!',90,['Maren']), 12);
$b = $says('inn','Hespera','Who took my chair?',42); $likes($b, 3, true);
$likes($says('inn','Brannock','Ask @Rowan. He was in it at noon.',15,['Rowan'],$b), 2);
$likes($says('village','Oswin','Is it true that @Hespera has nine dragons?',12,['Hespera']), 1);
$likes($says('village','Maren','@Rowan, are you coming out with us? @Brannock has the lantern.',4,['Rowan','Brannock']), 2, true);
foreach ([0, 0, 0, 1] as $seen) db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (5,4,?,?,?,?)', true, ['Tonight', 'At the gate.', date('Y-m-d H:i:s'), $seen]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--parts', default='')
    args = parser.parse_args()
    os.environ['RZ_PARTS'] = args.parts
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-names.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or (not args.parts and len(steps) < 60) or not steps else 0)


if __name__ == '__main__':
    main()
