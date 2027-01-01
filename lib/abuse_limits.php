<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * Limits over time on sign-ups, commentary and player mail (Maintenance task 4, Jim's decision J3 of 2026-11-30;
 * docs/history/maintenance/MAINT4-20261130.md). Each counts rows the game already stores, in a window that ends now, and each number is a
 * bounded Game Settings value (lib/settings.php):
 *
 * - Sign-ups: those that came from one address in an hour, at most signup_hourly (5), in every mode. They are
 *   counted in account_mail_log, keyed by REMOTE_ADDR (the IPv4 address, or the IPv6 /64; never a forwarded header),
 *   as the sign-up limit always was while new players had to confirm their address (lib/account_mail.php). Since
 *   maintenance task 84 each counts once its form is in order, whether or not it makes an account, and create.php asks
 *   the limit before it does anything else with one.
 * - Commentary: the comments one account has posted in the last comment_post_window seconds (60), every section
 *   together, at most comment_post_limit (6), counted in the commentary table and, for the lines their author took down, in
 *   commentary_taken (maintenance task 95). Moderators (SU_EDIT_COMMENTS) are not limited. A game master's /game post is
 *   stored as the game's own comment (author 0) and is never counted.
 * - Player mail: the messages one account has sent through the mail form in the last mail_send_window seconds (600),
 *   at most mail_send_limit (10), counted in the mail table by its sender (originator) without the game's own mail
 *   (msgfrom '0'). The game's own mail never goes through the mail form, so it is never limited; neither is the abuse
 *   report, which is a petition.
 *
 * A request over a limit is refused with 429 and Retry-After, and nothing is stored. The refusal says what did not
 * happen, how long to wait and "Nothing was changed." The sign-up refusal stands over create.php's form, which keeps what
 * was typed but the passwords (Maintenance task 50); the commentary refusal is framed with the way back to the page
 * (resurrection_commentary_limit(), lib/commentary.php), and the mail refusal is framed in the mail popup with the way back
 * to the inbox (mail.php). Those two keep what the player typed, read-only (resurrection_refusal_kept(),
 * lib/web_security.php).
 */

/**
 * Seconds until one more is allowed: 0 while fewer than $max of $times (Unix times, oldest first, each inside the
 * window) are counted; else until enough of them have left the $window that only $max - 1 remain, at least 1.
 * @param list<int> $times
 */
function resurrection_limit_wait(array $times, int $max, int $window, int $now): int {
    $count = count($times);
    if ($max < 1 || $count < $max) return 0;
    return max(1, $times[$count - $max] + $window - $now);
}

/**
 * A number of seconds as players read it: "1 second", "40 seconds", "4 minutes", "2 hours" (rounded up). The words go through the
 * translator (maintenance task 91), under "datetime" wherever they stand, as every length of time does (lib/datetime.php).
 */
function resurrection_limit_duration(int $seconds): string {
    $seconds = max(1, $seconds);
    if ($seconds === 1) return (string)sprintf_translate(true, 'datetime', '1 second');
    if ($seconds < 120) return (string)sprintf_translate(true, 'datetime', '%s seconds', $seconds);
    $minutes = intdiv($seconds + 59, 60);
    if ($minutes < 120) return (string)sprintf_translate(true, 'datetime', '%s minutes', $minutes);
    return (string)sprintf_translate(true, 'datetime', '%s hours', intdiv($minutes + 59, 60));
}

/**
 * The seconds an account must wait before its next comment is stored (0: it may post now). Moderators
 * (SU_EDIT_COMMENTS) never wait; for anyone else, the comments stored under the account in the last
 * comment_post_window seconds, every section together, against comment_post_limit. A reply is one of them, and so is a line its author took down
 * since (commentary_taken, maintenance task 95): taking one down makes no room for another.
 */
function resurrection_comment_wait(int $acctid, int $superuser, ?int $now = null): int {
    if (($superuser & SU_EDIT_COMMENTS) !== 0 || $acctid < 1) return 0;
    $now ??= time();
    $window = (int)getsetting('comment_post_window', 60);
    $from = date('Y-m-d H:i:s', $now - $window);
    $rows = db_query('SELECT postdate FROM ' . db_prefix('commentary') . ' WHERE author=? AND postdate>? UNION ALL SELECT postdate FROM ' . db_prefix('commentary_taken')
        . ' WHERE author=? AND postdate>? ORDER BY postdate', true, [$acctid, $from, $acctid, $from]);
    return resurrection_limit_wait(array_map(static fn (array $row): int => (int)strtotime((string)$row['postdate']), $rows),
        (int)getsetting('comment_post_limit', 6), $window, $now);
}

