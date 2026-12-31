"""A flawless win gives no extra turn while the master is waiting (maintenance task 27; docs/CHANGES-FROM-1.1.2.md).

Jim's decision of 2026-12-19: 1.1.2 gave a flawless win its turn back whenever the player's level was at or below the
creature's (lib/forestoutcomes.php, forestvictory()). At level 1 every creature is level 1 or 2, and a character keeps
its dragon point stats after a Dragon kill, so it won nearly every fight without a scratch and fought in the forest
without end. Now, once the player's experience, with this fight's added, has reached what the master needs to be
challenged, below level 15, the win gives no extra turn and says "Your master is waiting. A flawless fight yields no
extra turn until you have trained." Every other case keeps 1.1.2's behavior and text. The rule is the test of the
reminder under the experience bar (resurrection_levelready_html(), lib/pageparts.php) but for the day's challenge: once
it is spent the reminder is gone (maintenance task 84), and the rule holds all the same.

Each test loads the game as a command does (common.php, anonymous, on the installed test database the shard's install
left, through its own configuration file named by LOGD_DBCONNECT), gives the session's character a level, experience
and dragon kills, and calls forestvictory() with one slain creature that did no damage: no fight, no chance in the
outcome. It reads the character's turns and experience and the page's text after the call; nothing is saved. At
2d3c16e the ready character got its turn back. Since maintenance task 83 the line is in the text color.
"""
import html
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(Path(__file__).resolve().parent))

from php_runtime import PHP_STRICT, php_json, supported_php  # noqa: E402
from test_fight_page_http import runs  # noqa: E402

WAITING = 'Your master is waiting. A flawless fight yields no extra turn until you have trained.'
EXTRA = 'You receive an extra turn!'
HARDER = 'A more difficult fight would have yielded an extra turn.'

# The character, then one slain creature that did no damage; the shown text and the character's turns and experience.
# The gem chance is made one in a billion for the run (the setting in memory only), so the outcome never finds a gem.
CODE = r"""
$_SERVER += ['SCRIPT_NAME'=>'forest.php','REQUEST_URI'=>'forest.php','SERVER_NAME'=>'localhost','SERVER_PORT'=>'80',
    'REMOTE_ADDR'=>'','REQUEST_METHOD'=>''];
define('ALLOW_ANONYMOUS', true);
ob_start();
require 'common.php';
require_once 'lib/forestoutcomes.php';
require_once 'lib/experience.php';
$input = json_decode(getenv('FLAWLESS'), true, 8, JSON_THROW_ON_ERROR);
$settings['forestgemchance'] = 1000000000;
$session['user'] = array_merge($session['user'], ['acctid'=>0, 'level'=>$input['level'], 'experience'=>$input['experience'],
    'dragonkills'=>$input['dragonkills'], 'turns'=>5, 'hitpoints'=>10, 'gold'=>0, 'gems'=>0, 'alive'=>1]);
$options = ['type'=>'forest', 'experience'=>[$input['exp']]];
$output = '';
forestvictory([['creaturename'=>'Rabbit', 'creaturelevel'=>$input['creaturelevel'], 'creatureexp'=>$input['exp'],
    'creaturegold'=>0, 'diddamage'=>0] + ($input['deny'] === '' ? [] : ['denyflawless'=>$input['deny']])]);
$shown = $output;
while (ob_get_level()) ob_end_clean();
echo json_encode(['turns'=>$session['user']['turns'], 'experience'=>$session['user']['experience'], 'text'=>$shown,
    'needed'=>exp_for_next_level($input['level'], $input['dragonkills'])]);
"""


def plain(fragment):
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', fragment))).strip()


class FlawlessFightTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        host = os.environ.get('RESURRECTION_TEST_DB_HOST')
        if not host:
            raise unittest.SkipTest('Requires the disposable installed CI database')
        if os.environ.get('RESURRECTION_TEST_DB_NAME') != 'resurrection_test':
            raise RuntimeError('Refusing non-test database')
        cls.php = supported_php()
        cls.work = tempfile.TemporaryDirectory(prefix='resurrection-flawless-')
        cls.config = Path(cls.work.name) / 'dbconnect.php'
        cls.config.write_text("<?php\n$DB_HOST = " + json.dumps(host) + ";\n$DB_USER = " + json.dumps(os.environ['RESURRECTION_TEST_DB_USER'])
                              + ";\n$DB_PASS = " + json.dumps(os.environ['RESURRECTION_TEST_DB_PASSWORD'])
                              + ";\n$DB_NAME = 'resurrection_test';\n$DB_PREFIX = '';\n$DB_USEDATACACHE = 0;\n$DB_DATACACHEPATH = '';\n")

    @classmethod
    def tearDownClass(cls):
        cls.work.cleanup()

    def win(self, level, experience, creaturelevel, exp=14, dragonkills=1, deny=''):
        """forestvictory() for a character of this level, experience and dragon kills, with 5 turns, over one creature of
        `creaturelevel` worth `exp` experience: the turns, experience, the experience the master needs and the text."""
        values = {'level': level, 'experience': experience, 'dragonkills': dragonkills, 'creaturelevel': creaturelevel,
                  'exp': exp, 'deny': deny}
        environment = dict(os.environ, LOGD_DBCONNECT=str(self.config), FLAWLESS=json.dumps(values))
        result = subprocess.run([self.php, '-r', PHP_STRICT + CODE], cwd=ROOT, capture_output=True, text=True, timeout=60,
                                env=environment)
        found = php_json(result, 'forestvictory()')
        page, found['text'] = found['text'], plain(found['text'])
        self.assertIn('~~ Flawless Fight! ~~', found['text'])
        # The line under it, whichever it is, is in the text color (maintenance task 83), and bold where 1.1.2's was.
        said = [(line, bold) for line, bold in ((WAITING, True), (EXTRA, True), (HARDER, False), (deny, False)) if line and line in found['text']]
        self.assertEqual(1, len(said), found['text'])
        self.assertEqual([(said[0][0], None, said[0][1])], runs(page, said[0][0]))
        return found

    def test_a_ready_character_gets_no_extra_turn_and_is_told_the_master_is_waiting(self):
        """Level 1 after a Dragon kill (125 experience to challenge the master): 115 before the fight and 14 from it is
        129, enough, so the flawless win gives no turn and says the master is waiting. At 2d3c16e it gave the turn."""
        found = self.win(1, 115, 1)
        self.assertEqual(125, found['needed'])
        self.assertEqual(129, found['experience'])
        self.assertEqual(5, found['turns'])
        self.assertIn(WAITING, found['text'])
        self.assertNotIn(EXTRA, found['text'])
        self.assertNotIn(HARDER, found['text'])
        # Already past what the master needs before the fight: the same.
        found = self.win(1, 500, 2)
        self.assertEqual((5, True, False), (found['turns'], WAITING in found['text'], EXTRA in found['text']))

    def test_a_character_short_of_the_master_still_gets_the_extra_turn(self):
        """With less experience than the master needs after this fight's, 1.1.2's turn and line stay: 0 and 14 is 14,
        110 and 14 is 124, one short of 125."""
        for before in (0, 110):
            with self.subTest(before=before):
                found = self.win(1, before, 1)
                self.assertLess(found['experience'], found['needed'])
                self.assertEqual(6, found['turns'])
                self.assertIn(EXTRA, found['text'])
                self.assertNotIn(WAITING, found['text'])

    def test_every_other_case_keeps_1_1_2s_behavior_and_text(self):
        """Above the creature's level, 1.1.2's line, ready or not; a module's denyflawless, its own line; at level 15,
        where the master is behind the player and the Green Dragon ahead, the turn, however much experience."""
        for experience in (0, 5000):
            with self.subTest(above=experience):
                found = self.win(3, experience, 1)
                self.assertEqual(5, found['turns'])
                self.assertIn(HARDER, found['text'])
                self.assertNotIn(WAITING, found['text'])
        found = self.win(1, 500, 1, deny='The fairy keeps the turn.')
        self.assertEqual(5, found['turns'])
        self.assertIn('The fairy keeps the turn.', found['text'])
        self.assertNotIn(WAITING, found['text'])
        self.assertNotIn(EXTRA, found['text'])
        found = self.win(15, 999999, 15)
        self.assertEqual(6, found['turns'])
        self.assertIn(EXTRA, found['text'])
        self.assertNotIn(WAITING, found['text'])


if __name__ == '__main__':
    unittest.main()
