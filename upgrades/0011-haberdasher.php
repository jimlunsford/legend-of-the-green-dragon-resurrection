<?php
// Deimos' Haberdashery (maintenance task 26; modules/haberdasher.php, docs/history/maintenance/MAINT26-20261219.md), the first module
// admitted from the archive, bundled and on by default (Jim's decisions of 2026-12-19). A fresh install installs it and
// activates it, as every module on 1.1.2's recommended list. A database installed before has no row for it, and the
// module upgrades (lib/upgrade.php) only raise the version of a module that is already installed. This step installs it
// as the fresh install does, through the same two functions: resurrection_install_bundled_module() writes its row,
// inactive and installed by "Installer", its settings' declared defaults and the hooks its own install function adds,
// and resurrection_activate_installed_modules() activates it through the module lifecycle. Both run in one transaction
// (rows only), so a failure leaves nothing of it, and an upgraded database holds what a fresh install does. Unlike the
// steps that write a value out, it reads the module's file: what a fresh install of the same code installs is that
// file, and a later version of the module is upgraded by its version, as every bundled module is. A row already there,
// active or not, is left alone, and a rerun changes nothing. No other row or table is changed: no player has the
// module's preferences until the game first reads them.
return [
    'description' => "Install and activate the bundled module Deimos' Haberdashery (haberdasher)",
    'apply' => static function (): void {
        if (db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=?', true, ['haberdasher']) !== []) {
            return;
        }
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        try {
            resurrection_install_bundled_module('haberdasher');
            resurrection_activate_installed_modules(['haberdasher']);
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
        }
    },
];
