<?php
// A ban on a long address (maintenance task 77; docs/history/maintenance/MAINT77-20261228.md): bans.ipfilter held 15 letters, an
// address with dots whole and no more, so a ban on one with colons, or on the start of one, could not be stored. It holds 40 now, as
// accounts.lastip does, and a fresh install makes it so. The column is read first: one that holds 40 or more is left as it is, so a
// rerun changes nothing. It only grows, so every ban stored before is kept as it was. No row and no other table changes.
return [
    'description' => 'Let a ban hold an address of 40 letters (bans.ipfilter)',
    'apply' => static function (): void {
        $types = array_column(db_query('SHOW COLUMNS FROM ' . db_prefix('bans')), 'Type', 'Field');
        if (preg_match('/\Avarchar\((\d+)\)\z/i', (string)($types['ipfilter'] ?? ''), $length) === 1 && (int)$length[1] >= 40) return;
        db_query('ALTER TABLE ' . db_prefix('bans') . " MODIFY COLUMN `ipfilter` varchar(40) NOT NULL DEFAULT ''");
    },
];
