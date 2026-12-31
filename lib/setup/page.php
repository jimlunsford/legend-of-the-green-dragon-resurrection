<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The web setup page's screens (Phase 6 task 5b; docs/history/phase-6/PHASE6-TASK4-WEB-OPS-DESIGN-20261106.md, sections 3.6 to 3.8), as
 * drawn for maintenance task 79 (docs/UI-DESIGN-SPEC.md, "Installing and upgrading").
 *
 * Every screen, refusals included, is drawn in the operator frame (resurrection_operator_page(), lib/operator_page.php):
 * the template that prepare_template() checks, with the copyright line, the license block and the Resurrection
 * attribution line, and the safe frame when the template fails. No MoTD, petition, mail or online list. The page is
 * drawn after the database work is done and the connection is closed, so drawing it runs no module and reads no game
 * data. No inline script, handler or style: the behaviors are data-rz-* attributes read by assets/ui/behaviors.js, and
 * the styles assets/ui/setup.css. A password, the database password and a token in use are never shown again; the token
 * the page suggests and the web maintenance address go through resurrection_secret_output().
 *
 * In the page's words the token file is "the setup file" and the configuration file "the settings file". A folder of the
 * server's is named only where the host needs it: when the setup file goes somewhere else than the game's folder
 * (LOGD_DBCONNECT), and when something can't be written, read or deleted.
 */
require_once __DIR__ . '/../operator_page.php';

/** The four steps at the top of every screen, for an install and for an upgrade. */
const RESURRECTION_SETUP_STEPS = [
    'install' => ['Checks', "Prove It's Yours", 'Fill In', 'Done'],
    'upgrade' => ['Checks', "Prove It's Yours", 'Upgrade', 'Done'],
];

/** The steps' numbers, as the screens name them. */
const RESURRECTION_SETUP_AT_CHECKS = 0;
const RESURRECTION_SETUP_AT_PROOF = 1;
const RESURRECTION_SETUP_AT_WORK = 2;
const RESURRECTION_SETUP_AT_DONE = 3;

/** Escape for HTML. */
function resurrection_setup_h(string $text): string {
    return resurrection_operator_text($text);
}

/** The row of steps: the ones before $at are done, $at is the one the host is on. */
function resurrection_setup_steps(string $mode, int $at): string {
    $html = '';
    foreach (RESURRECTION_SETUP_STEPS[$mode === 'upgrade' ? 'upgrade' : 'install'] as $number => $name) {
        $html .= '<li' . ($number === $at ? ' aria-current="step"' : ($number < $at ? ' class="rz-setup-passed"' : '')) . '>' . resurrection_setup_h($name)
            . ($number < $at ? '<span class="rz-sr"> (done)</span>' : '') . '</li>';
    }
    return '<ol class="rz-setup-steps">' . $html . '</ol>';
}

/**
 * Send a screen and stop: the steps, then $html. The database connection is closed first, and the frame is drawn with no
 * module, no setting and no game data (resurrection_operator_page()).
 *
 * @param list<string> $secrets the secrets $html shows once (resurrection_secret_output())
 */
function resurrection_setup_page(int $status, string $mode, int $at, string $title, string $html, #[\SensitiveParameter] array $secrets = []): never {
    while (ob_get_level() > 0) ob_end_clean();
    resurrection_setup_disconnect();
    $html = resurrection_setup_steps($mode, $at) . $html;
    resurrection_operator_page($status, $title, static function () use ($html, $secrets): void {
        if ($secrets !== []) {
            resurrection_secret_output($html, ...$secrets);
        } else {
            rawoutput($html);
        }
    }, null);
}

/** The empty 404 of every state the page does not answer in (the S2 guard's): no body and no cookie. */
function resurrection_setup_not_found(): never {
    while (ob_get_level() > 0) ob_end_clean();
    // A session opened only to look for a grant (the maintenance choice) is removed when it holds nothing, so a 404
    // leaves no session file behind; one that holds something is left as it was.
    if (session_status() === PHP_SESSION_ACTIVE) {
        if ($_SESSION === []) session_destroy();
        else session_abort();
    }
    header_remove('Set-Cookie');
    http_response_code(404);
    exit;
}

