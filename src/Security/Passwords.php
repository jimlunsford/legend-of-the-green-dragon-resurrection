<?php
declare(strict_types=1);
namespace Resurrection\Security;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

final class Passwords
{
    public static function hash(#[\SensitiveParameter] string $password): string
    {
        // PASSWORD_DEFAULT currently uses bcrypt. Reject truncation and NULs.
        if (self::broken($password) !== null) {
            throw new \InvalidArgumentException('Password must contain 12 to 72 bytes and no NUL characters.');
        }
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** Which rule a new password breaks: 'short' (under 12 bytes), 'long' (over 72 bytes, or one with a NUL), or none. */
    public static function broken(#[\SensitiveParameter] string $password): ?string
    {
        if (strlen($password) < 12) { return 'short'; }
        return strlen($password) > 72 || str_contains($password, "\0") ? 'long' : null;
    }

    public static function verify(#[\SensitiveParameter] mixed $password, #[\SensitiveParameter] mixed $hash): bool
    {
        if (!is_string($password) || !is_string($hash) || $password === '' || strlen($password) > 72 ||
            str_contains($password, "\0") || password_get_info($hash)['algo'] === null) {
            return false;
        }
        // No legacy MD5 branch and no request-controlled stored-hash bypass.
        return !hash_equals($hash, $password) && password_verify($password, $hash);
    }
}
