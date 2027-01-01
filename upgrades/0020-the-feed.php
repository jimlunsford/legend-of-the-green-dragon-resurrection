<?php
// The feed (maintenance task 97; lib/feed.php, docs/history/maintenance/MAINT97-20270101.md): what its button's number and its four tabs are read by. Four
// changes, each checked before it is made, so a run stopped after any of them finishes on the next run and changes nothing twice. Its definitions are
// written out here, never read from shared code, and a fresh install makes the same. No line's words, place, author or date is changed, and no other row.
// 1. commentary gets answered: whose post a reply answers, 0 for a post. Every reply that is there gets its post's author, from the post, or from
//    the staff's record where staff deleted the post and can put it back.
// 2. A key on (answered, commentid): a player's new replies are its last few entries, however much was said.
// 3. account_feed, one row a player: repliesseen, the highest reply to them they have seen. Nobody has a row until they open the tab Replies.
return [
    'description' => "The feed: whose post a reply answers (commentary.answered), and the table account_feed, which holds the last reply each player has seen",
    'apply' => static function (): void {
        $commentary = db_prefix('commentary');
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . $commentary), 'Field');
        if (!in_array('answered', $columns, true)) db_query('ALTER TABLE ' . $commentary . " ADD COLUMN `answered` int(11) unsigned NOT NULL DEFAULT '0'");
        // A reply's post has an author, but for the game's own line, whose replies stay at 0.
        db_query('UPDATE ' . $commentary . ' AS c JOIN ' . $commentary . ' AS o ON o.commentid=c.parent SET c.answered=o.author WHERE c.parent<>0 AND c.answered<>o.author', true);
        db_query('UPDATE ' . $commentary . ' AS c LEFT JOIN ' . $commentary . ' AS o ON o.commentid=c.parent JOIN ' . db_prefix('moderatedcomments') . ' AS d ON d.commentid=c.parent AND d.byauthor=0'
            . ' SET c.answered=d.author WHERE c.parent<>0 AND o.commentid IS NULL AND c.answered<>d.author', true);
        // A key of the same name on other columns is put right.
        $found = array_column(db_query('SELECT COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? ORDER BY SEQ_IN_INDEX', true, [$commentary, 'answered']), 'col');
        if ($found === []) db_query('ALTER TABLE ' . $commentary . ' ADD KEY `answered` (`answered`,`commentid`)');
        elseif ($found !== ['answered', 'commentid']) db_query('ALTER TABLE ' . $commentary . ' DROP KEY `answered`, ADD KEY `answered` (`answered`,`commentid`)');
        if (db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('account_feed')]) === []) {
            db_query('CREATE TABLE ' . db_prefix('account_feed') . " (\n"
                . "`acctid` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "`repliesseen` int(11) unsigned NOT NULL DEFAULT '0',\n"
                . "PRIMARY KEY (`acctid`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    },
];
