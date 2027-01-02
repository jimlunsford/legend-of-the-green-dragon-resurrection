<?php
// A player's page (maintenance task 98; lib/player_page.php, docs/history/maintenance/MAINT98-20270101.md). What a player puts on it is the core's: the motto
// and the five links were module preferences of Thornquill's Gallery, and the level links open at was its setting. Five changes, each checked before it
// is made, so a run stopped after any of them finishes on the next run and changes nothing twice. Its definitions are written out here, never read from
// shared code, and a fresh install makes the same. No other row and no other table is changed, and the gallery's own (what a player beat, owns and shows) stays.
// 1. account_pages, one row for each player who put something there: the motto and whether staff blocked it, five links, the banner, the pinned post and when
//    the motto or a link last changed.
// 2. account_page_reports, a row for each report of a page, made as commentary_reports is, but numbered: a page changes, so it can be reported again once a
//    report is closed.
// 3. Every player's motto, mark of a blocked one, links and time move there, at most 500 players in one transaction: each row is made and its preferences go
//    together or not at all. Whether the gallery is on, off or was never installed makes no difference.
// 4. The setting linklevel is stored as the core's, with what the gallery's held where that is a whole number from 1 to 15, else 5. One that is there stays.
// 5. The gallery's own row of it goes.
return [
    'description' => "A player's page: the tables account_pages and account_page_reports, every motto and every link out of Thornquill's Gallery's preferences, and the setting linklevel as the game's own",
    'apply' => static function (): void {
        $missing = static fn (string $table): bool => db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix($table)]) === [];
        if ($missing('account_pages')) {
            db_query('CREATE TABLE ' . db_prefix('account_pages') . " (\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`motto` varchar(255) NOT NULL DEFAULT '',\n"
                . "`mottoblocked` tinyint(4) unsigned NOT NULL DEFAULT '0',\n"
                . "`link1` varchar(255) NOT NULL DEFAULT '',\n"
                . "`link2` varchar(255) NOT NULL DEFAULT '',\n"
                . "`link3` varchar(255) NOT NULL DEFAULT '',\n"
                . "`link4` varchar(255) NOT NULL DEFAULT '',\n"
                . "`link5` varchar(255) NOT NULL DEFAULT '',\n"
                . "`banner` varchar(32) NOT NULL DEFAULT '',\n"
                . "`pinned` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`changed` datetime NULL DEFAULT NULL,\n"
                . "PRIMARY KEY (`acctid`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if ($missing('account_page_reports')) {
            db_query('CREATE TABLE ' . db_prefix('account_page_reports') . " (\n"
                . "`reportid` int(11) unsigned NOT NULL auto_increment,\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`reporter` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`reason` varchar(100) NOT NULL DEFAULT '',\n"
                . "`reportdate` datetime NOT NULL,\n"
                . "`closed` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "PRIMARY KEY (`reportid`),\n"
                . "KEY `open` (`closed`,`acctid`),\n"
                . "KEY `page` (`acctid`,`reporter`),\n"
                . "KEY `reporter` (`reporter`,`closed`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        $prefs = db_prefix('module_userprefs');
        $names = ['motto', 'mottoblocked', 'link1', 'link2', 'link3', 'link4', 'link5', 'profiletime'];
        $marks = static fn (array $values): string => implode(',', array_fill(0, count($values), '?'));
        $connection = $GLOBALS['dbinfo']['connection'];
        while (($players = array_map('intval', array_column(db_query('SELECT DISTINCT userid FROM ' . $prefs . " WHERE modulename='gallery' AND setting IN (" . $marks($names) . ') ORDER BY userid LIMIT 500', true, $names), 'userid'))) !== []) {
            $connection->beginTransaction();
            try {
                $held = [];
                foreach (db_query('SELECT userid,setting,value FROM ' . $prefs . " WHERE modulename='gallery' AND userid IN (" . $marks($players) . ') AND setting IN (' . $marks($names) . ') FOR UPDATE', true, [...$players, ...$names]) as $row) {
                    $held[(int)$row['userid']][(string)$row['setting']] = (string)$row['value'];
                }
                foreach ($held as $player => $page) {
                    // The gallery's own checks kept a motto to 60 letters and a link to 200, and its time is its own date(): only a hand in the database stored another.
                    $kept = static fn (string $name): string => mb_substr($page[$name] ?? '', 0, 255, 'UTF-8');
                    $time = $page['profiletime'] ?? '';
                    $when = preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $time) === 1 && strtotime($time) !== false && date('Y-m-d H:i:s', strtotime($time)) === $time ? $time : null;
                    db_query('INSERT INTO ' . db_prefix('account_pages') . ' (acctid,motto,mottoblocked,link1,link2,link3,link4,link5,changed) VALUES (?,?,?,?,?,?,?,?,?)'
                        . ' ON DUPLICATE KEY UPDATE motto=VALUES(motto),mottoblocked=VALUES(mottoblocked),link1=VALUES(link1),link2=VALUES(link2),link3=VALUES(link3),link4=VALUES(link4),link5=VALUES(link5),changed=VALUES(changed)', true,
                        [$player, $kept('motto'), ($page['mottoblocked'] ?? '') === '1' ? 1 : 0, $kept('link1'), $kept('link2'), $kept('link3'), $kept('link4'), $kept('link5'), $when]);
                }
                db_query('DELETE FROM ' . $prefs . " WHERE modulename='gallery' AND userid IN (" . $marks($players) . ') AND setting IN (' . $marks($names) . ')', true, [...$players, ...$names]);
                $connection->commit();
            } finally {
                if ($connection->inTransaction()) $connection->rollBack();
            }
        }
        $settings = db_identifier(db_prefix('settings'));
        $level = db_query('SELECT value FROM ' . db_prefix('module_settings') . " WHERE modulename='gallery' AND setting='linklevel'", true);
        if (db_query('SELECT setting FROM ' . $settings . " WHERE setting='linklevel'", true) === []) {
            $stored = (string)($level[0]['value'] ?? '');
            db_query('INSERT INTO ' . $settings . " (setting,value) VALUES ('linklevel',?)", true, [preg_match('/\A(?:[1-9]|1[0-5])\z/', $stored) === 1 ? $stored : '5']);
        }
        if ($level !== []) db_query('DELETE FROM ' . db_prefix('module_settings') . " WHERE modulename='gallery' AND setting='linklevel'", true);
    },
];
