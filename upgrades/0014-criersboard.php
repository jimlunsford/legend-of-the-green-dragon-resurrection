<?php
// The Crier's Board (maintenance task 39; modules/criersboard.php, docs/history/maintenance/MAINT39-20261221.md), a module
// Phoenix 2:33 LLC built for the game, bundled and off by default (Jim's decisions of 2026-12-19 and 2026-12-21): a fresh
// install installs it and leaves it inactive, as it leaves cities. A database installed before has no row for it, and
// the module upgrades (lib/upgrade.php) only raise the version of a module that is already installed. This step installs
// it as the fresh install does, through the same function, exactly as 0012-cities does for Multiple Cities:
// resurrection_install_bundled_module() writes its row, inactive and installed by "Installer", its settings' declared
// defaults and the hooks its own install function adds. It activates nothing: the host turns it on in Modules.
//
// Unlike cities, it has tables of its own, which its install function makes (criersboard_tables(), synctable()).
// MySQL and MariaDB commit a CREATE TABLE the moment it runs, so each table is made first, outside the transaction,
// after checking that it is missing, as the fresh install's modules with tables (dag, drinks) make theirs. The row,
// the settings and the hooks then go in one transaction (rows only): the install function's synctable() finds each
// table matching and changes nothing, so nothing commits early, and the step checks that the transaction is still
// open before it commits. A failure leaves no row, setting or hook; a table this run made is dropped again (it is
// empty), and a rerun finishes the step.
//
// Changed in maintenance task 40 (2026-12-21), before any release had it, by one exception of Jim's to the rule that a
// step on main is never edited (upgrades/README.md): the module has three tables since that task, so criersboard_tables()
// returns the names of the ones it made and drops them itself when making one of them fails, and the cleanup below drops
// exactly the returned names where it dropped criersboard. Nothing else in the step changed.
//
// A row already there, active or not, is left alone, and a rerun changes nothing. No other row or table is changed.
return [
    'description' => "Install the bundled module The Crier's Board (criersboard), inactive",
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['criersboard']) !== []) {
            return;
        }
        require_once 'lib/tabledescriptor.php';
        require_once 'modules/criersboard.php';
        $connection = $GLOBALS['dbinfo']['connection'];
        $made = criersboard_tables();
        $done = false;
        try {
            $connection->beginTransaction();
            try {
                resurrection_install_bundled_module('criersboard');
                if (!$connection->inTransaction()) {
                    throw new RuntimeException("The Crier's Board's install changed a table inside the step's transaction.");
                }
                $connection->commit();
                $done = true;
            } finally {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
            }
        } finally {
            // The tables this run made go again only while no row of the module is there: a table change inside the
            // transaction would have committed the row with it, and that install is whole.
            if (!$done && $made !== [] && db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['criersboard']) === []) {
                criersboard_drop_tables($made);
            }
        }
    },
];
