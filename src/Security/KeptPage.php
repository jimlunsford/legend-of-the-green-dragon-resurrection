<?php
declare(strict_types=1);
namespace Resurrection\Security;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/ActionToken.php';

/**
 * The copy of a player's last page that 1.1.2 keeps (accounts_output) and badnav.php shows again (Phase 6 task 9).
 *
 * A page's forms carry the session's CSRF token and one-use action tokens. The copy keeps neither: each is replaced by
 * a marker, the CSRF token by one fixed marker and each action token by a marker that names its scope and context
 * (never the token). When the page is shown again, the markers are filled from the session that shows it:
 *
 * - the CSRF token is that session's;
 * - an action token is the one that session holds for the same scope and context, if it holds one;
 * - only when $reissue is true (the first replay after signing in, when the session is new and holds no action), an
 *   action the session does not hold is issued afresh for that scope and context, so the page works as it did;
 * - otherwise the token is left empty, and the form is refused as an expired action, as it was before.
 *
 * A token from an earlier session is never in the copy and never in the new session, so its forms stay refused.
 *
 * Mail's control and the Message of the day's say something of the moment (Maintenance task 70): how many letters are new,
 * and whether an item is unread. In the copy a marker stands for each, and when the page is shown again it is filled with
 * the control of that moment. The marker holds the control as the page showed it, so that staff see the page as it was; but the feed's
 * (Maintenance task 97), whose number is the player's alone, without it.
 */
final class KeptPage
{
    public const CSRF_MARKER = 'rz-kept-csrf';
    public const ACTION_MARKER = 'rz-kept-action-';
    /** A mark's marker: its name, then the HTML it stands for in base64. */
    public const MARK_MARKER = '/<!--rz-kept-mark:([a-z]+):([A-Za-z0-9+\/=]*)-->/';
    /** Where the session keeps what tells a fight's form, or one of the healer's, sent twice (formUsed()). */
    public const FIGHT_FORM = 'fight_form';

    /**
     * The copy of $page to keep: every token of $state replaced by its marker, and every mark of $marks by its own.
     * @param array<string, mixed> $state the session ($_SESSION)
     * @param array<string, string|array{0: string, 1: string}> $marks each mark the page shows, its HTML => its name, or its name and the HTML to keep of it
     */
    public static function keep(string $page, array $state, array $marks = []): string
    {
        $replace = [];
        foreach ($marks as $html => $mark) {
            [$name, $keep] = is_array($mark) ? $mark : [$mark, $html];
            if ($html !== '') $replace[$html] = '<!--rz-kept-mark:' . $name . ':' . base64_encode($keep) . '-->';
        }
        if (isset($state['csrf']) && is_string($state['csrf']) && preg_match('/\A[a-f0-9]{64}\z/', $state['csrf'])) {
            $replace[$state['csrf']] = self::CSRF_MARKER;
        }
        foreach (is_array($state['actions'] ?? null) ? $state['actions'] : [] as $scope => $entry) {
            if (!is_array($entry) || !is_string($entry['token'] ?? null) || !is_string($entry['context'] ?? null) ||
                !preg_match('/\A[a-f0-9]{64}\z/', $entry['token'])) {
                continue;
            }
            $replace[$entry['token']] = self::ACTION_MARKER . bin2hex(json_encode([(string)$scope, $entry['context']], JSON_THROW_ON_ERROR));
        }
        return $replace === [] ? $page : strtr($page, $replace);
    }