/**
 * The line at the top of a screen that was refused: why, and a link to each box it is about, the comma or the period after
 * a name inside its link, as the staff's forms have it.
 *
 * @param list<array{0: string, 1: string}> $boxes [the box's label, its id]
 */
function resurrection_setup_refused(string $why, array $boxes = []): string {
    $links = '';
    foreach ($boxes as $place => [$label, $id]) {
        $links .= ' <a href="#' . resurrection_setup_h($id) . '"><span>' . resurrection_setup_h($label) . '</span>' . ($place === count($boxes) - 1 ? '.' : ',') . '</a>';
    }
    return '<div class="rz-refused" role="alert">' . resurrection_setup_h($why) . $links . '</div>';
}

/** Something to know at the top of a screen that isn't a refusal: a warning, or (not $warning) a note. */
function resurrection_setup_notice(string $text, bool $warning = true): string {
    return '<p class="rz-setup-notice' . ($warning ? ' rz-setup-warning" role="alert"' : '" role="status"') . '>' . resurrection_setup_h($text) . '</p>';
}

/**
 * The opening of a setup form: always a POST to plain setup.php (no query string), with the CSRF token and the step. The
 * install's is sent as it is, empty boxes too: the page says everything that is wrong at once, where a browser stops at the
 * first box. The others keep the browser's own check, which the upgrade's box for the backup stands on.
 */
function resurrection_setup_form(string $step, bool $busy = false): string {
    return '<form class="rz-paperform" action="setup.php" method="POST" autocomplete="off"'
        . ($step === 'install' ? ' novalidate' : '') . ($busy ? ' data-rz-busy="rz-setup-busy"' : '') . '>' . resurrection_csrf_field()
        . '<input type="hidden" name="step" value="' . resurrection_setup_h($step) . '">';
}

/**
 * The end of a form: its button, quiet markup beside it, and the note behaviors.js shows while the request runs (hidden
 * until then).
 */
function resurrection_setup_submit(string $label, string $busy = '', string $beside = ''): string {
    return '<div class="rz-daybar"><button type="submit" class="button rz-button-primary rz-button-big">' . resurrection_setup_h($label) . '</button>' . $beside . '</div>'
        . ($busy !== '' ? '<p class="rz-setup-busy" id="rz-setup-busy" role="status" hidden>' . resurrection_setup_h($busy) . '</p>' : '')
        . '</form>';
}

/** A box's id. */
function resurrection_setup_id(string $name): string {
    return 'rz-setup-' . str_replace('_', '-', $name);
}

/** The attributes that tie a box to its help and to why it was refused. */
function resurrection_setup_told(string $id, bool $help, bool $why): string {
    $by = array_keys(array_filter([$id . '-why' => $why, $id . '-help' => $help]));
    return ($by === [] ? '' : ' aria-describedby="' . implode(' ', $by) . '"') . ($why ? ' aria-invalid="true"' : '');
}

/**
 * One labelled box, why it was refused, and its help. A password is always empty; any other box is filled with what was
 * typed before, escaped.
 */
function resurrection_setup_field(string $name, string $label, string $type = 'text', string $value = '', string $help = '', bool $required = true, string $why = ''): string {
    $id = resurrection_setup_id($name);
    return '<div class="rz-field"><label for="' . $id . '">' . resurrection_setup_h($label) . '</label>'
        . '<input type="' . $type . '" id="' . $id . '" name="' . resurrection_setup_h($name) . '" value="' . resurrection_setup_h($type === 'password' ? '' : $value) . '" autocomplete="off" autocapitalize="none" spellcheck="false"'
        . ($required ? ' required' : '') . resurrection_setup_told($id, $help !== '', $why !== '') . '>'
        . ($why !== '' ? '<p class="rz-why" id="' . $id . '-why">' . resurrection_setup_h($why) . '</p>' : '')
        . ($help !== '' ? '<p class="rz-help" id="' . $id . '-help">' . resurrection_setup_h($help) . '</p>' : '') . '</div>';
}

