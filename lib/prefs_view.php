<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/prefs_email.php';
require_once __DIR__ . '/getting_in.php';
require_once __DIR__ . '/abuse_limits.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/showform.php';
require_once __DIR__ . '/../src/Security/MailContent.php';
require_once __DIR__ . '/../src/Security/NavigationState.php';
/**
 * Preferences (maintenance task 73, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "Preferences"): its parts, each a line
 * that opens with no script, with its name and what it is set to, and a form of its own that takes its own fields and no others.
 * A saved part answers with a redirect to the page, where it stands open with one line on what was saved; a refused one with the
 * page again, that part open, why at its top and what was typed in its boxes, but never a password. What a preference is called,
 * holds and does is what it was. prefs.php asks these functions; the address's part is lib/prefs_email.php's.
 */

/** The parts that prefs.php?op=save takes, each with the fields it sends. */
const RESURRECTION_PREFS_FIELDS = [
    'talk' => ['timestamp', 'timeformat', 'timeoffset', 'nojump'],
    'mail' => ['emailonmail', 'systemmail', 'dirtyemail'],
    'password' => ['currentpassword', 'pass1', 'pass2'],
    'language' => ['language', 'ihavenocheer'],
    'staff' => ['tabconfig'],
];

/** The id of the line in an open part that says what was saved or why nothing was: its form's address ends in it. */
const RESURRECTION_PREFS_SAID = 'rz-prefs-said';

/** A form that was used already, or whose page is too old. */
const RESURRECTION_PREFS_USED = 'That action has expired. Nothing was changed.';

// ---------------------------------------------------------------------------------------------------------------------
// Saving a part.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A part that was refused: the page's status, why, in one line, the box it is about, and what was typed. A password is never
 * among what was typed.
 *
 * @param array<string, string> $typed
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_refused(string $part, int $status, string $why, string $field = '', array $typed = []): array {
    return ['part' => $part, 'status' => $status, 'why' => $why, 'field' => $field, 'typed' => $typed];
}

/**
 * A part is saved: back to the page, which shows it open with its line, once. $said names the line (resurrection_prefs_saved()),
 * and the session keeps that name and the changed preferences' names, never a value.
 *
 * @param list<string> $changed
 */
function resurrection_prefs_go(string $part, string $said, array $changed = []): never {
    global $session;
    $_SESSION['prefs_done'] = ['account' => (int)$session['user']['acctid'], 'part' => $part, 'said' => $said, 'changed' => $changed];
    resurrection_prefs_back();
}

/** To the page with a redirect. The form's own address stays allowed, so that its second press, sent at once, gets the same answer. */
function resurrection_prefs_back(): never {
    global $session, $REQUEST_URI;
    foreach (['prefs.php', (string)$REQUEST_URI] as $address) addnav('', $address);
    $session['user']['restorepage'] = 'prefs.php';
    resurrection_done_go('prefs.php#' . RESURRECTION_PREFS_SAID);
}

/**
 * Spend a part's one-use token. Null when it was good; else the refusal: a form that was used already, or an older page's. The
 * second of two presses sent at once finds the first one's answer waiting, and goes to it.
 *
 * @param array<string, string> $typed
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null
 */
function resurrection_prefs_spend(string $part, string $scope, string $context, array $typed = []): ?array {
    global $session;
    try { \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null); }
    catch (DomainException) {
        $done = $_SESSION['prefs_done'] ?? null;
        if (is_array($done) && ($done['part'] ?? null) === $part && ($done['account'] ?? null) === (int)$session['user']['acctid']) resurrection_prefs_back();
        return resurrection_prefs_refused($part, 409, translate_inline(RESURRECTION_PREFS_USED), '', $typed);
    }
    return null;
}

/** Whether the player has a staff page, so that the staff's part is theirs: an account with the Grotto. */
function resurrection_prefs_staff(): bool {
    global $session;
    return ((int)($session['user']['superuser'] ?? 0) & ~SU_DOESNT_GIVE_GROTTO) !== 0;
}

