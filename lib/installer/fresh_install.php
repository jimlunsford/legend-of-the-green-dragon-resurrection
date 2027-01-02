<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** The supported fresh-install path. Never modifies an existing database. */
require_once __DIR__ . '/../../src/Security/Passwords.php';
require_once __DIR__ . '/../../src/Installation/InstallRefused.php';
require_once __DIR__ . '/../all_tables.php';
require_once __DIR__ . '/../tabledescriptor.php';
require_once __DIR__ . '/../accounts.php';
require_once __DIR__ . '/bundled_modules.php';
require_once __DIR__ . '/../upgrade.php';

/** The install's advisory lock for this database. The upgrade command takes it too (lib/upgrade.php). */
function resurrection_install_lock_name(): string {
    $database = $GLOBALS['dbinfo']['connection']->query('SELECT DATABASE()')->fetchColumn();
    return 'resurrection-install-' . substr(hash('sha256', (string)$database), 0, 32);
}

function resurrection_install_state(): string {
    $tables = db_query('SHOW TABLES');
    if (db_num_rows($tables) === 0) { return 'empty'; }
    if (db_table_exists(db_prefix('settings'))) {
        $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('settings'))), 'Field');
        if (!in_array('setting', $columns, true) || !in_array('value', $columns, true)) { return 'populated'; }
        $result = db_query('SELECT setting,value FROM ' . db_identifier(db_prefix('settings')) . ' WHERE setting IN (?,?)', false, ['resurrection_install', 'installer_version']);
        $state = array_column($result, 'value', 'setting');
        if (($state['resurrection_install'] ?? '') === 'complete') { return 'installed'; }
        if (isset($state['installer_version']) && str_starts_with($state['installer_version'], '1.') && db_table_exists(db_prefix('accounts'))) {
            $columns = array_column(db_query('SHOW COLUMNS FROM ' . db_identifier(db_prefix('accounts'))), 'Field');
            if (!array_diff(['acctid', 'login', 'password'], $columns)) { return 'unsupported-1.1.2'; }
        }
    }
    return 'populated';
}

/** Refuse an install into a database that is not empty, with the reason; nothing has been changed. */
function resurrection_refuse_install_state(string $state): void {
    if ($state === 'empty') { return; }
    throw new \Resurrection\Installation\InstallRefused(match ($state) {
        'installed' => 'Installation is complete. Fresh installation is locked. Nothing was changed.',
        // No 1.1.2 game is upgraded or migrated (ROADMAP.md, Phase 4 decisions).
        'unsupported-1.1.2' => 'This database holds a Legend of the Green Dragon 1.1.2 game, which is unsupported: Resurrection does not upgrade or migrate a 1.1.2 database. The only path is a fresh install into an empty database. Nothing was changed.',
        default => 'The database is not empty. A fresh install needs an empty database. Nothing was changed.',
    });
}

/**
 * The modules an install choice activates: "recommended" (the default of scripts/install.php) or "none".
 * @return list<string>
 */
function resurrection_install_module_plan(string $choice): array {
    return match ($choice) {
        'recommended' => resurrection_recommended_modules(),
        'none' => [],
        default => throw new \Resurrection\Installation\InstallRefused('Unknown module choice. Use --modules=recommended or --modules=none.'),
    };
}

/**
 * Account mail's two tables (Phase 6 task 13a; docs/history/phase-6/PHASE6-TASK12-ACCOUNT-MAIL-DESIGN-20261112.md, section 7): every
 * token, hashed, and the log the limits count. upgrades/0001-account-mail.php holds its own literal copy, because a
 * step on main never changes.
 * @return array<string, array<string, array<string, mixed>>>
 */
