<?php
// The ground of the one feed (maintenance task 95; lib/posts.php, docs/history/maintenance/MAINT95-20270101.md). Thirteen changes, each checked
// before it is made, so a run stopped after any of them finishes on the next run and changes nothing twice. Its definitions are written out
// here, never read from shared code, and a fresh install makes the same. No line, no record, no setting and no other row is changed.
// 1. commentary gets parent, the post a reply answers (0: a post itself); comment holds 400 letters, where it held 200; and there is a key on
//    parent and one on (author, parent). A comment column a host made longer still is left as it is.
// 2. moderatedcomments gets commentid, author and byauthor, and a key on commentid. Records from before keep 0 in all three.
// 3. Five tables: commentary_likes, commentary_reports, commentary_taken, account_follows and account_blocks.
return [
    'description' => "The ground of the one feed: who answers whom (commentary.parent), a line of 400 letters, the record's commentid, author and byauthor, and five tables (commentary_likes, commentary_reports, commentary_taken, account_follows, account_blocks)",
    'apply' => static function (): void {
        $types = static fn (string $table): array => array_column(db_query('SHOW COLUMNS FROM ' . db_prefix($table)), 'Type', 'Field');
        $key = static fn (string $table, string $name): array => array_column(db_query('SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX',
            true, [db_prefix($table), $name]), 'col');
        $missing = static fn (string $table): bool => db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix($table)]) === [];

        if (!isset($types('commentary')['parent'])) db_query('ALTER TABLE ' . db_prefix('commentary') . " ADD COLUMN `parent` int(11) unsigned NOT NULL DEFAULT '0'");
        if (preg_match('/\Avarchar\((\d+)\)\z/i', (string)$types('commentary')['comment'], $length) === 1 && (int)$length[1] < 400) {
            db_query('ALTER TABLE ' . db_prefix('commentary') . " MODIFY COLUMN `comment` varchar(400) NOT NULL DEFAULT ''");
        }
        // A key of the same name on other columns is put right.
        $found = $key('commentary', 'parent');
        if ($found === []) db_query('ALTER TABLE ' . db_prefix('commentary') . ' ADD KEY `parent` (`parent`)');
        elseif ($found !== ['parent']) db_query('ALTER TABLE ' . db_prefix('commentary') . ' DROP KEY `parent`, ADD KEY `parent` (`parent`)');
        $found = $key('commentary', 'author');
        if ($found === []) db_query('ALTER TABLE ' . db_prefix('commentary') . ' ADD KEY `author` (`author`,`parent`)');
        elseif ($found !== ['author', 'parent']) db_query('ALTER TABLE ' . db_prefix('commentary') . ' DROP KEY `author`, ADD KEY `author` (`author`,`parent`)');

        if (!isset($types('moderatedcomments')['commentid'])) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . " ADD COLUMN `commentid` int(11) unsigned NOT NULL DEFAULT '0'");
        if (!isset($types('moderatedcomments')['author'])) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . " ADD COLUMN `author` int(11) unsigned NOT NULL DEFAULT '0'");
        if (!isset($types('moderatedcomments')['byauthor'])) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . " ADD COLUMN `byauthor` tinyint(4) unsigned NOT NULL DEFAULT '0'");
        $found = $key('moderatedcomments', 'commentid');
        if ($found === []) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . ' ADD KEY `commentid` (`commentid`)');
        elseif ($found !== ['commentid']) db_query('ALTER TABLE ' . db_prefix('moderatedcomments') . ' DROP KEY `commentid`, ADD KEY `commentid` (`commentid`)');

        if ($missing('commentary_likes')) {
            db_query('CREATE TABLE ' . db_prefix('commentary_likes') . " (\n"
                . "`commentid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`likedate` datetime NOT NULL,\n"
                . "PRIMARY KEY (`commentid`,`acctid`),\n"
                . "KEY `acctid` (`acctid`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if ($missing('commentary_reports')) {
            db_query('CREATE TABLE ' . db_prefix('commentary_reports') . " (\n"
                . "`commentid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`reporter` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`reason` varchar(100) NOT NULL DEFAULT '',\n"
                . "`reportdate` datetime NOT NULL,\n"
                . "`closed` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "PRIMARY KEY (`commentid`,`reporter`),\n"
                . "KEY `open` (`closed`,`commentid`),\n"
                . "KEY `reporter` (`reporter`,`closed`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if ($missing('commentary_taken')) {
            db_query('CREATE TABLE ' . db_prefix('commentary_taken') . " (\n"
                . "`takenid` int(11) unsigned NOT NULL auto_increment,\n"
                . "`author` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`postdate` datetime NOT NULL,\n"
                . "PRIMARY KEY (`takenid`),\n"
                . "KEY `author` (`author`,`postdate`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if ($missing('account_follows')) {
            db_query('CREATE TABLE ' . db_prefix('account_follows') . " (\n"
                . "`follower` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`followed` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`followdate` datetime NOT NULL,\n"
                . "PRIMARY KEY (`follower`,`followed`),\n"
                . "KEY `followed` (`followed`,`follower`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if ($missing('account_blocks')) {
            db_query('CREATE TABLE ' . db_prefix('account_blocks') . " (\n"
                . "`blocker` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`blocked` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`blockdate` datetime NOT NULL,\n"
                . "PRIMARY KEY (`blocker`,`blocked`),\n"
                . "KEY `blocked` (`blocked`,`blocker`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    },
];
