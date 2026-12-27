<?php
// The Lodge's Book (maintenance task 87; modules/lodgebook.php, docs/history/maintenance/MAINT87-20261226.md), the third module
// Phoenix 2:33 LLC built for the game, bundled and on by default (Jim's decision of 2026-12-25): what points buy at the
// Hunter's Lodge, and 25 points for each dragon kill. A fresh install installs it and activates it, as every module on
// resurrection_recommended_modules(). A database installed before has no row for it, and the module upgrades (lib/upgrade.php)
// only raise the version of a module that is already installed. This step installs and activates it exactly as 0013-gallery
// does Thornquill's Gallery, through the same two functions, and pays every account the points for the dragons it has slain
// already, 25 each, the module's declared default, added to what it has earned (accounts.donation, up to the column's most;
// what it has spent is not touched). All of it is one transaction (rows only), so a failure leaves nothing of it: the module's
// row and the points are there together or not at all. A row already there, active or not, returns at once, so a rerun pays no
// kill twice. A fresh game has nobody to pay. No other row or table is changed.
return [
    'description' => "Install and activate the bundled module The Lodge's Book (lodgebook), and pay 25 points for each dragon kill",
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['lodgebook']) !== []) {
            return;
        }
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        try {
            resurrection_install_bundled_module('lodgebook');
            resurrection_activate_installed_modules(['lodgebook']);
            db_query('UPDATE ' . db_prefix('accounts') . ' SET donation=LEAST(4294967295, donation + 25 * dragonkills) WHERE dragonkills>0');
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
        }
    },
];
