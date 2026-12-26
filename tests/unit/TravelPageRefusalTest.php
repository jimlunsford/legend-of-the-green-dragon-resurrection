<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 38, Fix 3: this game has never had a travel.php. A Dark Horse return or an event base link of
 * travel.php is a forged value, refused like any other address that is not the forest's or the Cities road's.
 * The refusal ends the request (exit), so each case runs in a PHP process of its own, with the few functions the two
 * checks call stubbed; nothing here reaches the database.
 */
final class TravelPageRefusalTest extends TestCase
{
    private const PRELUDE = <<<'PHP'
        define('RESURRECTION_ENTRY', true);
        chdir(%s);
        require 'src/autoload.php';
        function output($text) { echo "OUT:$text\n"; }
        function output_notl($format, ...$args) { echo 'OUT:', vsprintf($format, $args), "\n"; }
        function rawoutput($text) {}
        function addnav($label, $link = '') {}
        function appendlink($link, $query) { return $link . (str_contains($link, '?') ? '&' : '?') . $query; }
        function is_module_active($module) { return true; }
        function translate_inline($text) { return $text; }
        function tlschema($schema = false) {}
        require 'lib/web_security.php';
        $session = ['loggedin' => true, 'user' => ['acctid' => 7, 'alive' => 1, 'specialinc' => 'module:darkhorse', 'specialmisc' => '']];
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        PHP;

    private function php(string $body): string
    {
        $script = "<?php\n" . sprintf(self::PRELUDE, var_export(dirname(__DIR__, 2), true)) . "\n" . $body . "\n";
        $file = tempnam(sys_get_temp_dir(), 'travel');
        file_put_contents($file, $script);
        try {
            $process = proc_open([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $out = (string)stream_get_contents($pipes[1]);
            $err = (string)stream_get_contents($pipes[2]);
            proc_close($process);
        } finally { unlink($file); }
        self::assertSame('', $err, 'PHP printed a message: ' . $err . "\n" . $out);
        return $out;
    }

    public function testAnEventBaseLinkOfTravelPhpIsRefusedAndTheForestsAndTheRoadsAreNot(): void
    {
        $event = <<<'PHP'
            require 'lib/event_security.php';
            $_SESSION = ['event_action' => ['module' => 'findgold', 'type' => 'forest', 'generation' => 'g']];
            resurrection_run_event('findgold', 'forest', %s, static function () {});
            echo 'DRAWN:', $GLOBALS['resurrection_event']['link'], ' ', count($GLOBALS['resurrection_made_last'] ?? []), "\nRETURNED\n";
            PHP;
        // Allowed, a GET draws the event: gold that waits has its one button, made last (maintenance task 64; until then
        // "Continue this encounter?").
        foreach (['forest.php?', 'runmodule.php?module=cities&'] as $link) {
            self::assertSame("DRAWN:$link 1\nRETURNED\n", $this->php(sprintf($event, var_export($link, true))), $link);
        }
        foreach (['travel.php?', 'travel.php', 'Travel.php?'] as $link) {
            self::assertSame('Event unavailable.', $this->php(sprintf($event, var_export($link, true))), $link);
        }
    }

    public function testADarkHorseReturnOfTravelPhpIsRefusedAndTheForestsAndTheRoadsAreNot(): void
    {
        $game = <<<'PHP'
            require 'lib/darkhorse_game.php';
            $_SESSION = ['darkhorse_return' => %s];
            resurrection_darkhorse_game('game_dice');
            echo "RETURNED\n";
            PHP;
        // A return that is allowed passes the check (this session holds no wager, so the game's state is the empty one);
        // one that is not is refused (403).
        foreach (['forest.php', 'runmodule.php?module=cities'] as $return) {
            self::assertSame("RETURNED\n", $this->php(sprintf($game, var_export($return, true))), $return);
        }
        foreach (['travel.php', 'travel.php?', 'Travel.php'] as $return) {
            self::assertSame('Game unavailable.', $this->php(sprintf($game, var_export($return, true))), $return);
        }
    }
}
