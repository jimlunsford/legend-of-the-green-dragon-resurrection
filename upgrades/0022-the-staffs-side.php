<?php
// The staff's side of what players say (maintenance task 99; lib/moderation_acts.php, docs/history/maintenance/MAINT99-20270101.md). Four changes, each checked
// before it is made, so a run stopped after any of them finishes on the next run and changes nothing twice. Its definitions are written out here, never read
// from shared code, and a fresh install makes the same. No row is changed: a record from before has no reason and no ban, and a report from before no copy.
// 1. moderatedcomments gets reason, why staff took the line down, which its author reads.
// 2. moderatedcomments gets banned, 1 where the same press banned its author for 3 days.
// 3. account_page_reports gets was, the motto, the words and the links of the page as they stood when it was reported, until the report is closed.
// 4. moderatedpages, the record of what staff took off a player's page, a row a press: whose page, by whom, when, why, and the text of each part.
return [
    'description' => "The staff's side: why a line was taken down and whether its author was banned (moderatedcomments.reason and banned), a reported page as it was (account_page_reports.was), and the record of what was taken off a page (moderatedpages)",
    'apply' => static function (): void {
        $has = static fn (string $table, string $column): bool => in_array($column, array_column(db_query('SHOW COLUMNS FROM ' . db_prefix($table)), 'Field'), true);
        if (!$has('moderatedcomments', 'reason')) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . " ADD COLUMN `reason` varchar(255) NOT NULL DEFAULT ''");
        if (!$has('moderatedcomments', 'banned')) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . " ADD COLUMN `banned` tinyint(4) unsigned NOT NULL DEFAULT '0'");
        if (!$has('account_page_reports', 'was')) db_query('ALTER TABLE ' . db_prefix('account_page_reports') . ' ADD COLUMN `was` text NULL DEFAULT NULL');
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('moderatedpages')]) === []) {
            db_query('CREATE TABLE ' . db_prefix('moderatedpages') . " (\n"
                . "`modid` int(11) unsigned NOT NULL auto_increment,\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`moderator` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`moddate` datetime NOT NULL,\n"
                . "`reason` varchar(255) NOT NULL DEFAULT '',\n"
                . "`parts` text NOT NULL,\n"
                . "PRIMARY KEY (`modid`),\n"
                . "KEY `acctid` (`acctid`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    },
];
