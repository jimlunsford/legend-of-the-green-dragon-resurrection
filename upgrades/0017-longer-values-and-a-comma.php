<?php
// Longer values and a comma (maintenance task 89; docs/history/maintenance/MAINT89-20261230.md). Three things, each read before it is
// changed, so that what is right already is left alone and a rerun changes nothing; a fresh install makes all three so:
// 1. settings.value was a varchar(255). It is a text now, so a setting holds what its description says, "About the operator" 4,096 bytes.
//    It only grows: every value stored before is kept as it was, and so is the column's default, no text.
// 2. accounts.hashorse was a tinyint, so an account could not own a mount with a number above 255. It holds what mounts.mountid does.
// 3. The graveyard's "Vampirus,the Bat God" gets the space after his comma: every creature that still has 1.1.2's own spelling, byte for
//    byte, whatever its number. A name somebody changed stays.
// No other row and no other table changes.
return [
    'description' => 'Let a setting hold a long text (settings.value) and an account a mount above 255 (accounts.hashorse), and put the space in "Vampirus, the Bat God"',
    'apply' => static function (): void {
        $value = array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('settings')), 'Type', 'Field')['value'] ?? '';
        if (!in_array(strtolower((string)$value), ['text', 'mediumtext', 'longtext'], true)) {
            db_query('ALTER TABLE ' . db_prefix('settings') . " MODIFY COLUMN `value` text NOT NULL DEFAULT ('')");
        }
        $mount = array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('accounts')), 'Type', 'Field')['hashorse'] ?? '';
        if (preg_match('/\A(?:int|bigint)(?:\(\d+\))? unsigned\z/i', (string)$mount) !== 1) {
            db_query('ALTER TABLE ' . db_prefix('accounts') . " MODIFY COLUMN `hashorse` int(11) unsigned NOT NULL DEFAULT '0'");
        }
        db_query('UPDATE ' . db_prefix('creatures') . ' SET creaturename=? WHERE CAST(creaturename AS BINARY)=CAST(? AS BINARY)', true,
            ['Vampirus, the Bat God', 'Vampirus,the Bat God']);
    },
];
