#!/usr/bin/env python3
"""The talk in a browser (maintenance tasks 55 and 96; docs/UI-DESIGN-SPEC.md, "Commentary" and "A place to talk").

- A post's buttons at 320, 390, 768 and 1366 wide: the heart changes in place, "See All" opens in place, the dots open, go round and close with the
  keyboard, and a reply that is being written is left alone while the feed comes in; no message in the console.
- A page that stays open: a comment comes in by itself with no mark and says "just now", every age moves on by the server's
  time, whatever this browser's clock says, and nothing is added to the list for it; Real Time and None stay as they are.
- The list keeps its size with the line "Before your last visit" in it, and "New messages are waiting." has a Refresh of its own.
- Every kind of row on a page whose own text is green: the words in the text color, the player's own name gold, a tag's letters
  green in a border of the rank's color, a typed color and a name's own codes as they are; one height for a post with one line
  of words at every width, and a name is a target of 44px on a phone.
- The gardens, the Veteran's Club and the inn's tables, with three comments: the box and Post on the first screen at 390 x 844,
  above the tabs, and the box with the newest post at 1280 x 650; the Talk tab leads to the heading; the preview has the words in the text color.
- Nothing scrolls sideways, no Content Security Policy message, and with scripts off a comment is still posted.

CI has no browser, so this is a local check, not a test (CLAUDE.md, "No test may skip in CI"); the result goes in the task's
evidence doc. What the pages say is in tests/tooling/test_talk_http.py. It needs what tests/browser/tap_targets.py needs and
uses its harness (tests/browser/talk.js looks).

    python3 tests/browser/talk.py [--tree DIR] [--out FILE]

Exit 0: every check passed; 1: a check failed; 2: it cannot run.
"""

import argparse
import os
from pathlib import Path
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parent))
import tap_targets  # noqa: E402

CRAWLER = Path(__file__).resolve().parent / 'talk.js'
# Seven more accounts, 4 to 10: a reader whose last page was an hour ago, one who reads Real Time and one who reads no time, a talker,
# a player with codes in their name and tag, one of no race, and the one who presses the post's buttons. The gardens, the club and the tables have three comments each,
# the village one of every kind, and the Message of the Day more than a page.
SEED = r"""
foreach (['gardenchance'=>0,'villagechance'=>0,'innchance'=>0,'comment_post_limit'=>100] as $k=>$v) savesetting($k, (string)$v);
$ago = static fn (float $minutes): string => date('Y-m-d H:i:s', time() - (int)($minutes * 60));
foreach ([[1,'Ember of the North','EMBER'],[2,'The Codes','`%AB']] as [$id,$name,$short]) db_query('INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc) VALUES (?,?,?,?,?)', true, [$id,$name,$short,'','']);
foreach ([['CrawlReader','Farmboy Reader','Human',1,10,'a:0:{}'],['CrawlReal','Farmboy Real','Human',0,0,'a:1:{s:9:"timestamp";i:1;}'],['CrawlNone','Farmboy None','Human',0,0,'a:1:{s:9:"timestamp";i:0;}'],
          ['CrawlTalker','Yeoman Talker','Elf',1,31,'a:0:{}'],['CrawlCodes','`@Green `4Rowan','Troll',2,20,'a:0:{}'],['CrawlBlob','Farmboy Blob','Horrible Gelatinous Blob',0,0,'a:0:{}'],['CrawlPresser','Farmboy Presser','Human',1,10,'a:0:{}']] as $n=>[$login,$name,$race,$clan,$rank,$prefs]) {
  $id = resurrection_create_account($login, 'Synthetic crawl player password', strtolower($login).'@example.invalid');
  if ($id !== $n + 4) { fwrite(STDERR, "unexpected account id $id\n"); exit(1); }
  db_query('UPDATE accounts SET name=?,title=?,race=?,clanid=?,clanrank=?,prefs=?,specialty=?,lastnewday=?,lasthit=?,laston=?,alive=1,hitpoints=50,maxhitpoints=50,level=5,gold=500,turns=10,dragonkills=1,dragonpoints=?,restorepage=?,allowednavs=? WHERE acctid=?', true,
    [$name,preg_match('/\A(Farmboy|Yeoman) /', $name, $title) === 1 ? $title[1] : '',$race,$clan,$rank,$prefs,'MP',$day,$now,$ago(60),'a:1:{i:0;s:2:"ff";}','','a:0:{}',$id]);
}
db_query('DELETE FROM commentary');
$says = static function (string $section, array ...$rows) use ($ago): void {
  foreach ($rows as [$author, $words, $minutes]) db_query('INSERT INTO commentary (section,author,comment,postdate) VALUES (?,?,?,?)', true, [$section, $author, $words, $ago($minutes)]);
};
$says('gardens', [7, ':`3whispers, "`#The roses are early.`3"', 150], [7, ':`3whispers, "`#So they are.`3"', 30], [9, ':`3whispers, "`#Hush, all.`3"', 5]);
$says('veterans', [7, ':`3boasts, "`#It was a large one.`3"', 150], [8, ':`3boasts, "`#Mine was larger.`3"', 30], [7, ':`3boasts, "`#Prove it.`3"', 5]);
$says('inn', [7, 'Is this seat taken?', 150], [8, 'Not any more.', 30], [7, ':sits down.', 5]);
$says('village', [8, 'Good day.', 150], [7, ':waves.', 90], [7, '::bows.', 80], [7, '/me hums `%a tune`0.', 70], [7, ':`3whispers, "`#Quietly.`3"', 50], [0, '/game The gates close.', 40],
  [9, 'Who drew me?', 30], [4, 'I did.', 20], [7, 'In `%pink`0 ink.', 10]);
// The reader's clan, where the post's buttons are pressed: three replies under one post, one under the other.
$says('clan-1', [7, 'The fire is lit.', 50], [7, 'Who keeps the door?', 40]);
$posts = array_column(db_query("SELECT commentid,comment FROM commentary WHERE section='clan-1'"), 'commentid', 'comment');
foreach ([['The fire is lit.', 7, 'By the door.', 30], ['The fire is lit.', 8, 'And by the gate.', 29], ['The fire is lit.', 7, 'All night.', 28], ['Who keeps the door?', 8, 'Not I.', 27]] as [$post, $author, $words, $minutes])
  db_query("INSERT INTO commentary (section,author,comment,postdate,parent) VALUES ('clan-1',?,?,?,?)", true, [$author, $words, $ago($minutes), $posts[$post]]);
foreach (range(0, 12) as $n) $says('motd', [7, "c$n", $n < 5 ? 100 - $n : 50 - $n]);
"""


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n\n')[0])
    parser.add_argument('--tree', default=str(tap_targets.ROOT))
    parser.add_argument('--out', default=None)
    args = parser.parse_args()
    out = args.out or os.path.join(tempfile.gettempdir(), 'rz-talk.json')
    steps = tap_targets.crawl(Path(args.tree).resolve(), 390, out, crawler=CRAWLER, seed=SEED)
    failed = [step for step in steps if not step['ok']]
    for step in steps:
        print(f"  {'ok ' if step['ok'] else 'FAIL'} {step['step']}" + ('' if step['ok'] else f": {step['found']}"))
    print(f'{len(steps)} checks, {len(failed)} failed')
    sys.exit(1 if failed or len(steps) < 50 else 0)


if __name__ == '__main__':
    main()