/** One box to tick, a card that is its label, whole: its name and a line about it. */
function resurrection_setup_tick(string $name, string $value, string $label, string $line, bool $ticked, bool $required = false, string $why = ''): string {
    $id = resurrection_setup_id($name);
    return '<div class="rz-setup-tick"><label><input type="checkbox" id="' . $id . '" name="' . resurrection_setup_h($name) . '" value="' . resurrection_setup_h($value) . '"' . ($ticked ? ' checked' : '') . ($required ? ' required' : '')
        . resurrection_setup_told($id, false, $why !== '') . '><span><b>' . resurrection_setup_h($label) . '</b><small>' . resurrection_setup_h($line) . '</small></span></label>'
        . ($why !== '' ? '<p class="rz-why" id="' . $id . '-why">' . resurrection_setup_h($why) . '</p>' : '') . '</div>';
}

/** A part's heading, and a few words at its end. */
function resurrection_setup_heading(string $text, string $aside = ''): string {
    return '<div class="rz-setup-head"><h2>' . resurrection_setup_h($text) . '</h2>' . ($aside === '' ? '' : '<span>' . resurrection_setup_h($aside) . '</span>') . '</div>';
}

/**
 * Lines of the upgrade's report, as the command prints them.
 *
 * @param list<string> $lines
 */
function resurrection_setup_lines(array $lines): string {
    return $lines === [] ? '' : '<pre class="rz-setup-paste">' . resurrection_setup_h(implode("\n", $lines)) . '</pre>';
}

/**
 * The preflight checks (section 3.6): PHP's version, the required extensions, memory_limit, the time a page may take
 * (max_execution_time, and whether set_time_limit() may be called; the worse of the two), the settings file or the folder
 * it goes in, and whether the request came over HTTPS.
 *
 * $phpVersion is the PHP version checked, PHP_VERSION unless a test passes another (Phase 6 task 32, F4).
 *
 * @return list<array{label: string, value: string, state: string}> state is ok, warning or fail (a hard failure)
 */
function resurrection_setup_preflight(string $mode, string $config, string $maxExecution, string $https, string $phpVersion = PHP_VERSION): array {
    $checks = [];
    $checks[] = resurrection_setup_php_check($phpVersion);
    $missing = array_values(array_filter(['ctype', 'filter', 'pdo', 'pdo_mysql', 'mbstring', 'json', 'session'], static fn (string $name): bool => !extension_loaded($name)));
    $checks[] = ['label' => 'PHP extensions', 'value' => $missing === [] ? 'All seven are there.' : 'Missing: ' . implode(', ', $missing) . '.', 'state' => $missing === [] ? 'ok' : 'fail'];
    $limit = (string)ini_get('memory_limit');
    $memory = resurrection_setup_bytes($limit);
    $checks[] = ['label' => 'Memory', 'value' => ($memory < 0 ? 'No limit' : $limit) . '. It needs 32M.', 'state' => $memory < 0 || $memory >= 32 * 1024 * 1024 ? 'ok' : 'fail'];
    $checks[] = resurrection_setup_time_check($maxExecution);
    if ($mode === 'install') {
        $writable = is_dir(dirname($config)) && is_writable(dirname($config));
        $checks[] = ['label' => 'The folder for its settings', 'value' => $writable ? 'It can write there.'
            : "PHP can't write in " . dirname($config) . '. Let PHP\'s user write there for the install, or make the settings file by hand, then load this page again.', 'state' => $writable ? 'ok' : 'warning'];
    } else {
        $checks[] = ['label' => 'The settings file', 'value' => "It's there.", 'state' => 'ok'];
    }
    $checks[] = ['label' => 'HTTPS', 'value' => $https, 'state' => 'ok'];
    return $checks;
}

/**
 * How long one page may take: a warning when the host's limit is under 30 seconds, or when the page may not ask for more.
 *
 * @return array{label: string, value: string, state: string}
 */
function resurrection_setup_time_check(string $maxExecution): array {
    $seconds = (int)$maxExecution;
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    $more = function_exists('set_time_limit') && !in_array('set_time_limit', $disabled, true);
    $limit = $seconds > 0 ? $seconds . ($seconds === 1 ? ' second' : ' seconds') : 'No limit';
    return ['label' => 'Time for one page', 'value' => $seconds > 0 || !$more ? $limit . ($more ? ', and it can ask for more.' : ", and it can't ask for more.") : $limit . '.',
        'state' => ($seconds > 0 && $seconds < 30) || !$more ? 'warning' : 'ok'];
}

