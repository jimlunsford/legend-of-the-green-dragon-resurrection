<?php
// The old board goes (maintenance task 101; docs/history/maintenance/MAINT101-20270102.md). The Crier's Board was a module of its own, modules/criersboard.php, with six tables
// (0014, before that step did nothing). The feed is The Crier's Board now (lib/feed.php), so what players said and did on the old one moves into the core's tables and the module
// leaves the database. Whether it was on or off makes no difference; where it was uninstalled, or never there, nothing is moved. Everything is written out here and nothing is read
// from the module, whose file is in the tag v1.2.0-rc.1 alone.
// 1. All the rows move in one transaction, which empties the six tables and takes the module's own rows out (modules, module_hooks, module_event_hooks, module_settings,
//    module_userprefs, module_objprefs). So a run that stops has moved everything or nothing, and a later run finds nothing to move twice.
//    - A line's number is its old one and one fixed number more, higher than any that commentary, the record or a table that hangs on a line has held: their order stays the one they
//      were pinned in. The next line said gets a number above every one the board gave.
//    - A notice is a post and a reply a reply, said at the village, with its author, words and date, and with answered as 0020 sets it. The board showed the words as they stand, so
//      one that begins with an emote's mark or a game master's, its color codes left out, gets a space in front. They call nobody: no row in commentary_names.
//    - account_feed.repliesseen gets what the player had seen on the board by the same number, and never goes down.
//    - Blocks, follows and reports move where the core hasn't the same. A block takes the blocker's own follow away and leaves the other's, as the core has it.
//    - What staff took down and didn't put back goes into moderatedcomments as resurrection_comment_record() writes it (lib/commentary_security.php): who, when, why and the line, whose
//      replies and reports wait for it. One that its author deleted for good, or deleted while it was reported, goes there as a line its author took down.
//    - A row whose account is gone doesn't move, and neither do the replies to a notice of one; the record keeps theirs without a name, as lib/charcleanup.php leaves it. When a line
//      was pinned (criersboard_pins) goes too.
// 2. The six tables are dropped. MySQL and MariaDB commit each drop the moment it runs, so a run that stopped there is finished by the next, which drops what is left.
// It prints nothing, and no error of it holds a value.
return [
    'description' => "The Crier's Board's module goes: its notices, replies, follows, blocks, reports and what its staff took down move into the feed's own tables, and its six tables and its rows leave the database",
    'apply' => static function (): void {
        $there = static fn (string $table): bool => db_query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix($table)]) !== [];
        $n = static fn (string $sql): int => (int)(db_query($sql)[0]['n'] ?? 0);
        // The last number a table gave, its row there or not.
        $given = static fn (array $made): int => preg_match('/^\).* AUTO_INCREMENT=([0-9]+)/m', (string)($made[0]['Create Table'] ?? ''), $next) === 1 ? (int)$next[1] - 1 : 0;
        $connection = $GLOBALS['dbinfo']['connection'];
        $connection->beginTransaction();
        try {
            // Its first table: an uninstall, and the drops below, begin with it.
            if ($there('criersboard')) {
                $above = max($given(db_query('SHOW CREATE TABLE ' . db_prefix('commentary'))), $n('SELECT MAX(GREATEST(commentid,parent)) AS n FROM ' . db_prefix('commentary')), $n('SELECT MAX(commentid) AS n FROM ' . db_prefix('moderatedcomments')),
                    $n('SELECT MAX(commentid) AS n FROM ' . db_prefix('commentary_likes')), $n('SELECT MAX(commentid) AS n FROM ' . db_prefix('commentary_reports')), $n('SELECT MAX(commentid) AS n FROM ' . db_prefix('commentary_names')),
                    $n('SELECT MAX(pinned) AS n FROM ' . db_prefix('account_pages')), $n('SELECT MAX(repliesseen) AS n FROM ' . db_prefix('account_feed')));
                // A record from before 0018 has its line's number in its copy alone, the first thing in it.
                foreach (db_query('SELECT LEFT(comment,60) AS copy FROM ' . db_prefix('moderatedcomments') . ' WHERE commentid=0 AND comment IS NOT NULL') as $record) {
                    if (preg_match('/s:9:"commentid";(?:i:|s:[0-9]+:")([0-9]{1,10})/', (string)$record['copy'], $old) === 1) $above = max($above, (int)$old[1]);
                }
                $last = max($given(db_query('SHOW CREATE TABLE ' . db_prefix('criersboard'))), $n('SELECT MAX(noticeid) AS n FROM ' . db_prefix('criersboard')), $n('SELECT MAX(item) AS n FROM ' . db_prefix('criersboard_audit')));

                // A mark the talk reads at the head of a line, with the color codes before it as comment_sanitize() knows them (lib/sanitize.php): a backtick and its letter, or one that shows.
                $mark = '^(`[0-9!@#$%^&)~QqRVvGgTteEjJlLxXyYkKpPmM?*Aa]?)*(:|/me|/game)';
                db_query('INSERT INTO ' . db_prefix('commentary') . ' (commentid,section,author,comment,postdate,parent,answered)'
                    . " SELECT n.noticeid+?,'village',n.author,CASE WHEN n.notice COLLATE utf8mb4_bin REGEXP ? THEN CONCAT(' ',n.notice) ELSE n.notice END,n.postdate,CASE WHEN n.parent=0 THEN 0 ELSE n.parent+? END,COALESCE(o.author,0)"
                    . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent LEFT JOIN ' . db_prefix('accounts') . ' AS b ON b.acctid=o.author'
                    . ' WHERE n.removed=0 AND (n.parent=0 OR b.acctid IS NOT NULL) ORDER BY n.noticeid', true, [$above, $mark, $above]);

                db_query('INSERT INTO ' . db_prefix('account_blocks') . ' (blocker,blocked,blockdate) SELECT k.blocker,k.blocked,k.blockdate FROM ' . db_prefix('criersboard_blocks') . ' AS k JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=k.blocker JOIN '
                    . db_prefix('accounts') . ' AS b ON b.acctid=k.blocked LEFT JOIN ' . db_prefix('account_blocks') . ' AS x ON x.blocker=k.blocker AND x.blocked=k.blocked WHERE x.blocker IS NULL');
                db_query('DELETE f FROM ' . db_prefix('account_follows') . ' AS f JOIN ' . db_prefix('criersboard_blocks') . ' AS k ON k.blocker=f.follower AND k.blocked=f.followed', true);
                db_query('INSERT INTO ' . db_prefix('account_follows') . ' (follower,followed,followdate) SELECT f.follower,f.followed,f.followdate FROM ' . db_prefix('criersboard_follows') . ' AS f JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=f.follower JOIN '
                    . db_prefix('accounts') . ' AS b ON b.acctid=f.followed LEFT JOIN ' . db_prefix('account_follows') . ' AS x ON x.follower=f.follower AND x.followed=f.followed LEFT JOIN ' . db_prefix('account_blocks') . ' AS k ON k.blocker=f.follower AND k.blocked=f.followed'
                    . ' WHERE x.follower IS NULL AND k.blocker IS NULL');

                // The reports of every line that moves, those of one in the record too.
                db_query('INSERT INTO ' . db_prefix('commentary_reports') . ' (commentid,reporter,reason,reportdate,closed) SELECT r.item+?,r.reporter,r.reason,r.reportdate,r.closed FROM ' . db_prefix('criersboard_reports') . ' AS r JOIN ' . db_prefix('accounts') . ' AS w ON w.acctid=r.reporter JOIN '
                    . db_prefix('criersboard') . ' AS n ON n.noticeid=r.item JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=n.parent LEFT JOIN ' . db_prefix('accounts') . ' AS b ON b.acctid=o.author'
                    . ' WHERE n.parent=0 OR b.acctid IS NOT NULL', true, [$above]);

                db_query('INSERT INTO ' . db_prefix('account_feed') . ' (acctid,repliesseen) SELECT a.acctid,LEAST(CAST(p.value AS UNSIGNED),?)+? FROM ' . db_prefix('module_userprefs') . ' AS p JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=p.userid'
                    . " WHERE p.modulename='criersboard' AND p.setting='repliesseen' AND p.value REGEXP '^[1-9][0-9]{0,9}$' ON DUPLICATE KEY UPDATE repliesseen=GREATEST(repliesseen,VALUES(repliesseen))", true, [$last, $above]);

                // The record: every line staff took down and didn't put back, and every one its author deleted while it was reported.
                $taken = db_query('SELECT d.auditid,d.item,d.author,d.parent,CASE WHEN d.notice COLLATE utf8mb4_bin REGEXP ? THEN CONCAT(\' \',d.notice) ELSE d.notice END AS said,d.postdate,d.moderator,d.reason,d.auditdate,n.noticeid,o.noticeid AS post,a.acctid,a.name,a.login,a.clanrank,c.clanshort,m.acctid AS staff'
                    . ' FROM ' . db_prefix('criersboard_audit') . ' AS d LEFT JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=d.item LEFT JOIN ' . db_prefix('criersboard') . ' AS o ON o.noticeid=d.parent LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=d.author'
                    . ' LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid LEFT JOIN ' . db_prefix('accounts') . ' AS m ON m.acctid=d.moderator WHERE d.restoredby=0 AND (n.noticeid IS NULL OR n.removed=d.auditid) ORDER BY d.auditid', true, [$mark]);
                // The notices of deleted characters that staff took down: those can come back, as such a line of the talk can.
                $back = [];
                foreach ($taken as $row) if ((int)$row['moderator'] !== 0 && $row['acctid'] === null) $back[(int)$row['item']] = true;
                foreach ($taken as $row) {
                    // One that staff took down and that isn't on the board any more was deleted by its author; but not a deleted character's, nor a reply that went with its notice, unless
                    // that notice can come back: nothing its author may have deleted for good comes back with it.
                    $own = (int)$row['moderator'] === 0 || ($row['noticeid'] === null && $row['acctid'] !== null && ((int)$row['parent'] === 0 || $row['post'] !== null || isset($back[(int)$row['parent']])));
                    $number = (int)$row['item'] + $above;
                    $copy = ['commentid' => (string)$number, 'section' => 'village', 'author' => (string)$row['author'], 'comment' => (string)$row['said'], 'postdate' => (string)$row['postdate'],
                        'parent' => (string)((int)$row['parent'] === 0 ? 0 : (int)$row['parent'] + $above)]
                        + ($row['acctid'] === null ? ['name' => 'Deleted character', 'login' => 'Deleted character', 'clanrank' => '0', 'clanshort' => null]
                            : ['name' => $row['name'], 'login' => $row['login'], 'clanrank' => $row['clanrank'], 'clanshort' => $row['clanshort']]);
                    db_query('INSERT INTO ' . db_prefix('moderatedcomments') . ' (moderator,moddate,comment,commentid,author,byauthor,reason,banned) VALUES (?,?,?,?,?,?,?,0)', true,
                        [$own ? (int)$row['acctid'] : (int)$row['staff'], $row['auditdate'], serialize($copy), $number, (int)$row['author'], (int)$own, $own ? '' : $row['reason']]);
                }

                // A line that is said next gets a number that no line of the board had, one that is gone or taken down neither: InnoDB keeps the highest number it was given.
                if ($last > 0 && ($taken !== [] || $n('SELECT MAX(commentid) AS n FROM ' . db_prefix('commentary')) > $above || $n('SELECT MAX(repliesseen) AS n FROM ' . db_prefix('account_feed')) > $above)
                    && db_query('SELECT commentid FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$above + $last]) === []) {
                    db_query('INSERT INTO ' . db_prefix('commentary') . ' (commentid) VALUES (?)', true, [$above + $last]);
                    db_query('DELETE FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$above + $last]);
                }

                db_query('DELETE FROM ' . db_prefix('criersboard'));
                db_query('DELETE FROM ' . db_prefix('criersboard_follows'));
                db_query('DELETE FROM ' . db_prefix('criersboard_pins'));
                db_query('DELETE FROM ' . db_prefix('criersboard_blocks'));
                db_query('DELETE FROM ' . db_prefix('criersboard_reports'));
                db_query('DELETE FROM ' . db_prefix('criersboard_audit'));
            }
            db_query('DELETE FROM ' . db_prefix('modules') . " WHERE modulename='criersboard'");
            db_query('DELETE FROM ' . db_prefix('module_hooks') . " WHERE modulename='criersboard'");
            db_query('DELETE FROM ' . db_prefix('module_event_hooks') . " WHERE modulename='criersboard'");
            db_query('DELETE FROM ' . db_prefix('module_settings') . " WHERE modulename='criersboard'");
            db_query('DELETE FROM ' . db_prefix('module_userprefs') . " WHERE modulename='criersboard'");
            db_query('DELETE FROM ' . db_prefix('module_objprefs') . " WHERE modulename='criersboard'");
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) $connection->rollBack();
        }
        if ($there('criersboard')) db_query('DROP TABLE ' . db_prefix('criersboard'));
        if ($there('criersboard_follows')) db_query('DROP TABLE ' . db_prefix('criersboard_follows'));
        if ($there('criersboard_pins')) db_query('DROP TABLE ' . db_prefix('criersboard_pins'));
        if ($there('criersboard_blocks')) db_query('DROP TABLE ' . db_prefix('criersboard_blocks'));
        if ($there('criersboard_reports')) db_query('DROP TABLE ' . db_prefix('criersboard_reports'));
        if ($there('criersboard_audit')) db_query('DROP TABLE ' . db_prefix('criersboard_audit'));
        // What the game keeps in files of the module's hooks and of the village's talk (the setting usedatacache).
        resurrection_invalidate_module_runtime('criersboard');
        invalidatedatacache('comments-village');
        invalidatedatacache('comments-or11');
    },
];
