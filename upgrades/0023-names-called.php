<?php
// "@Rowan" (maintenance task 100; lib/post_names.php, docs/history/maintenance/MAINT100-20270102.md): whom a line said in the open calls. One change, looked for
// before it is made, so a run stopped after it finishes on the next run and changes nothing twice. Its definition is written out here, never read from shared
// code, and a fresh install makes the same. No row is made and none is changed: what was said before calls nobody.
// 1. commentary_names: the line, the player it calls and the name as it was typed, a row for each player of a line. Its key on the player has the line beside it,
//    so that a player's new ones are its last few entries.
return [
    'description' => 'Names called: the table commentary_names, which holds the players a line said in the open calls by "@" and their name',
    'apply' => static function (): void {
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('commentary_names')]) !== []) return;
        db_query('CREATE TABLE ' . db_prefix('commentary_names') . " (\n"
            . "`commentid` int(11) unsigned NOT NULL DEFAULT '0',\n"
            . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
            . "`name` varchar(60) NOT NULL DEFAULT '',\n"
            . "PRIMARY KEY (`commentid`,`acctid`),\n"
            . "KEY `player` (`acctid`,`commentid`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
];