/**
 * Save the part a form names, and go back to the page; what comes back is a refusal, with nothing changed. A form that names none,
 * as a page from before this one had, is too old.
 *
 * @param array<array-key, mixed> $post the request's fields, each a string
 * @param array<string, string> $languages resurrection_prefs_languages()'s
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_save(#[\SensitiveParameter] array $post, array $languages): array {
    // Whatever part it names, a password that was typed is in no place but $post from here on.
    foreach (RESURRECTION_PREFS_FIELDS['password'] as $field) unset($_POST[$field], $_REQUEST[$field]);
    $part = $post['part'] ?? '';
    $fields = is_string($part) ? (RESURRECTION_PREFS_FIELDS[$part] ?? null) : null;
    if ($fields === null || ($part === 'staff' && !resurrection_prefs_staff())) resurrection_prefs_refuse(409, 'That form is too old to use. Nothing was changed.');
    $sent = $typed = [];
    foreach ($fields as $field) {
        if (!is_string($post[$field] ?? null)) continue;
        $sent[$field] = $post[$field];
        if ($part !== 'password') $typed[$field] = \Resurrection\Security\MailContent::readable($post[$field]);
    }
    // Its own fields and no others.
    if (array_diff(array_keys($post), ['csrf_token', 'action_token', 'part', ...$fields]) !== []) {
        return resurrection_prefs_refused($part, 400, translate_inline('That form holds something this part does not take. Nothing was changed.'), '', $typed);
    }
    $used = resurrection_prefs_spend($part, 'prefs-' . $part, resurrection_prefs_change_context(), $typed);
    if ($used !== null) return $used;
    return match ($part) {
        'password' => resurrection_prefs_save_password($sent),
        default => resurrection_prefs_save_values($part, $sent, $typed, $languages),
    };
}

/**
 * The preferences of a part, each stored under its name as the text the form sent, one that is as it was left alone.
 *
 * @param array<string, string> $sent
 * @param array<string, string> $typed
 * @param array<string, string> $languages
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_save_values(string $part, array $sent, array $typed, array $languages): array {
    global $session;
    $stored = is_array($session['user']['prefs'] ?? null) ? $session['user']['prefs'] : [];
    foreach ($sent as $value) {
        if (!mb_check_encoding($value, 'UTF-8')) return resurrection_prefs_refused($part, 400, translate_inline("What you typed couldn't be read. Nothing was saved."), '', $typed);
    }
    if (isset($sent['language']) && !isset($languages[$sent['language']])) {
        return resurrection_prefs_refused($part, 400, translate_inline('This game does not offer that language. Nothing was saved.'), 'language', $typed);
    }
    try {
        $candidate = \Resurrection\Security\PreferenceState::map(array_merge($stored, $sent));
        \Resurrection\Security\PreferenceState::encode($candidate);
    } catch (DomainException) {
        $hours = false;
        if (isset($sent['timeoffset'])) {
            try { \Resurrection\Security\PreferenceState::map(['timeoffset' => $sent['timeoffset']]); }
            catch (DomainException) { $hours = true; }
        }
        return $hours ? resurrection_prefs_refused($part, 400, translate_inline('Hours have to be a number, such as 2 or -5. Nothing was saved.'), 'timeoffset', $typed)
            : resurrection_prefs_refused($part, 400, translate_inline('Your preferences were not saved: a value is not valid. Nothing was changed.'), '', $typed);
    }
    $changed = [];
    foreach ($sent as $key => $value) {
        if (isset($stored[$key]) && (is_string($stored[$key]) ? $value === $stored[$key] : $value == $stored[$key])) continue;
        $session['user']['prefs'][$key] = $candidate[$key];
        $changed[] = $key;
    }
    resurrection_prefs_go($part, $part, $changed);
}

/**
 * The password: one reason, or it is changed, every other session ends and this one goes on under a new number. The current one is
 * asked last, by sign-in's limits (resurrection_change_password(), lib/accounts.php).
 *
 * @param array<string, string> $sent
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_save_password(#[\SensitiveParameter] array $sent): array {
    global $session;
    $no = static fn (string $why, string $field): array => resurrection_prefs_refused('password', 400, translate_inline('Nothing was changed.') . ' ' . $why, $field);
    $new = $sent['pass1'] ?? '';
    if (($sent['currentpassword'] ?? '') === '') return $no(translate_inline('Type your current password too.'), 'currentpassword');
    if (!hash_equals($new, $sent['pass2'] ?? '')) return $no(translate_inline("The two new passwords aren't the same."), 'pass2');
    $broken = \Resurrection\Security\Passwords::broken($new);
    if ($broken !== null) {
        // The sign-up page's sentence, under the name its words are kept.
        tlschema('create');
        $why = resurrection_signup_why('pass1', $broken, '');
        tlschema();
        return $no($why, 'pass1');
    }
    try {
        $_SESSION['auth_version'] = resurrection_change_password((int)$session['user']['acctid'], $sent['currentpassword'], $new);
    } catch (ResurrectionSignInHeld $held) {
        return resurrection_prefs_held('password', $held);
    } catch (DomainException) {
        return $no(translate_inline('The current password you typed is wrong.'), 'currentpassword');
    }
    resurrection_rotate_session();
    resurrection_prefs_go('password', 'password');
}

/**
 * Over one of sign-in's limits the current password was not checked: 429, how long to wait, and the sentence sign-in has.
 *
 * @param array<string, string> $typed
 * @return array{part: string, status: int, why: string, field: string, typed: array<string, string>}
 */