/**
 * The PHP version check (Phase 6 task 32, F4): PHP 8.4 and 8.5 are ok; older fails, as composer.json allows only these
 * two; newer is a warning, since the project does not test it, and setup may continue.
 *
 * @return array{label: string, value: string, state: string}
 */
function resurrection_setup_php_check(string $version): array {
    if (version_compare($version, '8.4.0', '<')) return ['label' => 'PHP version', 'value' => $version . '. It needs 8.4 or 8.5.', 'state' => 'fail'];
    $newer = preg_match('/\A(\d+)\.(\d+)/', $version, $parts) === 1 && ((int)$parts[1] > 8 || ((int)$parts[1] === 8 && (int)$parts[2] > 5));
    if ($newer) return ['label' => 'PHP version', 'value' => $version . ". Not tested: it's made for 8.4 and 8.5.", 'state' => 'warning'];
    return ['label' => 'PHP version', 'value' => $version . '. It needs 8.4 or 8.5.', 'state' => 'ok'];
}

/** An ini size ("64M", "1G", "-1") in bytes; -1 for no limit. */
function resurrection_setup_bytes(string $value): int {
    $value = trim($value);
    if ($value === '' || $value === '-1') return -1;
    $number = (int)$value;
    return match (strtolower(substr($value, -1))) { 'g' => $number * 1024 ** 3, 'm' => $number * 1024 ** 2, 'k' => $number * 1024, default => $number };
}

/**
 * The checks, a row each.
 *
 * @param list<array{label: string, value: string, state: string}> $checks
 */
function resurrection_setup_checks_html(array $checks): string {
    $words = ['ok' => 'Good', 'warning' => 'Look at this', 'fail' => 'Fix this'];
    $html = '';
    foreach ($checks as $check) {
        $html .= '<li><div><b>' . resurrection_setup_h($check['label']) . '</b><small>' . resurrection_setup_h($check['value']) . '</small></div>'
            . '<span class="rz-setup-state-' . $check['state'] . '">' . $words[$check['state']] . '</span></li>';
    }
    return '<ul class="rz-setup-rows">' . $html . '</ul>';
}

/** An install's or an upgrade's title. */
function resurrection_setup_title(string $mode): string {
    return $mode === 'upgrade' ? 'Upgrade the Game' : 'Install the Game';
}

/**
 * Screen 1, both modes: the preflight, then a button to the token step when nothing fails.
 *
 * @param list<array{label: string, value: string, state: string}> $checks
 */
function resurrection_setup_screen_preflight(string $mode, array $checks, string $notice = ''): never {
    $of = static fn (string $state): array => array_column(array_filter($checks, static fn (array $check): bool => $check['state'] === $state), 'label');
    $failed = $of('fail') !== [];
    $look = $of('warning');
    $html = $notice;
    if ($failed) $html .= resurrection_setup_refused("Fix what's marked in your hosting panel, then load this page again.");
    else $html .= '<p class="rz-lead">' . ($look === [] ? 'All good. Nothing is changed yet.'
        : 'You can go on, but look at ' . resurrection_setup_h(implode(' and ', $look)) . ' first. Nothing is changed yet.') . '</p>';
    $html .= resurrection_setup_checks_html($checks);
    if (!$failed) $html .= resurrection_setup_form('token') . resurrection_setup_submit('Continue');
    resurrection_setup_page(200, $mode, RESURRECTION_SETUP_AT_CHECKS, resurrection_setup_title($mode), $html);
}

/**
 * How to make the setup file, in three steps, with a fresh suggested value (shown once, never stored): the file's lines,
 * complete, and the button that copies them. $folder is the folder it goes in, or '' for the game's own.
 *
 * @return array{0: string, 1: list<string>} the HTML, and the secrets it shows
 */