function resurrection_account_mail_schema(): array {
    return [
        'account_tokens' => [
            'tokenid' => ['name' => 'tokenid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'purpose' => ['name' => 'purpose', 'type' => 'varchar(16)', 'default' => ''],
            'tokenhash' => ['name' => 'tokenhash', 'type' => 'char(64)', 'default' => ''],
            'address' => ['name' => 'address', 'type' => 'varchar(128)', 'default' => ''],
            'authversion' => ['name' => 'authversion', 'type' => 'int unsigned', 'default' => '0'],
            'created' => ['name' => 'created', 'type' => 'datetime'],
            'expires' => ['name' => 'expires', 'type' => 'datetime'],
            'opened' => ['name' => 'opened', 'type' => 'tinyint(4) unsigned', 'default' => '0'],
            'used' => ['name' => 'used', 'type' => 'datetime', 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'tokenid'],
            'key-tokenhash' => ['name' => 'tokenhash', 'type' => 'unique key', 'columns' => 'tokenhash'],
            'key-account' => ['name' => 'account', 'type' => 'key', 'columns' => 'acctid,purpose'],
            'key-expires' => ['name' => 'expires', 'type' => 'key', 'columns' => 'expires'],
        ],
        'account_mail_log' => [
            'eventid' => ['name' => 'eventid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'date' => ['name' => 'date', 'type' => 'datetime'],
            'purpose' => ['name' => 'purpose', 'type' => 'varchar(16)', 'default' => ''],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'addresskey' => ['name' => 'addresskey', 'type' => 'char(64)', 'default' => ''],
            'requesterkey' => ['name' => 'requesterkey', 'type' => 'varchar(40)', 'default' => ''],
            'result' => ['name' => 'result', 'type' => 'varchar(16)', 'default' => ''],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'eventid'],
            'key-date' => ['name' => 'date', 'type' => 'key', 'columns' => 'date'],
            'key-account' => ['name' => 'account', 'type' => 'key', 'columns' => 'purpose,acctid,date'],
            'key-address' => ['name' => 'address', 'type' => 'key', 'columns' => 'addresskey,date'],
            'key-requester' => ['name' => 'requester', 'type' => 'key', 'columns' => 'requesterkey,date'],
        ],
    ];
}

/**
 * The one feed's tables, five of maintenance task 95 (lib/posts.php), one of task 97 and one of task 100: who likes which line, who reported which and why, the times of the
 * lines their authors took down, and who follows and who blocks whom. The reports', the follows' and the blocks' are The Crier's Board's
 * (modules/criersboard.php), made for the core. upgrades/0018-one-feed-ground.php holds its own literal copy, because a step on main never
 * changes; the columns the talk's own two tables have since then are in lib/all_tables.php.
 * @return array<string, array<string, array<string, mixed>>>
 */
function resurrection_posts_schema(): array {
    return [
        'commentary_likes' => [
            'commentid' => ['name' => 'commentid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'likedate' => ['name' => 'likedate', 'type' => 'datetime'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'commentid,acctid'],
            'key-acctid' => ['name' => 'acctid', 'type' => 'key', 'columns' => 'acctid'],
        ],
        'commentary_reports' => [
            'commentid' => ['name' => 'commentid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'reporter' => ['name' => 'reporter', 'type' => 'int(11) unsigned', 'default' => '0'],
            'reason' => ['name' => 'reason', 'type' => 'varchar(100)', 'default' => ''],
            'reportdate' => ['name' => 'reportdate', 'type' => 'datetime'],
            'closed' => ['name' => 'closed', 'type' => 'int(11) unsigned', 'default' => '0'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'commentid,reporter'],
            'key-open' => ['name' => 'open', 'type' => 'key', 'columns' => 'closed,commentid'],
            'key-reporter' => ['name' => 'reporter', 'type' => 'key', 'columns' => 'reporter,closed'],
        ],
        // Whom a line calls, and the name as it was typed (maintenance task 100, upgrades/0023-names-called.php, lib/post_names.php).
        'commentary_names' => [
            'commentid' => ['name' => 'commentid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'name' => ['name' => 'name', 'type' => 'varchar(60)', 'default' => ''],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'commentid,acctid'],
            'key-player' => ['name' => 'player', 'type' => 'key', 'columns' => 'acctid,commentid'],
        ],
        'commentary_taken' => [
            'takenid' => ['name' => 'takenid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'author' => ['name' => 'author', 'type' => 'int(11) unsigned', 'default' => '0'],
            'postdate' => ['name' => 'postdate', 'type' => 'datetime'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'takenid'],
            'key-author' => ['name' => 'author', 'type' => 'key', 'columns' => 'author,postdate'],
        ],
        'account_follows' => [
            'follower' => ['name' => 'follower', 'type' => 'int(11) unsigned', 'default' => '0'],
            'followed' => ['name' => 'followed', 'type' => 'int(11) unsigned', 'default' => '0'],
            'followdate' => ['name' => 'followdate', 'type' => 'datetime'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'follower,followed'],
            'key-followed' => ['name' => 'followed', 'type' => 'key', 'columns' => 'followed,follower'],
        ],
        'account_blocks' => [
            'blocker' => ['name' => 'blocker', 'type' => 'int(11) unsigned', 'default' => '0'],
            'blocked' => ['name' => 'blocked', 'type' => 'int(11) unsigned', 'default' => '0'],
            'blockdate' => ['name' => 'blockdate', 'type' => 'datetime'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'blocker,blocked'],
            'key-blocked' => ['name' => 'blocked', 'type' => 'key', 'columns' => 'blocked,blocker'],
        ],
        // The last reply each player has seen (maintenance task 97, upgrades/0020-the-feed.php, lib/feed.php).
        'account_feed' => [
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'repliesseen' => ['name' => 'repliesseen', 'type' => 'int(11) unsigned', 'default' => '0'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'acctid'],
        ],
    ];
}

/**
 * A player's page (maintenance task 98; lib/player_page.php): what a player put there, one row a player; the reports of a page, made as commentary_reports
 * is; and the record of what staff took off one. upgrades/0021-a-players-page.php and 0022-the-staffs-side.php hold their own literal copies, because a step on main
 * never changes.
 * @return array<string, array<string, array<string, mixed>>>
 */
function resurrection_pages_schema(): array {
    $link = static fn (int $n): array => ['name' => 'link' . $n, 'type' => 'varchar(255)', 'default' => ''];
    return [
        'account_pages' => [
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'motto' => ['name' => 'motto', 'type' => 'varchar(255)', 'default' => ''],
            'mottoblocked' => ['name' => 'mottoblocked', 'type' => 'tinyint(4) unsigned', 'default' => '0'],
            'link1' => $link(1), 'link2' => $link(2), 'link3' => $link(3), 'link4' => $link(4), 'link5' => $link(5),
            'banner' => ['name' => 'banner', 'type' => 'varchar(32)', 'default' => ''],
            'pinned' => ['name' => 'pinned', 'type' => 'int(11) unsigned', 'default' => '0'],
            'changed' => ['name' => 'changed', 'type' => 'datetime', 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'acctid'],
        ],
        'account_page_reports' => [
            'reportid' => ['name' => 'reportid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'reporter' => ['name' => 'reporter', 'type' => 'int(11) unsigned', 'default' => '0'],
            'reason' => ['name' => 'reason', 'type' => 'varchar(100)', 'default' => ''],
            'reportdate' => ['name' => 'reportdate', 'type' => 'datetime'],
            'closed' => ['name' => 'closed', 'type' => 'int(11) unsigned', 'default' => '0'],
            // The page as it stood, until the report is closed (maintenance task 99).
            'was' => ['name' => 'was', 'type' => 'text', 'null' => true],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'reportid'],
            'key-open' => ['name' => 'open', 'type' => 'key', 'columns' => 'closed,acctid'],
            'key-page' => ['name' => 'page', 'type' => 'key', 'columns' => 'acctid,reporter'],
            'key-reporter' => ['name' => 'reporter', 'type' => 'key', 'columns' => 'reporter,closed'],
        ],
        // The record of what staff took off a page, a row a press (maintenance task 99, upgrades/0022-the-staffs-side.php, lib/moderation_acts.php).
        'moderatedpages' => [
            'modid' => ['name' => 'modid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'],
            'acctid' => ['name' => 'acctid', 'type' => 'int(11) unsigned', 'default' => '0'],
            'moderator' => ['name' => 'moderator', 'type' => 'int(11) unsigned', 'default' => '0'],
            'moddate' => ['name' => 'moddate', 'type' => 'datetime'],
            'reason' => ['name' => 'reason', 'type' => 'varchar(255)', 'default' => ''],
            'parts' => ['name' => 'parts', 'type' => 'text'],
            'key-PRIMARY' => ['name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'modid'],
            'key-acctid' => ['name' => 'acctid', 'type' => 'key', 'columns' => 'acctid'],
        ],
    ];
}

/** @return array<string, array<string, array<string, mixed>>> */
function resurrection_fresh_schema(): array {
    $tables = get_all_tables();
    foreach ($tables as $table => &$columns) {
        unset($columns['RequireMyISAM']);
        foreach ($columns as $name => &$column) {
            if (str_contains($column['type'], 'key')) { continue; }
            if (in_array($column['type'], ['date', 'datetime'], true)) {
                // Dates mean "not yet" when NULL. News dates are part of a PK,
                // so every news insertion must supply its actual publication date.
                if (str_starts_with($column['default'] ?? '', '0000-')) {
                    unset($column['default']);
                    if ($table !== 'news' || $name !== 'newsdate') { $column['null'] = true; }
                }
            } elseif (!isset($column['default']) && !($column['null'] ?? false) && !isset($column['extra'])) {
                // Explicitly retain the historical empty-string/zero value semantics,
                // without depending on the database's permissive implicit defaults.
                $column['default'] = preg_match('/(?:int|double|float|decimal)/', $column['type']) ? '0' : '';
            }
        }
        unset($column);
    }
    unset($columns);
    $tables['accounts']['password']['type'] = 'varchar(255)';
    $tables['accounts']['authversion'] = ['name' => 'authversion', 'type' => 'int unsigned', 'default' => '0'];
    $tables['accounts']['lastnewday'] = ['name' => 'lastnewday', 'type' => 'varchar(10)', 'default' => ''];
    $tables['accounts']['key-login']['type'] = 'unique key';
    $tables['accounts']['superuser']['default'] = '0';
    // Account mail (Phase 6 task 13a, S11): the same objects as upgrades/0001-account-mail.php, which a fresh install
    // records as applied. UpgradeTest holds the two to the same schema.
    $tables['accounts']['emailverified'] = ['name' => 'emailverified', 'type' => 'varchar(128)', 'default' => ''];
    foreach (resurrection_account_mail_schema() as $table => $descriptor) { $tables[$table] = $descriptor; }
    // The mail limit (Maintenance task 4, J3; lib/abuse_limits.php) counts one sender's recent mail by this index, the
    // same one upgrades/0005-abuse-limits.php adds, which a fresh install records as applied.
    $tables['mail']['key-originator'] = ['name' => 'originator', 'type' => 'key', 'columns' => 'originator,sent'];
    // The one feed (maintenance task 95): the same tables as upgrades/0018-one-feed-ground.php, which a fresh install records as applied.
    foreach (resurrection_posts_schema() as $table => $descriptor) { $tables[$table] = $descriptor; }
    // A player's page (maintenance task 98): the same tables as upgrades/0021-a-players-page.php and 0022-the-staffs-side.php, recorded as applied too.
    foreach (resurrection_pages_schema() as $table => $descriptor) { $tables[$table] = $descriptor; }
    // Resurrection's applied upgrade steps (lib/upgrade.php).
    $tables['upgrade_steps'] = resurrection_upgrade_ledger_descriptor();
    return $tables;
}

/**
 * @param list<string> $activate installed bundled modules to activate (resurrection_install_module_plan())
 * @return array{tables: int, modules_installed: int, modules_active: int, administrator: int, state: string}
 */
function resurrection_fresh_install(string $login, #[\SensitiveParameter] string $password, string $email, array $activate): array {
    // Validate credentials and the module plan before any DDL, without logging them.
    resurrection_validate_account($login, $email);
    if (array_diff($activate, resurrection_bundled_modules()) || count(array_unique($activate)) !== count($activate)) {
        throw new InvalidArgumentException('Only bundled modules, each once, can be activated.');
    }
    $hash = \Resurrection\Security\Passwords::hash($password);
    // The steps that exist now are part of this install's schema; a step file that cannot be read refuses it first.
    $steps = \Resurrection\Upgrade\StepCatalog::ids(resurrection_upgrade_steps_directory());
    $db = $GLOBALS['dbinfo']['connection'];
    $lock = resurrection_install_lock_name();
    $result = db_query('SELECT GET_LOCK(?, 0) AS acquired', true, [$lock]);
    if (db_fetch_assoc($result)['acquired'] !== '1') { throw new RuntimeException('Another installation is in progress.'); }
    try {
        resurrection_refuse_install_state(resurrection_install_state());
        $result = db_query('SELECT @@sql_mode AS modes');
        $modes = db_fetch_assoc($result)['modes'];
        if (!str_contains($modes, 'STRICT_TRANS_TABLES') && !str_contains($modes, 'STRICT_ALL_TABLES')) {
            throw new RuntimeException('Strict SQL mode is required.');
        }
        foreach (resurrection_fresh_schema() as $table => $descriptor) {
            $GLOBALS['fresh_install_phase'] = 'schema:' . $table;
            db_query(table_create_from_descriptor(db_prefix($table), $descriptor));
        }
        // Execute the preserved chronological fresh seed path, including its
        // final oldcreatureexp cleanup. Never use it as an upgrade mechanism.
        $sql_upgrade_statements = require __DIR__ . '/installer_sqlstatements.php';
        if (!$sql_upgrade_statements) { throw new RuntimeException('Fresh seed data is missing.'); }
        foreach ($sql_upgrade_statements as $version => $statements) {
            foreach ($statements as $index => $sql) {
                if (str_starts_with($sql, '1|')) { continue; }
                $GLOBALS['fresh_install_phase'] = 'seed:' . $version . ':' . $index;
                db_query($sql);
            }
        }
        $default_settings = require __DIR__ . '/installer_default_settings.php';
        if (!$default_settings) { throw new RuntimeException('Default settings are missing.'); }
        $GLOBALS['fresh_install_phase'] = 'settings';
        foreach ($default_settings as $name => $value) {
            db_query('INSERT IGNORE INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?)', true, [$name, (string)$value]);
        }
        $GLOBALS['settings'] = null;
        savesetting('charset', 'UTF-8');
        // Maintenance task 11: the game ships in English only, so it offers English only (1.1.2 listed six languages it
        // has no translations for). upgrades/0008-game-settings-cleanup.php does the same for an install from before.
        savesetting('serverlanguages', 'en,English');
        // The install's secret for the signed form tokens of visitors who are not signed in (Maintenance task 2): 32
        // random bytes, hex, made for this install alone. upgrades/0004-anonymous-form-secret.php makes it for an install
        // from before. It is never shown, logged or kept in a page (lib/web_security.php reads it).
        $GLOBALS['fresh_install_phase'] = 'form secret';
        db_query('INSERT INTO ' . db_prefix('settings') . ' (setting,value) VALUES (?,?)', true, ['anon_form_secret', bin2hex(random_bytes(32))]);
        // Install only the fixed 29 shipped modules, all inactive until the final transaction activates the plan.
        resurrection_install_bundled_modules();
        // No external mail or payments are required by a fresh installation.
        // The activations, the administrator and the completion marker commit together or not at all: a failure
        // leaves every module inactive and the install not complete.
        $db->beginTransaction();
        resurrection_activate_installed_modules($activate);
        $GLOBALS['fresh_install_phase'] = 'administrator';
        // 1.1.2's set (installer_stage_10.php) without the flags of the removed payment log, SQL console and source viewer.
        $admin = resurrection_insert_account($login, $hash, $email, SU_MEGAUSER | SU_EDIT_MOUNTS | SU_EDIT_CREATURES |
            SU_EDIT_PETITIONS | SU_EDIT_COMMENTS | SU_EDIT_DONATIONS | SU_EDIT_USERS | SU_EDIT_CONFIG | SU_INFINITE_DAYS |
            SU_EDIT_EQUIPMENT | SU_DEVELOPER | SU_POST_MOTD | SU_MODERATE_CLANS | SU_EDIT_RIDDLES | SU_MANAGE_MODULES |
            SU_AUDIT_MODERATION | SU_NEVER_EXPIRE);
        // 1.1.2's installer_version setting is no longer written: it was the version shown, used as the install
        // marker. The completion marker and the applied steps are the database's state (lib/upgrade.php).
        foreach ($steps as $step) { resurrection_upgrade_record($step); }
        savesetting('resurrection_install', 'complete');
        $db->commit();
        $active = db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('modules') . ' WHERE active=1');
        return ['tables' => db_num_rows(db_query('SHOW TABLES')), 'modules_installed' => count(resurrection_bundled_modules()), 'modules_active' => (int)db_fetch_assoc($active)['n'], 'administrator' => $admin, 'state' => resurrection_install_state()];
    } finally {
        if ($db->inTransaction()) { $db->rollBack(); }
        db_query('SELECT RELEASE_LOCK(?)', false, [$lock]);
    }
}
