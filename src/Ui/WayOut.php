<?php
declare(strict_types=1);

namespace Resurrection\Ui;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The way out of a page (Maintenance task 47): the link a player's page already has for leaving, which the page's frame
 * shows beside the title, and last in the menu under a heading "Leave". No page names it: these rules pick it from the
 * page's own navs, by their English text, before translation and after the blocked navs are dropped. buildnavs()
 * (lib/output.php) asks them; page_footer() (lib/pageparts.php) shows what they gave. A page that wants another one
 * names it with resurrection_way_out().
 */
final class WayOut
{
    /** What the English text of a way out begins with; its label is the rest. */
    public const array PREFIXES = ['Return to ', 'Back to '];

    /** The one way out that names no place, and its label. */
    public const string WHENCE = 'Return whence you came';
    public const string BACK = 'Back';

    /** The heading every way out stands under, last in the menu. */
    public const string LEAVE = 'Leave';

    /** The two places that are farthest from any page: the village and the Shades. */
    public const array FAR = ['village.php', 'shades.php'];

    /** Whether a nav's English text (without its key and its colors) is a way out. */
    public static function leaves(string $english): bool
    {
        return $english === self::WHENCE || self::place($english) !== null;
    }

    /** The label of a way out: its text without "Return to" or "Back to", the first letter capital. */
    public static function label(string $english): string
    {
        if ($english === self::WHENCE) { return self::BACK; }
        $place = self::place($english) ?? $english;
        return mb_strtoupper(mb_substr($place, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($place, 1, null, 'UTF-8');
    }

    /** Whether a way out leads as far as the village (its page, or the player's own location by name) or the Shades. */
    public static function far(string $link, string $english, string $location): bool
    {
        if (in_array(basename((string)parse_url($link, PHP_URL_PATH)), self::FAR, true)) { return true; }
        return $location !== '' && self::place($english) === $location;
    }

    /**
     * Which of a page's ways out stands beside the title: the nearest place, so any before the village and the Shades;
     * of two equally near, the one added last. Null when there is none.
     *
     * @param array<array-key, array{link: string, english: string}> $ways in the order the page added them
     */
    public static function pick(array $ways, string $location): int|string|null
    {
        $near = $far = null;
        foreach ($ways as $key => $way) {
            if (self::far($way['link'], $way['english'], $location)) { $far = $key; } else { $near = $key; }
        }
        return $near ?? $far;
    }

    /** The place a text returns to, or null when it does not begin as a way out does. */
    private static function place(string $english): ?string
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($english, $prefix) && trim(substr($english, strlen($prefix))) !== '') {
                return trim(substr($english, strlen($prefix)));
            }
        }
        return null;
    }
}
