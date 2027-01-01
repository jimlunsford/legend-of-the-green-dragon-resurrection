<?php
// The older limit on talk goes (maintenance task 96; docs/history/maintenance/MAINT96-20270101.md): postinglimit, 1.1.2's, by which a player who wrote
// half of what a place showed of a day waited until others spoke. Nothing reads the setting any more, a fresh install has none, and the limit over time
// (comment_post_limit and comment_post_window) is the only one. Its row is deleted, whatever it holds. A rerun changes nothing, and no other row or
// table changes.
return [
    'description' => 'Delete the setting of the older limit on talk (postinglimit)',
    'apply' => static function (): void {
        $settings = db_identifier(db_prefix('settings'));
        if (db_query('SELECT setting FROM ' . $settings . " WHERE setting='postinglimit'", true) === []) return;
        db_query('DELETE FROM ' . $settings . " WHERE setting='postinglimit'", true);
    },
];