/**
 * The commentary refusal: what did not happen, the limit, how long to wait, and that nothing was changed. The line goes through the
 * translator with its numbers as values (maintenance task 89b), under "commentary" wherever the talk stands.
 */
function resurrection_comment_limited_message(int $wait): string {
    $limit = (int)getsetting('comment_post_limit', 6);
    return (string)sprintf_translate(true, 'commentary', $limit === 1
        ? 'Your comment was not posted: you can post %s comment in %s. Try again in %s. Nothing was changed.'
        : 'Your comment was not posted: you can post %s comments in %s. Try again in %s. Nothing was changed.',
        $limit, resurrection_limit_duration((int)getsetting('comment_post_window', 60)), resurrection_limit_duration($wait));
}

/**
 * The seconds an account must wait before the mail form sends its next message (0: it may send now): the messages
 * stored with the account as their sender (originator) in the last mail_send_window seconds, without the game's own
 * mail (msgfrom '0'), against mail_send_limit. A message its recipient has already deleted is no longer counted.
 * resurrection_mail_send() asks inside its transaction, after it has locked the sender's account row, so two sends
 * from one account are counted one after the other.
 */
function resurrection_mail_send_wait(int $acctid, ?int $now = null): int {
    $now ??= time();
    $window = (int)getsetting('mail_send_window', 600);
    $rows = db_query('SELECT sent FROM ' . db_prefix('mail') . " WHERE originator=? AND sent>? AND msgfrom<>'0' ORDER BY sent", true,
        [$acctid, date('Y-m-d H:i:s', $now - $window)]);
    return resurrection_limit_wait(array_map(static fn (array $row): int => (int)strtotime((string)$row['sent']), $rows),
        (int)getsetting('mail_send_limit', 10), $window, $now);
}

/**
 * The mail refusal: what did not happen, the limit, how long to wait, and that nothing was changed. The line goes through the
 * translator with its numbers as values (maintenance task 89b), under "mail" on a petition's page too.
 */
function resurrection_mail_limited_message(int $wait): string {
    $limit = (int)getsetting('mail_send_limit', 10);
    return (string)sprintf_translate(true, 'mail', $limit === 1
        ? 'Your message was not sent: you can send %s message in %s. Try again in %s. Nothing was changed.'
        : 'Your message was not sent: you can send %s messages in %s. Try again in %s. Nothing was changed.',
        $limit, resurrection_limit_duration((int)getsetting('mail_send_window', 600)), resurrection_limit_duration($wait));
}

/**
 * The seconds this address must wait before its next sign-up (0: it may sign up now): the sign-ups that came from it in
 * the last hour, counted in account_mail_log (lib/account_mail.php), against signup_hourly.
 */
function resurrection_signup_wait(?int $now = null): int {
    require_once __DIR__ . '/account_mail.php';
    return resurrection_account_mail_limit_wait('signup-requester', 0, '', $now);
}

/**
 * Counts a sign-up the limit has let through (maintenance task 84): its row in account_mail_log, with account 0, written
 * before anything else is done with it, so that it counts once however it ends. Returns the row's number, for
 * resurrection_signup_uncount().
 */
function resurrection_signup_count(): int {
    require_once __DIR__ . '/account_mail.php';
    resurrection_account_mail_log('signup', 'counted');
    return db_insert_id();
}

/** Takes that row back for a sign-up that has made its account: the account's own row, with its number, is written in its place (create.php). */
function resurrection_signup_uncount(int $row): void {
    db_query('DELETE FROM ' . db_identifier(db_prefix('account_mail_log')) . " WHERE eventid=? AND purpose='signup' AND acctid=0", true, [$row]);
}

/** The sign-up refusal: what did not happen, how long to wait, and that nothing was changed. */
function resurrection_signup_limited_message(int $wait): string {
    return (string)sprintf_translate('Your account was not created: too many sign-ups came from your network in the last hour. Try again in %s. Nothing was changed.',
        resurrection_limit_duration($wait));
}

/** A refusal's Retry-After header (RFC 9110): the seconds to wait. */
function resurrection_limit_retry_after(int $wait): void {
    if (!headers_sent()) header('Retry-After: ' . max(1, $wait));
}
