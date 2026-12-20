<?php
// Thornquill's Gallery (maintenance task 31; modules/gallery.php, docs/history/maintenance/MAINT31-20261220.md), the first
// module Phoenix 2:33 LLC built for the game, bundled and on by default (Jim's decisions of 2026-12-19 and 2026-12-20).
// A fresh install installs it and activates it, as every module on resurrection_recommended_modules(). A database
// installed before has no row for it, and the module upgrades (lib/upgrade.php) only raise the version of a module that
// is already installed. This step installs it as the fresh install does, through the same two functions, exactly as
// 0011-haberdasher does for Deimos' Haberdashery: resurrection_install_bundled_module() writes its row, inactive and
// installed by "Installer", its settings' declared defaults and the hooks its own install function adds, and
// resurrection_activate_installed_modules() activates it through the module lifecycle. Both run in one transaction
// (rows only), so a failure leaves nothing of it, and an upgraded database holds what a fresh install does. It reads the
// module's file: what a fresh install of the same code installs is that file, and a later version of the module is
// upgraded by its version. A row already there, active or not, is left alone, and a rerun changes nothing. No other row
// or table is changed: no player has the module's preferences until they visit the gallery or win a fight.
return [
    'description' => "Install and activate the bundled module Thornquill's Gallery (gallery)",
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['gallery']) !== []) {
            return;
        }
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        try {
            resurrection_install_bundled_module('gallery');
            resurrection_activate_installed_modules(['gallery']);
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
        }
    },
];
