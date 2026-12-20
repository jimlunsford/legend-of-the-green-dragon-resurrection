<?php
// Multiple Cities (maintenance task 28; modules/cities.php, docs/history/maintenance/MAINT28-20261220.md), the second module admitted from the
// archive, bundled and off by default (Jim's decisions of 2026-12-20): a fresh install installs it and leaves it
// inactive, as it leaves game_fivesix, because 1.1.2's installer left it off its recommended list. A database installed
// before has no row for it, and the module upgrades (lib/upgrade.php) only raise the version of a module that is already
// installed. This step installs it as the fresh install does, through the same function,
// resurrection_install_bundled_module(): its row, inactive and installed by "Installer", its settings' declared defaults
// and the hooks its own install function adds, in one transaction (rows only), so a failure leaves nothing of it and an
// upgraded database holds what a fresh install does. It activates nothing: the host turns it on in Modules. As 0011, it
// reads the module's file, and a later version of the module is upgraded by its version. A row already there, active or
// not, is left alone, and a rerun changes nothing. No other row or table is changed: no player has the module's
// preferences until the game first reads them.
return [
    'description' => 'Install the bundled module Multiple Cities (cities), inactive',
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['cities']) !== []) {
            return;
        }
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        try {
            resurrection_install_bundled_module('cities');
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
        }
    },
];
