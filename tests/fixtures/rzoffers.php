<?php
declare(strict_types=1);

/**
 * A module's moderatepages hook (maintenance task 41) that answers what ModeratePagesTest asks of it
 * ($GLOBALS['rz_moderatepages_fixture'], or throws that), prints a line and adds a nav, both of which the pages that run the hook drop.
 *
 * @param array<int|string, mixed> $args
 * @return array<int|string, mixed>
 */
function rzoffers_dohook(string $hookname, array $args): array
{
    rawoutput('printed by a hook');
    addnav('A nav of its own', 'runmodule.php?module=rzoffers&op=elsewhere');
    if ($GLOBALS['rz_moderatepages_fixture'] instanceof Throwable) throw $GLOBALS['rz_moderatepages_fixture'];
    return $GLOBALS['rz_moderatepages_fixture'];
}