function resurrection_setup_file_html(string $folder, bool $upstream = false): array {
    $value = resurrection_setup_token_new();
    $file = RESURRECTION_SETUP_GUARD . "\n" . $value . ($upstream ? "\n" . RESURRECTION_SETUP_UPSTREAM : '');
    $many = $upstream ? 'three' : 'two';
    $html = '<ol class="rz-setup-howto"><li>In your hosting panel\'s file manager, open ' . ($folder === '' ? "the game's folder." : 'this folder: <code>' . resurrection_setup_h($folder) . '</code>') . '</li>'
        . '<li>Make a file named <code>' . RESURRECTION_SETUP_TOKEN_FILE . '</code>.</li>'
        . '<li>Paste these ' . $many . ' lines in it, and save.</li></ol>'
        . '<textarea id="rz-setup-file" class="rz-setup-paste" rows="' . ($upstream ? 4 : 3) . '" aria-label="The setup file\'s lines" readonly autocomplete="off" spellcheck="false">' . resurrection_setup_h($file) . '</textarea>'
        . '<button type="button" class="button rz-setup-copy" data-rz-copy="rz-setup-file" data-rz-copied="Copied" hidden>' . ($upstream ? 'Copy All Three Lines' : 'Copy Both Lines') . '</button>';
    return [$html, [$value]];
}

/** "If It Says No": the rest of the help about the setup file. Open when it was refused. */
function resurrection_setup_token_help(bool $open): string {
    $lines = [
        "The first line makes the file show nothing to anyone who asks for it. The second is a new random value, and this page doesn't keep it.",
        'You can use a value of your own: `' . RESURRECTION_SETUP_PREFIX . '`, then 32 letters from a to z and digits from 2 to 7, at least 12 of them different.',
        'Let only the server read the file (0600), if the file manager can.',
        "Make the file in the panel's file manager. Some FTP clients keep your computer's file time, and the page finds the file too old.",
        'If HTTPS ends at a proxy in front of this site, and PHP sees plain HTTP, add a third line, exactly `' . RESURRECTION_SETUP_UPSTREAM . '`.',
    ];
    return resurrection_operator_fold('If It Says No', '<ul class="rz-setup-list"><li>' . implode('</li><li>', array_map('resurrection_operator_line', $lines)) . '</li></ul>', $open);
}

/** The box the setup file's second line goes in. */
function resurrection_setup_token_field(string $why): string {
    return resurrection_setup_field('token', 'Now paste the second line here', 'text', '', 'It works once, for 60 minutes from when you saved the file.', true, $why);
}

/** Screen 2, install: the token step. $why is what the setup file was refused for. */
function resurrection_setup_screen_token_install(string $folder, string $why = ''): never {
    [$file, $secrets] = resurrection_setup_file_html($folder);
    $html = ($why === '' ? '' : resurrection_setup_refused($why))
        . $file . resurrection_setup_form('verify') . resurrection_setup_token_field($why) . resurrection_setup_submit('Continue')
        . resurrection_setup_token_help($why !== '');
    resurrection_setup_page($why === '' ? 200 : 403, 'install', RESURRECTION_SETUP_AT_PROOF, 'Install the Game', $html, $secrets);
}

/**
 * How many things a dry run's lines change: its steps and its modules, and one when it only makes the ledger.
 *
 * @param list<string> $pending
 */
function resurrection_setup_count(array $pending): int {
    return max(1, count(array_filter($pending, static fn (string $line): bool => str_starts_with($line, '- step ') || str_starts_with($line, '- module '))));
}

/**
 * Screen 2, upgrade: what the new version changes (the dry run's lines, word for word as the command prints them), the
 * backup, the setup file, then the form: the token, an administrator's login and password, and the backup box (section
 * 3.7).
 *
 * @param list<string> $pending the dry run's lines
 * @param array<string, string> $why the refused box's name => why
 */
