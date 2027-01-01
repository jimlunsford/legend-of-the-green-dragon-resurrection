#!/usr/bin/env python3
"""The feed in a browser (maintenance task 97; docs/UI-DESIGN-SPEC.md, "The feed").

- The button on a desktop and the tab on a phone, on the village, a fight, the mail and the feed itself: the order, the number, the marked one, and that the page the player
  left is there again.
- The four tabs at 320, 390, 768 and 1366 wide: every control a target of 44px on the phones, nothing wider than the page, and no message in the console.
- A heart and "See All" in place; the dots opened with Enter, gone through with Tab and closed with Escape; a reply that is being written while another player posts, likes and
  answers; a player's page and the way back to the tab.
- "New messages have stopped coming in." after fifteen minutes, a refusal and no network, over the posts, with Refresh; and no address asked for from Following names a post or
  a player.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's evidence doc. What the pages say is in
tests/tooling/test_feed_http.py. It needs what tests/browser/tap_targets.py needs and uses its harness (tests/browser/feed.js looks). With RZ_SHOTS, a folder, it leaves a
picture of each page there.

    python3 tests/browser/feed.py [--tree DIR] [--out FILE] [--parts 320,390,768,1366,comes,stops,rest]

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

CRAWLER = Path(__file__).resolve().parent / 'feed.js'
# Six more accounts, 4 to 9, and a clan: the reader, who follows two of them, four who talk at six places, and one who is dead.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'forestchance'=>0,'comment_post_limit'=>1000] as $k=>$v) savesetting($k, (string)$v);
$ago = static fn (float $minutes): string => date('Y-m-d H:i:s', time() - (int)($minutes * 60));
db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (1,?,?,?,?)', true, ['Ember of the North','EMBER','','']);
foreach ([['FeedRowan','Yeoman','Rowan','Human',1,10,82],['FeedMaren','Page','Maren','Elf',1,10,50],['FeedCorwin','Yeoman','Corwin','Elf',0,0,50],['FeedBrannock','Knight','Brannock','Dwarf',1,10,50],['FeedHespera','Baroness','Hespera','Human',0,0,50],['FeedDead','Farmboy','Oswin','Dwarf',0,0,0]] as $n=>[$login,$title,$name,$race,$clan,$rank,$hp]) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login).'@example.invalid');
  if ($id !== $n + 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query('UPDATE accounts SET name=?,title=?,race=?,clanid=?,clanrank=?,prefs=?,specialty=?,lastnewday=?,lasthit=?,laston=?,alive=?,hitpoints=?,maxhitpoints=96,level=8,experience=4980,gold=1247,gems=6,turns=14,attack=16,defense=16,weapon=?,armor=?,dragonkills=1,dragonpoints=?,restorepage=?,allowednavs=? WHERE acctid=?', true,
    ["$title $name",$title,$race,$clan,$rank,'a:0:{}','MP',$day,$now,$ago(600),$hp > 0 ? 1 : 0,$hp,'Broadsword','Chain Mail','a:1:{i:0;s:2:"ff";}',$hp > 0 ? 'village.php' : 'shades.php','a:0:{}',$id]);
}
db_query('DELETE FROM commentary');
$who = ['Rowan'=>4,'Maren'=>5,'Corwin'=>6,'Brannock'=>7,'Hespera'=>8];
$says = static function (string $section, string $name, string $words, float $minutes, array $post = [0, 0]) use ($who, $ago): array {
  db_query('INSERT INTO commentary (section,author,comment,postdate,parent,answered) VALUES (?,?,?,?,?,?)', true, [$section, $who[$name], $words, $ago($minutes), ...$post]);
  return [(int)db_insert_id(), $who[$name]];
};
$likes = static function (array $line, int $count, bool $rowan = false): void { for ($n = 0; $n < $count; $n++) db_query('INSERT INTO commentary_likes (commentid,acctid,likedate) VALUES (?,?,?)', true, [$line[0], $rowan && $n === 0 ? 4 : 900000 + $n, date('Y-m-d H:i:s')]); };
for ($n = 0; $n < 30; $n++) $says(['village','inn','gardens'][$n % 3], ['Hespera','Brannock'][$n % 2], "An older word, number $n.", 2000 - $n);
$a = $says('inn','Hespera','Nine dragons now. The tenth is the last one, then I hang up the staff and open a shop.',180); $likes($a, 9, true); $likes($says('inn','Brannock','You said that at seven.',120,$a), 7);
$likes($says('gardens','Corwin',':`3whispers, "`#Quiet tonight.`3"',60), 1);
$likes($says('inn','Hespera','Seth, play the one about the dragon.',55), 3);
$likes($says('village','Maren','The forest is thick with giants tonight. Watch your step.',42), 5);
$likes($says('village','Brannock','Good. My hammer was getting bored.',38), 4, true);
$likes($says('village','Rowan',':sharpens a broadsword on the well.',34), 2);
$likes($says('inn','Brannock',':drops a boot on the table.',30), 2);
$likes($says('inn','Maren','Cedrik, an ale for the dwarf before he breaks something.',26), 6, true);
$b = $says('at-forest','Rowan','Looking for two for the hunt at dusk. Level 8 and up. Bring your own potions.',25); $likes($b, 3);
$likes($says('at-forest','Corwin',"I'm in. Level 9, and I have potions.",18,$b), 1, true); $likes($says('at-forest','Brannock',"You'll want a hammer.",15,$b), 2); $likes($says('at-forest','Maren',"I'm already at the gate.",12,$b), 1);
$c = $says('village','Maren','Rowan, are you coming out with us?',9); $likes($c, 1); $likes($says('village','Rowan','Two minutes. I need to see the healer.',7,$c), 1);
$says('shade','Hespera','Said where nobody living hears it.',5);
foreach ([5, 7] as $followed) db_query('INSERT INTO account_follows (follower,followed,followdate) VALUES (4,?,?)', true, [$followed, date('Y-m-d H:i:s')]);
db_query('INSERT INTO account_feed (acctid,repliesseen) VALUES (4,(SELECT MIN(commentid) FROM commentary WHERE answered=4))');
foreach ([0, 0, 0, 1] as $seen) db_query('INSERT INTO mail (msgfrom,msgto,subject,body,sent,seen) VALUES (5,4,?,?,?,?)', true, ['Tonight', 'At the gate.', date('Y-m-d H:i:s'), $seen]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    parser.add_argument('--parts', default='')
    args = parser.parse_args()
    os.environ['RZ_PARTS'] = args.parts
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-feed.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or (not args.parts and len(steps) < 60) or not steps else 0)


if __name__ == '__main__':
    main()