function resurrection_prefs_held(string $part, ResurrectionSignInHeld $held, array $typed = []): array {
    resurrection_limit_retry_after($held->minutes * 60);
    return resurrection_prefs_refused($part, 429, resurrection_signin_throttle_message($held->minutes), '', $typed);
}

/** The line on what was saved, by the name resurrection_prefs_go() kept; '' for one this page does not know. */
function resurrection_prefs_saved(string $said): string {
    return match ($said) {
        'talk' => translate_inline('How you see talk is saved.'),
        'mail' => translate_inline('What comes with your mail is saved.'),
        'password' => translate_inline("Your password is changed. You're signed out everywhere else."),
        'language' => translate_inline('Your language is saved.'),
        'staff' => translate_inline('Your staff pages are saved.'),
        default => resurrection_prefs_email_saved($said),
    };
}

// ---------------------------------------------------------------------------------------------------------------------
// The page.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The page that answers a refused part, before anything is added to it: its status, and the way back. It holds what was typed, so it
 * is never kept: the page the player sent the form from stays the kept one, and the links on it stay allowed beside this one's.
 */
function resurrection_prefs_answer(int $status): void {
    global $session, $baseaccount;
    http_response_code($status);
    header('Cache-Control: no-store');
    define('RESURRECTION_NO_KEPT_PAGE', true);
    $session['user']['restorepage'] = 'prefs.php';
    $rows = db_query('SELECT output FROM ' . db_prefix('accounts_output') . ' WHERE acctid=?', true, [(int)$session['user']['acctid']]);
    $kept = (string)($rows[0]['output'] ?? '');
    foreach (array_keys(array_filter(\Resurrection\Security\NavigationState::read($baseaccount['allowednavs'] ?? ''))) as $link) {
        if ($link !== '' && (str_contains($kept, $link) || str_contains($kept, resurrection_prefs_value($link)))) $session['allowednavs'][$link] = true;
    }
}

/**
 * The languages a player can choose from, code => name: the host's list, "code,name" pairs, and the one the game speaks to this
 * player where that list leaves it out.
 *
 * @return array<string, string>
 */
function resurrection_prefs_languages(string $list): array {
    $pairs = array_map('trim', explode(',', $list));
    $languages = [];
    for ($place = 0; $place + 1 < count($pairs); $place += 2) {
        if ($pairs[$place] !== '') $languages[$pairs[$place]] = $pairs[$place + 1] === '' ? $pairs[$place] : (string)translate_inline($pairs[$place + 1]);
    }
    return $languages + [resurrection_prefs_language() => resurrection_prefs_language()];
}

/** The language the game speaks to this player: the one they chose, where it can be read, else the game's own. */
function resurrection_prefs_language(): string {
    global $session;
    $chosen = (string)($session['user']['prefs']['language'] ?? '');
    return preg_match('/\A[a-z]{2,8}\z/i', $chosen) === 1 ? $chosen : (string)constant('LANGUAGE');
}

/** One of the page's own texts, translated, as plain text for HTML. */
function resurrection_prefs_text(string $text): string {
    return resurrection_plain_text(translate_inline($text));
}

