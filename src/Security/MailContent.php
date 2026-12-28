<?php
declare(strict_types=1);
namespace Resurrection\Security;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/** Mail business schema; player text is never a translation envelope. */
final class MailContent
{
    public static function id(mixed $value, bool $system = false): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', (string)$value) ||
            strlen((string)$value) > 10 || (float)$value > 4294967295 || (!$system && (string)$value === '0')) {
            throw new \DomainException('Invalid mail account.');
        }
        return (int)$value;
    }

    public static function text(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || strlen($value) > 262140) {
            throw new \DomainException('Invalid mail text.');
        }
        return $value;
    }

    public static function subject(mixed $value): string
    {
        $value = preg_replace('/[\x00-\x1f\x7f]/', '', str_replace('`n', '', self::text($value)));
        if (mb_strlen($value, 'UTF-8') > 255) throw new \DomainException('Mail subject is too long.');
        return $value;
    }

    /** The control characters no letter may hold. */
    private const CONTROLS = '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/';

    public static function body(mixed $value, int $limit): string
    {
        if ($limit < 1 || $limit > 65535) throw new \DomainException('Invalid mail size limit.');
        // Historical byte cap, without splitting a UTF-8 code point or stripping literal slashes.
        return mb_strcut(self::words($value), 0, $limit, 'UTF-8');
    }

    /** A letter's words as they are stored, before the cap: each line's end one newline, and no control character. */
    private static function words(mixed $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", str_replace('`n', "\n", self::text($value)));
        if (preg_match(self::CONTROLS, $value)) throw new \DomainException('Invalid mail control character.');
        return $value;
    }

    /** A text without the control characters no letter may hold, its bytes made valid. */
    public static function readable(string $value): string
    {
        return (string)preg_replace(self::CONTROLS, '', mb_scrub($value, 'UTF-8'));
    }

    /** An emoji, and what a letter of one takes on after it: marks, a skin tone, a flag's tags. */
    private const PICTURE = '[\x{A9}\x{AE}\x{203C}\x{2049}\x{2122}\x{2139}\x{2190}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{1F000}-\x{1F1E5}\x{1F200}-\x{1F3FA}\x{1F400}-\x{1FAFF}\x{1FC00}-\x{1FFFD}]';
    private const WITH = '[\p{M}\x{200C}\x{1F3FB}-\x{1F3FF}\x{E0020}-\x{E007F}]*';

    /**
     * One letter as a reader sees it: an accent or an emoji of several parts too. \X alone takes a row of emoji for one letter in
     * PCRE2 10.42, which Debian 12 and Ubuntu 24.04 have, so an emoji and what is joined to it are spelled out.
     */
    public const LETTER = '/' . self::PICTURE . self::WITH . '(?:\x{200D}' . self::PICTURE . '?' . self::WITH . ')*|\X/u';

    /** By how many letters a player's own words are over the cap, which counts bytes (maintenance task 70). */
    public static function over(mixed $value, int $limit): int
    {
        return self::lettersOver(self::words($value), $limit);
    }

    /**
     * By how many letters a text is over $limit: how many have to go from its end for the rest to fit. The one count of a
     * letter's, a petition's and the words on a player's page (maintenance task 73), each with its own limit. $size measures a
     * text as that limit does, bytes unless it says otherwise; it gives every byte at least a quarter, as characters do, and a
     * longer beginning of a text is never smaller.
     *
     * @param (callable(string): int)|null $size
     */
    public static function lettersOver(string $text, int $limit, ?callable $size = null): int
    {
        $size ??= strlen(...);
        if ($size($text) <= $limit) return 0;
        // All of them are only counted; the ones that may fit, which stand at the beginning, are looked at.
        $all = preg_match_all(self::LETTER, $text);
        if ($all === false || !preg_match_all(self::LETTER, mb_strcut($text, 0, 4 * $limit + 256, 'UTF-8'), $first)) {
            return max(1, mb_strlen($text, 'UTF-8') - mb_strlen(mb_strcut($text, 0, $limit, 'UTF-8'), 'UTF-8'));
        }
        $ends = [0];
        foreach ($first[0] as $letter) $ends[] = end($ends) + strlen($letter);
        $fits = 0;
        $past = count($ends);
        while ($past - $fits > 1) {
            $middle = intdiv($fits + $past, 2);
            if ($size(substr($text, 0, $ends[$middle])) <= $limit) $fits = $middle;
            else $past = $middle;
        }
        return $all - $fits;
    }

    /** Whether a text that a link brings along begins with an empty line: it is what the letter answers, and goes under it. */
    public static function answered(string $value): bool
    {
        return preg_match('/\A[\r\n]/', $value) === 1;
    }

    /** @return non-empty-list<string|int|float|bool> */
    public static function translated(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) < 1 || count($value) > 33 || !is_string($value[0])) {
            throw new \DomainException('Invalid translated mail.');
        }
        foreach ($value as $arg) {
            if (!is_string($arg) && !is_int($arg) && !is_bool($arg) && !(is_float($arg) && is_finite($arg))) {
                throw new \DomainException('Invalid translated mail argument.');
            }
            if (is_string($arg)) self::text($arg);
        }
        $encoded = serialize($value);
        if (strlen($encoded) > 65535 || ScalarState::read($encoded) !== $value) throw new \DomainException('Translated mail is too large.');
        // Bound and validate the shipped sprintf vocabulary, including literal percentages.
        $sprintf = str_replace('`%', '`%%', $value[0]);
        $format = preg_replace('/%%/', '', $sprintf);
        preg_match_all('/%(?:[1-9][0-9]*\$)?[-+0 ]*(?:[0-9]{1,3})?(?:\.[0-9]{1,3})?[bcdeEfFgGosuxX]/', $format, $matches);
        if (str_contains(preg_replace('/%(?:[1-9][0-9]*\$)?[-+0 ]*(?:[0-9]{1,3})?(?:\.[0-9]{1,3})?[bcdeEfFgGosuxX]/', '', $format), '%') || count($matches[0]) !== count($value)-1) {
            throw new \DomainException('Invalid translated mail format.');
        }
        try { if (strlen(vsprintf($sprintf, array_slice($value, 1))) > 65535) throw new \DomainException('Expanded mail is too large.'); }
        catch (\Throwable $error) { throw new \DomainException('Invalid translated mail format.', 0, $error); }
        return $value;
    }

    /** Stored system payload only. Invalid envelopes remain literal, never sprintf arguments.
     * @return non-empty-list<string|int|float|bool>|null
     */
    public static function stored(mixed $value): ?array
    {
        try { return self::translated(ScalarState::read($value)); }
        catch (\DomainException) { return null; }
    }

    /** @param array<string,mixed> $parsed
     * @param list<string> $allowed
     */
    public static function transport(string $raw, array $parsed, array $allowed): void
    {
        if (strlen($raw) > 800000) throw new \InvalidArgumentException('Mail request is too large.');
        $actual = [];
        foreach ($raw === '' ? [] : explode('&', $raw) as $pair) {
            $parts = explode('=', $pair, 2); $key = urldecode($parts[0]);
            if (count($parts) !== 2 || !in_array($key, $allowed, true) || array_key_exists($key, $actual)) {
                throw new \InvalidArgumentException('Invalid mail transport.');
            }
            $actual[$key] = urldecode($parts[1]);
        }
        ksort($actual); ksort($parsed);
        if ($actual !== $parsed) throw new \InvalidArgumentException('Ambiguous mail transport.');
    }
}