function resurrection_setup_screen_token_upgrade(string $folder, array $pending, string $login, array $why = [], int $status = 200): never {
    [$file, $secrets] = resurrection_setup_file_html($folder);
    $count = resurrection_setup_count($pending);
    $said = static fn (string $name): string => $why[$name] ?? '';
    $html = ($why === [] ? '' : resurrection_setup_refused((string)reset($why)))
        . '<p class="rz-lead">The new version changes ' . ($count === 1 ? '1 thing' : $count . ' things') . ' in your database.</p>'
        . resurrection_setup_lines(array_values(array_diff($pending, ['Pending:', 'Dry run: nothing was changed.'])))
        . resurrection_setup_heading('Back It Up First')
        . "<p class=\"rz-setup-text\">An upgrade that stops partway can't be undone. The backup is your way back. Use your hosting panel's backup tool, or phpMyAdmin's Export (every table, as SQL), and keep a copy of the settings file too.</p>"
        . resurrection_setup_heading("Prove It's Yours") . $file
        . resurrection_setup_form('upgrade', true)
        . resurrection_setup_token_field($said('token'))
        . resurrection_setup_field('admin_login', 'Administrator login', 'text', $login, 'The first administrator, or another account with the top administrator flag.', true, $said('admin_login'))
        . resurrection_setup_field('admin_password', 'Administrator password', 'password', '', '', true, $said('admin_password'))
        . resurrection_setup_tick('backup', '1', 'I took a backup just now', 'The button waits for this', false, true, $said('backup'))
        . resurrection_setup_submit('Upgrade', 'Upgrading. Keep this page open.')
        . resurrection_setup_token_help($said('token') !== '');
    resurrection_setup_page($status, 'upgrade', RESURRECTION_SETUP_AT_PROOF, 'Upgrade the Game', $html, $secrets);
}

/** The form's boxes that can be refused, in its order, and the name each has in the line at the top. */
const RESURRECTION_SETUP_BOXES = ['db_host' => 'Server', 'db_name' => 'Name', 'db_user' => 'User', 'db_pass' => 'Database password', 'db_prefix' => 'Prefix',
    'admin_login' => 'Login', 'admin_password' => 'Password', 'admin_password2' => 'The same again', 'admin_email' => 'Email'];

/**
 * Screen 3, install: the form. The database's boxes only when there is no settings file yet. Refused, it comes back with
 * what was typed, but for the passwords: $refused at the top with a link to each wrong box, and why beside each.
 *
 * @param array<string, string> $typed the non-secret values typed before; empty the first time
 * @param array<string, string> $why a box's name => why it was refused
 */
function resurrection_setup_screen_form(string $mode, #[\SensitiveParameter] array $typed, string $refused = '', array $why = [], int $status = 200): never {
    $value = static fn (string $name, string $default = ''): string => $typed[$name] ?? $default;
    $said = static fn (string $name): string => $why[$name] ?? '';
    $boxes = [];
    foreach (RESURRECTION_SETUP_BOXES as $name => $label) if (isset($why[$name])) $boxes[] = [$label, resurrection_setup_id($name)];
    $html = ($refused === '' ? '' : resurrection_setup_refused($refused, $boxes)) . resurrection_setup_form('install', true);
    if ($mode === 'install') {
        $html .= resurrection_setup_heading('Your Database', 'Made in your hosting panel, and empty')
            . resurrection_setup_field('db_host', 'Server', 'text', $value('db_host', 'localhost'), 'Often localhost. Your panel says which.', true, $said('db_host'))
            . resurrection_setup_field('db_name', 'Name', 'text', $value('db_name'), '', true, $said('db_name'))
            . resurrection_setup_field('db_user', 'User', 'text', $value('db_user'), '', true, $said('db_user'))
            . resurrection_setup_field('db_pass', 'Password', 'password', '', '', true, $said('db_pass'))
            . resurrection_operator_fold('The database is shared', resurrection_setup_field('db_prefix', 'A prefix for the game\'s tables', 'text', $value('db_prefix'),
                'Letters, digits and underscores. 20 at most. Leave it empty unless something else uses this database.', false, $said('db_prefix')), $value('db_prefix') !== '' || $said('db_prefix') !== '');
    } else {
        $html .= resurrection_setup_heading('Your Database')
            . '<p class="rz-setup-text">The settings file is there already, and the database it names is empty. The game goes in that one.</p>';
    }
    $html .= resurrection_setup_heading('You, the First Administrator')
        . resurrection_setup_field('admin_login', 'Login', 'text', $value('admin_login'), '3 to 25 letters and digits, a letter first.', true, $said('admin_login'))
        . resurrection_setup_field('admin_password', 'Password', 'password', '', 'At least 12 characters. A short sentence works.', true, $said('admin_password'))
        . resurrection_setup_field('admin_password2', 'The same again', 'password', '', '', true, $said('admin_password2'))
        . resurrection_setup_field('admin_email', 'Email', 'email', $value('admin_email'), 'You can leave this empty.', false, $said('admin_email'))
        . resurrection_setup_tick('modules', 'recommended', 'Turn on the usual modules', 'The Dark Horse, the drinks, the races and the rest', $value('modules', 'recommended') === 'recommended')
        . resurrection_setup_submit('Install', 'Installing. Keep this page open.')
        . '<p class="rz-hint">It takes up to a minute.</p>';
    resurrection_setup_page($status, 'install', RESURRECTION_SETUP_AT_WORK, 'Install the Game', $html);
}