    /**
     * The kept copy, its markers filled from $state and $marks (see the class comment). A copy kept before this rule, with
     * its tokens and its marks in it, is returned as it is. A mark $marks does not have is shown as the page had it.
     * @param array<string, mixed> $state the session ($_SESSION), which a reissued action is added to
     * @param array<string, string> $marks each mark as it is now, its name => its HTML
     */
    public static function replay(string $kept, array &$state, bool $reissue, array $marks = []): string
    {
        $page = str_replace(self::CSRF_MARKER, Csrf::token($state), self::marks($kept, $marks));
        return (string)preg_replace_callback('/' . preg_quote(self::ACTION_MARKER, '/') . '([a-f0-9]+)/', static function (array $match) use (&$state, $reissue): string {
            $named = self::named($match[1]);
            if ($named === null) return '';
            [$scope, $context] = $named;
            $entry = $state['actions'][$scope] ?? null;
            if (is_array($entry) && ($entry['context'] ?? null) === $context && is_string($entry['token'] ?? null)) {
                return $entry['token'];
            }
            return $reissue ? ActionToken::issue($state, $scope, $context) : '';
        }, $page);
    }

    /**
     * A fight's form was used (maintenance task 52), or one of the healer's (maintenance task 54): this account's, told by its
     * token's SHA-256, never the token itself. The page it gives is not known yet (formAnswered()).
     * @param array<string, mixed> $state the session ($_SESSION)
     */
    public static function formUsed(array &$state, int $account, #[\SensitiveParameter] string $token): void
    {
        $state[self::FIGHT_FORM] = ['account' => $account, 'form' => hash('sha256', $token), 'page' => null, 'address' => null];
    }

    /**
     * The page the form used last gave, told by the SHA-256 of its kept copy; $address, when that page allows the form's own
     * address for the form alone, is the address with every address the page allows.
     * @param array<string, mixed> $state
     */
    public static function formAnswered(array &$state, string $kept, ?string $address = null): void
    {
        if (!is_array($state[self::FIGHT_FORM] ?? null)) return;
        $state[self::FIGHT_FORM]['page'] = $kept === '' ? null : hash('sha256', $kept);
        $state[self::FIGHT_FORM]['address'] = $address === null ? null : hash('sha256', $address);
    }

    /**
     * Whether $token is the form this account used last in this session, or, with no token, $address (formAnswered()'s) the
     * one its page allows for that form alone.
     * @param array<string, mixed> $state
     */
    public static function formAgain(array $state, int $account, #[\SensitiveParameter] mixed $token, ?string $address = null): bool
    {
        $last = $state[self::FIGHT_FORM] ?? null;
        if (!is_array($last) || ($last['account'] ?? null) !== $account || !is_string($last['form'] ?? null) || !is_string($last['page'] ?? null)) return false;
        if ($address !== null) return ($last['address'] ?? null) === hash('sha256', $address);
        return is_string($token) && hash_equals($last['form'], hash('sha256', $token));
    }

    /**
     * Whether $kept is still the page the form used last gave.
     * @param array<string, mixed> $state
     */
    public static function formPage(array $state, mixed $kept): bool
    {
        $page = $state[self::FIGHT_FORM]['page'] ?? null;
        return is_string($page) && is_string($kept) && hash_equals($page, hash('sha256', $kept));
    }

    /** The kept copy for the user editor's last-page view: the marks as the page had them, no token filled in. */
    public static function view(string $kept): string
    {
        $kept = self::marks($kept, []);
        return (string)preg_replace('/' . preg_quote(self::CSRF_MARKER, '/') . '|' . preg_quote(self::ACTION_MARKER, '/') . '[a-f0-9]+/', '', $kept);
    }

    /** @param array<string, string> $marks */
    private static function marks(string $kept, array $marks): string
    {
        return (string)preg_replace_callback(self::MARK_MARKER, static fn (array $match): string => $marks[$match[1]] ?? (string)base64_decode($match[2], true), $kept);
    }

    /** @return array{0: string, 1: string}|null the scope and context a marker names */
    private static function named(string $hex): ?array
    {
        if (strlen($hex) % 2 !== 0) return null;
        $named = json_decode((string)hex2bin($hex), true);
        if (!is_array($named) || !array_is_list($named) || count($named) !== 2 || !is_string($named[0]) || !is_string($named[1])) {
            return null;
        }
        return [$named[0], $named[1]];
    }
}