/** A value for an attribute or a box: escaped, its bytes made valid. */
function resurrection_prefs_value(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * What a box needs beside its own attributes: its id, its name, and the lines it is described by, a refusal about it the first.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 */
function resurrection_prefs_box(string $field, string $id, ?array $refused, string $help = ''): string {
    $wrong = $refused !== null && $refused['field'] === $field;
    $lines = trim(($wrong ? RESURRECTION_PREFS_SAID : '') . ' ' . $help);
    return ' name="' . $field . '" id="' . $id . '"' . ($wrong ? ' aria-invalid="true"' : '') . ($lines === '' ? '' : ' aria-describedby="' . $lines . '"');
}

/** A box to tick, a row of its own: it is sent as 1, and as 0 when it is not ticked, as the list of Yes and No before it was. */
function resurrection_prefs_tick(string $field, string $label, bool $on, string $help = ''): string {
    $id = 'rz-prefs-' . $field;
    return '<input type="hidden" name="' . $field . '" value="0"><label class="rz-prefs-row"><input type="checkbox" name="' . $field . '" value="1"' . ($on ? ' checked' : '')
        . ($help === '' ? '' : ' aria-describedby="' . $id . '-help"') . '><span>' . $label . '</span></label>' . ($help === '' ? '' : '<p class="rz-help" id="' . $id . '-help">' . $help . '</p>');
}

/** The button that saves a part, and what stands beside it. */
function resurrection_prefs_button(string $label, bool $gold = true, bool $big = false, string $beside = ''): string {
    return '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class($gold) . ($big ? ' rz-button-big' : '') . '"' . resurrection_button_once() . '>' . $label . '</button>' . $beside . '</div>';
}

/** The form of a part of prefs.php?op=save. $inside is HTML. */
function resurrection_prefs_form(string $part, string $inside): string {
    return '<form class="rz-paperform" action="prefs.php?op=save#' . RESURRECTION_PREFS_SAID . '" method="POST">' . resurrection_action_fields('prefs-' . $part, resurrection_prefs_change_context())
        . '<input type="hidden" name="part" value="' . $part . '">' . $inside . '</form>';
}

/**
 * The page. $refused is a part that was refused, $modules what the modules add (resurrection_prefs_modules()) and $chosen what the
 * player has set of it, $delete whether the player may delete their character.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 * @param array<string, string> $languages
 * @param list<array{title: string, module: string, layout: array<string, mixed>, values: array<string, mixed>}> $modules
 * @param array<string, mixed> $chosen
 */
function resurrection_prefs_page(?array $refused, array $languages, array $modules, array $chosen, bool $delete): void {
    global $session;
    $done = $_SESSION['prefs_done'] ?? null;
    unset($_SESSION['prefs_done']);
    if ($refused !== null || !is_array($done) || ($done['account'] ?? null) !== (int)$session['user']['acctid']) $done = null;
    $open = $refused['part'] ?? $done['part'] ?? 'about';
    $said = '';
    if ($refused !== null && $refused['why'] !== '') $said = resurrection_getting_in_part('formalert', ['text' => resurrection_prefs_value($refused['why'])]);
    elseif ($done !== null) $said = resurrection_done_note_html(resurrection_prefs_saved((string)$done['said']));
    // For the staff's debug output, what was changed: the names are the page's own, and the values the stored ones.
    foreach ($done['changed'] ?? [] as $key) {
        debug('Setting ' . prevent_colors(resurrection_prefs_value((string)$key)) . ' to ' . prevent_colors(resurrection_prefs_value((string)($session['user']['prefs'][$key] ?? ''))));
    }
    $parts = [];
    $parts['about'] = [resurrection_prefs_text('About You'), resurrection_prefs_text('What others read on your page'), resurrection_prefs_about()];
    [$set, $body] = resurrection_prefs_talk($refused);
    $parts['talk'] = [resurrection_prefs_text('Talk'), $set, $body];
    [$set, $body] = resurrection_prefs_mail($refused);
    $parts['mail'] = [resurrection_prefs_text('Mail'), $set, $body];
    [$set, $body] = resurrection_prefs_email_part($refused);
    $parts['email'] = [resurrection_prefs_text('Email Address'), $set, $body];
    $parts['password'] = [resurrection_prefs_text('Password'), resurrection_prefs_text('At least 12 characters'), resurrection_prefs_password($refused)];
    [$set, $body] = resurrection_prefs_tongue($refused, $languages);
    $parts['language'] = [resurrection_prefs_text('Language'), $set, $body];
    if (resurrection_prefs_staff()) {
        $tabs = (string)resurrection_prefs_now($refused, 'staff', 'tabconfig', 1) !== '0';
        $parts['staff'] = [resurrection_prefs_text('Staff Pages'), resurrection_prefs_text($tabs ? 'Long forms show in tabs' : 'Long forms show whole'),
            resurrection_prefs_form('staff', resurrection_prefs_tick('tabconfig', resurrection_prefs_text('Show long forms in tabs'), $tabs) . resurrection_prefs_button(resurrection_prefs_text('Save')))];
    }
    rawoutput('<div class="rz-folds rz-prefs">');
    foreach ($parts as $part => [$name, $set, $body]) rawoutput(resurrection_prefs_part($part, $name, $set, $part === $open, $said) . $body . "</div></details>\n");
    foreach ($modules as $number => $module) resurrection_prefs_module_part($number, $module, array_intersect_key($chosen, $module['layout']) + $module['values']);
    if ($delete) rawoutput(resurrection_prefs_part('delete', resurrection_prefs_text('Delete Character'), resurrection_prefs_text('Gone for good'), false, '') . resurrection_prefs_delete() . "</div></details>\n");
    rawoutput('</div>');
    addnav('', 'prefs.php?op=save');
}

/** A part's line, open or not, and the beginning of what is in it: what was saved or why nothing was, where it is the open one. HTML. */
function resurrection_prefs_part(string $part, string $name, string $set, bool $open, string $said): string {
    return '<details class="rz-fold rz-prefs-part" id="rz-prefs-' . $part . '"' . ($open ? ' open' : '') . '><summary><b>' . $name . '</b> <span>' . $set . '</span></summary><div class="rz-prefs-in">'
        . ($open && $said !== '' ? '<div id="' . RESURRECTION_PREFS_SAID . '">' . $said . '</div>' : '');
}

/**
 * What a preference shows: what was typed where its part was refused, else what is stored, else what the game reads where nothing is.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 */
function resurrection_prefs_now(?array $refused, string $part, string $key, string|int $default): string {
    global $session;
    if ($refused !== null && $refused['part'] === $part && isset($refused['typed'][$key])) return $refused['typed'][$key];
    $stored = $session['user']['prefs'][$key] ?? $default;
    return is_bool($stored) ? ($stored ? '1' : '0') : (string)$stored;
}

/** About You: the way to what others read on the player's page, which is changed there (maintenance task 98, lib/player_page.php; until then the words were a box here), and to that page. */
function resurrection_prefs_about(): string {
    global $session;
    $page = resurrection_page_address((int)$session['user']['acctid']);
    return '<p class="rz-prefs-way"><a class="' . resurrection_button_class() . '" href="bio.php?op=edit">' . resurrection_prefs_text('Edit Your Page') . '</a>'
        . (is_blocked($page) ? '' : '<a class="rz-tap" href="' . resurrection_prefs_value($page) . '">' . resurrection_prefs_text('See Your Page') . '</a>') . '</p>';
}

/**
 * Talk: how a comment's time shows, how it is written, the player's own hours, and where the page stands after a post. Each way is
 * shown as it looks now.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 * @return array{0: string, 1: string} what it is set to, and the part, HTML
 */
function resurrection_prefs_talk(?array $refused): array {
    $now = time();
    $shown = resurrection_prefs_now($refused, 'talk', 'timestamp', RESURRECTION_COMMENT_TIMESTAMP_DEFAULT);
    $format = resurrection_prefs_now($refused, 'talk', 'timeformat', '[m/d h:ia]');
    $offset = resurrection_prefs_now($refused, 'talk', 'timeoffset', 0);
    // The hours as the chat counts them, in tenths; what is no number of hours is not shown as one.
    $hours = static function (string $offset) use ($now): ?int {
        try { return $now + (int)(round((float)\Resurrection\Security\PreferenceState::map(['timeoffset' => $offset])['timeoffset'], 1) * 3600); }
        catch (DomainException) { return null; }
    };
    $kept = $hours(resurrection_prefs_now(null, 'talk', 'timeoffset', 0)) ?? $now;
    $theirs = $hours($offset) ?? $kept;
    resurrection_ago($now, $now, $letters);
    $ago = '1' . $letters['h'] . ', 42' . $letters['m'];
    $time = trim(date($format, $theirs));
    $rows = '';
    foreach (['2' => ['How long ago', $ago], '1' => ['The time', $time], '0' => ['Nothing', '']] as $value => [$label, $looks]) {
        $rows .= '<label class="rz-prefs-row"><input type="radio" name="timestamp" value="' . $value . '"' . ($shown === (string)$value ? ' checked' : '') . '><span>' . resurrection_prefs_text($label) . '</span>'
            . ($looks === '' ? '' : ' <small>' . resurrection_prefs_value($looks) . '</small>') . '</label>';
    }
    // The part's line says what is stored, whatever was typed.
    $stored = match (resurrection_prefs_now(null, 'talk', 'timestamp', RESURRECTION_COMMENT_TIMESTAMP_DEFAULT)) {
        '2' => $ago,
        '1' => trim(date(resurrection_prefs_now(null, 'talk', 'timeformat', '[m/d h:ia]'), $kept)),
        default => '',
    };
    $set = $stored === '' ? translate_inline('No times') : sprintf_translate('Times show as %s', $stored);
    return [resurrection_prefs_value($set), resurrection_prefs_form('talk', '<fieldset class="rz-prefs-rows"><legend>' . resurrection_prefs_text('When something was said') . '</legend>' . $rows . '</fieldset>'
        . '<div class="rz-field"><label for="rz-prefs-timeformat">' . resurrection_prefs_text('How the time is written') . '</label><input type="text" value="' . resurrection_prefs_value($format) . '" maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false"'
        . resurrection_prefs_box('timeformat', 'rz-prefs-timeformat', $refused, 'rz-prefs-timeformat-help') . '><p class="rz-help" id="rz-prefs-timeformat-help">'
        . resurrection_prefs_value(sprintf_translate('Now it gives %s. The usual one is %s.', $time === '' ? translate_inline('nothing') : $time, '[m/d h:ia]')) . '</p></div>'
        . '<div class="rz-field"><label for="rz-prefs-timeoffset">' . resurrection_prefs_text("Hours to add to the server's time") . '</label><input type="text" class="rz-prefs-hours" value="' . resurrection_prefs_value($offset) . '" autocomplete="off"'
        . resurrection_prefs_box('timeoffset', 'rz-prefs-timeoffset', $refused, 'rz-prefs-timeoffset-help') . '><p class="rz-help" id="rz-prefs-timeoffset-help">'
        . resurrection_prefs_value(sprintf_translate("It's %s on the server and %s for you. The times of your letters follow it too.", date('g:i a', $now), date('g:i a', $theirs))) . '</p></div>'
        . resurrection_prefs_tick('nojump', resurrection_prefs_text('Stay where you are after you post'), resurrection_prefs_now($refused, 'talk', 'nojump', 0) === '1')
        . resurrection_prefs_button(resurrection_prefs_text('Save')))];
}

/**
 * Mail: when an email comes with a letter, and whether rude words stay in one.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 * @return array{0: string, 1: string}
 */
function resurrection_prefs_mail(?array $refused): array {
    $stored = static fn (string $key): bool => resurrection_prefs_now(null, 'mail', $key, 0) === '1';
    $on = static fn (string $key): bool => resurrection_prefs_now($refused, 'mail', $key, 0) === '1';
    $set = !$stored('emailonmail') ? 'No email when a letter comes' : ($stored('systemmail') ? 'An email for every letter' : 'An email when a player writes to you');
    return [resurrection_prefs_text($set), resurrection_prefs_form('mail', resurrection_prefs_tick('emailonmail', resurrection_prefs_text('An email when a player writes to you'), $on('emailonmail'))
        . resurrection_prefs_tick('systemmail', resurrection_prefs_text("And one for the game's own letters"), $on('systemmail'))
        . (resurrection_account_mail_on() ? '<p class="rz-help">' . resurrection_prefs_text('Emails go to a verified address only.') . '</p>' : '')
        . resurrection_prefs_tick('dirtyemail', resurrection_prefs_text('Show rude words in letters'), $on('dirtyemail'))
        . resurrection_prefs_button(resurrection_prefs_text('Save')))];
}

/**
 * The password. Its boxes tell a password manager what they are and never hold what was typed.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 */
function resurrection_prefs_password(?array $refused): string {
    $box = static fn (string $field, string $label, string $kind, string $help = ''): string => '<div class="rz-field"><label for="rz-prefs-' . $field . '">' . resurrection_prefs_text($label) . '</label><input type="password" autocomplete="' . $kind . '" required'
        . resurrection_prefs_box($field, 'rz-prefs-' . $field, $refused !== null && $refused['part'] === 'password' ? $refused : null, $help === '' ? '' : 'rz-prefs-' . $field . '-help') . '>'
        . ($help === '' ? '' : '<p class="rz-help" id="rz-prefs-' . $field . '-help">' . resurrection_prefs_text($help) . '</p>') . '</div>';
    return resurrection_prefs_form('password', $box('currentpassword', 'Current password', 'current-password') . $box('pass1', 'New password', 'new-password', 'At least 12 characters. A short sentence works.')
        . $box('pass2', 'The same again', 'new-password') . resurrection_prefs_button(resurrection_prefs_text('Save'), true, true));
}

/**
 * Language: the list where there is more than one to choose from, and the holiday words.
 *
 * @param array{part: string, status: int, why: string, field: string, typed: array<string, string>}|null $refused
 * @param array<string, string> $languages
 * @return array{0: string, 1: string}
 */
function resurrection_prefs_tongue(?array $refused, array $languages): array {
    $chosen = resurrection_prefs_language();
    $list = '';
    if (count($languages) > 1) {
        foreach ($languages as $code => $name) $list .= '<option value="' . resurrection_prefs_value((string)$code) . '"' . ((string)$code === $chosen ? ' selected' : '') . '>' . resurrection_prefs_value($name) . '</option>';
        $list = '<div class="rz-field"><label for="rz-prefs-languages">' . resurrection_prefs_text('The language of the game') . '</label><select' . resurrection_prefs_box('language', 'rz-prefs-languages', $refused) . '>' . $list . '</select></div>';
    }
    return [resurrection_prefs_value($languages[$chosen] ?? $chosen), resurrection_prefs_form('language', $list
        . resurrection_prefs_tick('ihavenocheer', resurrection_prefs_text('Leave out the holiday words'), resurrection_prefs_now($refused, 'language', 'ihavenocheer', 0) === '1', resurrection_prefs_text('Such as "egg nog" for "ale" in December.'))
        . resurrection_prefs_button(resurrection_prefs_text('Save')))];
}

/** Delete Character: one button, which asks on a page of its own (prefs.php?op=suicide). */
function resurrection_prefs_delete(): string {
    global $session;
    $address = 'prefs.php?op=suicide&userid=' . (int)$session['user']['acctid'];
    addnav('', $address);
    return '<form action="' . resurrection_prefs_value($address) . '" method="POST">' . resurrection_action_fields('prefs-suicide', resurrection_suicide_context($session['user']))
        . '<button type="submit" class="button rz-button-danger">' . resurrection_prefs_text('Delete Character') . '</button></form>';
}

/**
 * The question before a character is deleted, drawn: who and what they are, what goes and what stays, and today's words, every one,
 * under a line that opens. It returns when the answer is yes; else the page ends here.
 */
function resurrection_prefs_ask(string $address): void {
    global $session;
    require_once __DIR__ . '/admin_table.php';
    $level = number_format((int)$session['user']['level']);
    $kills = (int)$session['user']['dragonkills'];
    $said = $kills === 0 ? sprintf_translate('Level %s, no dragon kills. This is for good.', $level)
        : ($kills === 1 ? sprintf_translate('Level %s, 1 dragon kill. This is for good.', $level) : sprintf_translate('Level %s, %s dragon kills. This is for good.', $level, number_format($kills)));
    $whole = '';
    foreach ([
        'Deleted: your account and what exists only about you: what you put on your page, your saved page, comments and the replies to them, mail sent and received, news lines, module preferences, account mail links, debug log lines, poll votes, your petitions with the staff\'s discussion of them, and your account mail log rows older than a day.',
        'Kept without you: what other players and staff rely on. A comment kept for the moderation history shows "Deleted character" as its author. Debug log lines about another account, petitions you closed, clan and Message of the day texts you wrote and game log lines stay, with your account taken out.',
        'Kept as they are: bans, and the Daily News line that records the deletion and names you.',
        'This cannot be undone: you are signed out, and the character cannot be brought back.',
    ] as $line) $whole .= '<p>' . resurrection_prefs_text($line) . '</p>';
    resurrection_staff_question($address, 'Preferences', sprintf_translate('Delete %s?', full_sanitize((string)$session['user']['name'])), '', [], translate_inline('Delete My Character'), 'prefs.php',
        ['prefs-suicide', resurrection_suicide_context($session['user'])], own: [
            'said' => '<p>' . resurrection_prefs_value($said) . '</p><p><b>' . resurrection_prefs_text('Goes:') . '</b> ' . resurrection_prefs_text('your character, what you said and the replies to it, your mail and your news.') . '</p><p><b>' . resurrection_prefs_text('Stays:') . '</b> '
                . resurrection_prefs_text('the news line that says you left, and what the staff must keep, with your name taken out.') . '</p>',
            'cancel' => translate_inline('Keep Playing'),
            'after' => '<div class="rz-folds rz-prefs-exactly"><details class="rz-fold"><summary><b>' . resurrection_prefs_text('Exactly what goes and what stays') . '</b></summary><div class="rz-tale">' . $whole . '</div></details></div>',
        ]);
}

// ---------------------------------------------------------------------------------------------------------------------
// What the modules add.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The preferences modules offer their players, user_ and check_ ones, one part for each of a module's titles that has any: a check_
 * one where the module's checkuserpref hook allows it. Everything between two titles stands together, a note too. The values are
 * the defaults the module gives.
 *
 * @return list<array{title: string, module: string, layout: array<string, mixed>, values: array<string, mixed>}>
 */
function resurrection_prefs_modules(): array {
    $parts = [];
    $rows = db_query('SELECT modulename FROM ' . db_prefix('modules') . " WHERE infokeys LIKE '%|prefs|%' AND active=1 ORDER BY modulename", true, []);
    foreach (array_column($rows, 'modulename') as $module) {
        $info = get_module_info($module);
        $title = '';
        $layout = $values = $found = [];
        foreach ([...(is_array($info['prefs'] ?? null) ? $info['prefs'] : []), null] as $key => $pref) {
            [$words, $default] = resurrection_prefs_module_field($pref);
            $type = is_array($words) ? (string)$words[0] : $words;
            $type = trim(explode(',', $type)[1] ?? 'string');
            // A title begins a part, and so ends the one before it, as the list's end does.
            if ($pref === null || str_contains($type, 'title')) {
                if ($found !== []) $parts[] = ['title' => $title === '' ? (string)$info['name'] : $title, 'module' => $module, 'layout' => $layout, 'values' => $values];
                $title = $pref === null ? '' : trim((string)full_sanitize((string)translate_inline(explode(',', is_array($words) ? sprintf(...array_values($words)) : $words)[0])));
                $layout = $values = $found = [];
                continue;
            }
            $key = (string)$key;
            $checked = str_starts_with($key, 'check_');
            if ($checked) {
                $args = modulehook('checkuserpref', ['name' => $key, 'pref' => $words, 'default' => $default], false, $module);
                if (isset($args['allow']) && !$args['allow']) continue;
                [$words, $default] = [$args['pref'], $args['default']];
            } elseif (!str_starts_with($key, 'user_') && !str_contains($type, 'note')) {
                continue;
            }
            if ($checked || str_starts_with($key, 'user_')) $found[] = $key;
            $layout[$module . '___' . $key] = $words;
            if ($default !== null) $values[$module . '___' . $key] = $default;
        }
    }
    return $parts;
}

/**
 * A preference as a module's list has it, "Words,type|default", its words with their values as a list or as text: the words and
 * type, and the default, null where it names none.
 *
 * @return array{0: string|array<array-key, mixed>, 1: mixed}
 */
function resurrection_prefs_module_field(mixed $pref): array {
    if (is_array($pref)) {
        $first = explode('|', (string)($pref[0] ?? ''));
        $pref[0] = $first[0];
        return [$pref, $first[1] ?? null];
    }
    $first = explode('|', (string)$pref);
    return [$first[0], $first[1] ?? null];
}

/**
 * A module's part, its fields as showform() draws them, whatever their type. What its form sends is checked before anything is
 * saved (prefs.php).
 *
 * @param array{title: string, module: string, layout: array<string, mixed>, values: array<string, mixed>} $module
 * @param array<string, mixed> $values
 */
function resurrection_prefs_module_part(int $number, array $module, array $values): void {
    $info = get_module_info($module['module']);
    rawoutput(resurrection_prefs_part('module-' . $number, resurrection_prefs_value($module['title']), resurrection_plain_text((string)$info['name']), false, '')
        . '<form action="prefs.php?op=save" method="POST">' . resurrection_csrf_field() . '<input type="hidden" name="part" value="module">');
    showform($module['layout'], $values, false, false, true);
    rawoutput("</form></div></details>\n");
}