/** A setup file that PHP could not delete: which one, and that it is spent. */
function resurrection_setup_undeleted(string $tokenPath): string {
    return resurrection_setup_notice("PHP couldn't delete the setup file, " . $tokenPath . ". Delete it now. It can't be used again, but it shouldn't stay on the server.");
}

/**
 * Screen 4, install: the maintenance choice (decision 3: web maintenance stays off unless the host picks it here), then
 * what the install did.
 *
 * @param array{tables: int, modules_installed: int, modules_active: int, administrator: int, state: string} $result
 */
function resurrection_setup_screen_installed(array $result, string $login, bool $configWritten, bool $deleted, string $tokenPath): never {
    $card = static fn (string $value, string $name, string $line, bool $picked): string => '<label><input type="radio" id="rz-setup-maintenance-' . $value . '" name="maintenance" value="' . $value . '"' . ($picked ? ' checked' : '') . '>'
        . '<span><b>' . resurrection_setup_h($name) . '</b><small>' . resurrection_operator_line($line) . '</small></span></label>';
    $did = 'Made ' . (int)$result['tables'] . ' tables. Turned on ' . ((int)$result['modules_active'] === 0 ? 'none' : (int)$result['modules_active']) . ' of ' . (int)$result['modules_installed'] . ' modules. '
        . ($configWritten ? 'Wrote its settings file, readable only by the server. ' : 'Used the settings file that was there. ')
        . ($deleted ? "Deleted the setup file, which can't be used again." : "Couldn't delete the setup file.");
    $html = ($deleted ? '' : resurrection_setup_undeleted($tokenPath))
        . '<p class="rz-lead">Your game is ready. One thing left to pick.</p>'
        . resurrection_setup_form('maintenance')
        . '<fieldset class="rz-setup-kinds"><legend>What runs the daily maintenance</legend>'
        . $card('cron', 'A schedule on my server', "Best. In your hosting panel, run `php cron.php` in the game's folder, every 15 minutes", true)
        . $card('web', 'A web address', 'For a panel that can only fetch an address. You see it once, on the next page', false) . '</fieldset>'
        . resurrection_setup_submit('Save the Choice', '', '<a class="rz-quietlink" href="index.php">Log in as ' . resurrection_setup_h($login) . '</a>')
        . resurrection_setup_heading('What It Did') . '<p class="rz-hint">' . resurrection_setup_h($did) . '</p>';
    resurrection_setup_page(200, 'install', RESURRECTION_SETUP_AT_DONE, 'The Game Is Installed', $html);
}

/** Screen 5, install: the maintenance choice made; for web maintenance, the address shown once. */
function resurrection_setup_screen_maintenance(#[\SensitiveParameter] ?string $secret, #[\SensitiveParameter] ?string $address, string $base): never {
    if ($secret === null || $address === null) {
        $html = '<p class="rz-lead">' . resurrection_operator_line("In your hosting panel, run `php cron.php` in the game's folder, every 15 minutes, with the panel's PHP.") . '</p>'
            . '<p class="rz-hint rz-setup-after">Web Maintenance, in the staff\'s menu, says how the last run went. It stays off until you turn it on there.</p>'
            . resurrection_operator_ways('Log In', 'index.php');
        resurrection_setup_page(200, 'install', RESURRECTION_SETUP_AT_DONE, 'Daily Maintenance', $html);
    }
    $html = resurrection_webcron_once_html($address, $secret, $base) . '<div class="rz-daybar"><a class="rz-quietlink" href="index.php">Log In</a></div>';
    resurrection_setup_page(200, 'install', RESURRECTION_SETUP_AT_DONE, 'Daily Maintenance', $html, [$secret, $address]);
}

