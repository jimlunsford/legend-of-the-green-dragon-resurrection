<?php
declare(strict_types=1);
namespace Resurrection\Tests;

/**
 * The game clock the tests run on. FreshInstallTest, which every CI job runs first, stores it for the rest of the suite and
 * of its shard (maintenance task 83's follow-up; until then the installer's clock ran on, and a job that met a boundary
 * failed). The page-rendering tests pin it for themselves while they run, as before (Phase 5 task 11,
 * docs/history/phase-5/PHASE5-TASK11-POPUPS-ADMIN-20261101.md), and put back what they found.
 *
 * A game day rolls over every 24 / daysperday real hours; with the installer's midnight epoch and 4 days a day, at 00:00,
 * 06:00, 12:00 and 18:00 UTC. A test that signs a player in with a last hit a minute ahead and then renders a page sees
 * a new day (and a redirect to newday.php) if a boundary falls in between. So the epoch moves to a minute before now,
 * minus 30 days: the current game day began a minute ago and almost a whole one, six hours, is left. The web tests that
 * hold the clock for themselves move it the same way (tests/tooling/test_web_application.py, _game_clock).
 */
final class GameClock
{
    /** @return array<string, string> the settings to store */
    public static function settings(?int $now = null): array
    {
        $now ??= time();
        return ['game_epoch' => gmdate('Y-m-d H:i:s O', $now - 60 - 30 * 86400), 'gameoffsetseconds' => '0', 'daysperday' => '4'];
    }
}
