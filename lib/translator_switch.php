<?php
declare(strict_types=1);
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/*
 * The translator's switch (maintenance task 17, docs/history/maintenance/MAINT17-20261203.md, "The translator"; a row since task 82b). 1.1.2 put a T beside
 * every text on every page for an account with the translator flag. The T's now show only while the translator has turned them on: off by default, kept for the
 * session (a new sign-in starts with them off). The switch is a POST with the CSRF token and a one-use action token, on Texts to Translate and on the
 * translator's Staff Home. A T opens its text (translatortool.php) over the page it stands on.
 *
 * And the switch for collecting (maintenance task 91), on Texts to Translate alone: the collecttexts setting, which translate() (lib/translator.php) reads, for
 * the whole game. 1.1.2's sign-in turned it on and off by permacollect and tl_maxallowed; nothing had since 899cf0b (2026-09-13). It is for staff who may
 * change Settings as well as translate; another translator sees the row and its state.
 */

require_once __DIR__ . '/content_editor.php';
require_once __DIR__ . '/gamelog.php';
require_once __DIR__ . '/staff_parts.php';

/** The session key that holds the switch. */
const RESURRECTION_TRANSLATOR_LINKS = 'translator_links';

/**
 * Handles the switch's POST (op=tlinks on $page): turns the T's on or off for this session, then shows $page again.
 * It does not return: every path ends the request (a refusal, or redirect()).
 */
function resurrection_translator_switch_handle(string $page): void {
    global $session;
    check_su_access(SU_IS_TRANSLATOR);
    $way = $page === 'superuser.php' ? ['Staff Home', $page] : ['Back to Texts to Translate', $page];
    resurrection_content_require_form('the page', $way);
    try {
        resurrection_content_fields(['links']);
        $links = \Resurrection\Http\Input::choice($_POST, 'links', ['on', 'off'], '');
    } catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the page', $way); }
    resurrection_content_spend('translator-links', 'translator-links', $way);
    $session[RESURRECTION_TRANSLATOR_LINKS] = $links === 'on';
    redirect($page);
}

/** The switch, for a page whose own address is $page: a row with what it does, whether it is on, and the one button that changes it. */
function resurrection_translator_switch_row(string $page): string {
    $on = resurrection_translator_links_on();
    $name = (string)translate_inline('Put a T beside every text');
    return resurrection_staff_row(['name' => $name, 'line' => (string)translate_inline('It opens that text here. It stays until you turn it off or log out.')] + ($on ? ['state' => [(string)translate_inline('On'), true, true]] : [])
        + ['act' => resurrection_staff_press((string)($on ? translate_inline('Turn Off') : translate_inline('Turn On')), $page . (str_contains($page, '?') ? '&' : '?') . 'op=tlinks',
            resurrection_action_fields('translator-links', 'translator-links') . "<input type='hidden' name='links' value='" . ($on ? 'off' : 'on') . "'>", $name)]);
}

/** Handles the collecting switch's POST (op=collect on Texts to Translate), as the T's switch above is handled, with a line in the game log when it changed. */
function resurrection_collect_switch_handle(string $page): void {
    check_su_access(SU_IS_TRANSLATOR);
    check_su_access(SU_EDIT_CONFIG);
    $way = ['Back to Texts to Translate', $page];
    resurrection_content_require_form('the page', $way);
    try {
        resurrection_content_fields(['collect']);
        $collect = \Resurrection\Http\Input::choice($_POST, 'collect', ['on', 'off'], '');
        if ($collect === '') throw new InvalidArgumentException('Neither on nor off.');
    } catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the page', $way); }
    resurrection_content_spend('translator-collect', 'translator-collect', $way);
    if (($collect === 'on') !== (bool)getsetting('collecttexts', false)) {
        savesetting('collecttexts', $collect === 'on' ? '1' : '0');
        gamelog($collect === 'on' ? 'Turned on collecting texts' : 'Turned off collecting texts', 'settings');
    }
    redirect($page);
}

/** The collecting switch's row, for the page whose own address is $page: with its button only for staff who may change Settings too. */
function resurrection_collect_switch_row(string $page): string {
    global $session;
    $on = (bool)getsetting('collecttexts', false);
    $may = ((int)$session['user']['superuser'] & SU_EDIT_CONFIG) !== 0;
    $name = (string)translate_inline('Collect the texts players meet');
    $line = (string)translate_inline('A text that has no translation waits here once a page has shown it. Pages are slower while this is on.');
    $row = ['name' => $name, 'line' => $may ? $line : $line . ' ' . translate_inline('Somebody who can change Settings turns it on.')];
    if ($on) $row['state'] = [(string)translate_inline('On'), true, true];
    if ($may) $row['act'] = resurrection_staff_press((string)($on ? translate_inline('Turn Off') : translate_inline('Turn On')), $page . '?op=collect',
        resurrection_action_fields('translator-collect', 'translator-collect') . "<input type='hidden' name='collect' value='" . ($on ? 'off' : 'on') . "'>", $name);
    return resurrection_staff_row($row);
}