/**
 * What this part of the upgrade did, in the command's lines: a line for each step and module, without what was pending,
 * which the page before said, and without the report's sum of it all, which the page says itself.
 *
 * @param list<string> $lines the report's lines
 * @return list<string>
 */
function resurrection_setup_applied(array $lines): array {
    $from = array_search('Applying:', $lines, true);
    return $from === false ? [] : array_values(array_filter(array_slice($lines, $from + 1), static fn (string $line): bool => str_starts_with($line, '- ')));
}

/**
 * The upgrade's progress: how much is done, what this request applied, and Continue while something remains; or done.
 *
 * @param list<string> $lines the report's lines
 */
function resurrection_setup_screen_progress(array $lines, int $applied, int $total, bool $done, bool $deleted, string $tokenPath): never {
    if ($done) {
        $html = ($deleted ? '' : resurrection_setup_undeleted($tokenPath))
            . '<p class="rz-lead">Your game is up to date. ' . $applied . ' of ' . $total . ' done.</p>'
            . resurrection_operator_ways('Back to the Game', 'index.php')
            . resurrection_setup_lines(resurrection_setup_applied($lines))
            . '<p class="rz-hint">' . ($deleted ? 'The setup file was deleted. ' : '') . 'Check that daily maintenance still runs.</p>';
        resurrection_setup_page(200, 'upgrade', RESURRECTION_SETUP_AT_DONE, 'The Upgrade Is Done', $html);
    }
    $html = '<p class="rz-lead" id="rz-setup-far"><b>' . $applied . ' of ' . $total . '</b> done. Keep this page open.</p>'
        . '<progress class="rz-setup-bar" max="' . $total . '" value="' . $applied . '" aria-labelledby="rz-setup-far"></progress>'
        . resurrection_setup_lines(resurrection_setup_applied($lines))
        . '<p class="rz-hint rz-setup-after">It runs in parts, so no page takes longer than your host allows.</p>'
        . resurrection_setup_form('continue', true)
        . resurrection_setup_submit('Continue', 'Upgrading. Keep this page open.');
    resurrection_setup_page(200, 'upgrade', RESURRECTION_SETUP_AT_WORK, 'Upgrading', $html);
}

/** A refusal or failure on its own screen, with a way back to the start. $more is markup. */
function resurrection_setup_screen_message(int $status, string $mode, int $at, string $title, string $text, string $more = ''): never {
    resurrection_setup_page($status, $mode, $at, $title, resurrection_setup_refused($text) . $more . resurrection_operator_ways('Start Again', 'setup.php'));
}

/**
 * Plain HTTP from anywhere but this machine (decision 5, T23). The screen says that the setup file's third line exists,
 * and shows the three-line file, so a host whose HTTPS ends at a proxy is not stranded.
 */
function resurrection_setup_screen_plain_http(string $mode, string $folder): never {
    [$file, $secrets] = resurrection_setup_file_html($folder, true);
    $html = resurrection_setup_refused('This page needs HTTPS. Its forms carry passwords.')
        . '<ol class="rz-setup-howto"><li>Turn on HTTPS for the site in your hosting panel. Most offer a free certificate.</li><li>Open this page again with <code>https://</code> in front.</li></ol>'
        . resurrection_operator_fold('HTTPS Is Already On, in Front of This Site', '<p>' . resurrection_operator_line('Then a proxy in front of the site takes the HTTPS, and PHP sees plain HTTP. The setup file can say so with a third line, exactly `' . RESURRECTION_SETUP_UPSTREAM
            . "`. The page takes the proxy's word (`X-Forwarded-Proto: https`) for that file alone, until it's used or 60 minutes old, and never otherwise.") . '</p>' . $file . '<p>Then load this page again.</p>');
    resurrection_setup_page(403, $mode, RESURRECTION_SETUP_AT_CHECKS, resurrection_setup_title($mode), $html, $secrets);
}
