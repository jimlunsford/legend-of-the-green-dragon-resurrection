<?php
declare(strict_types=1);

namespace Resurrection\Tests;

use PHPUnit\Framework\TestCase;
use PhpToken;

/**
 * What earlier tasks left in the code (maintenance task 89b): two functions with one name, code that nothing calls and comments that said what is so no
 * longer. It reads the shipped code, with no database.
 */
final class LeftOverCodeTest extends TestCase
{
    /** @return array<string, string> each shipped PHP file with what it holds */
    private static function shipped(): array {
        $root = dirname(__DIR__, 2);
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !in_array(substr($file->getPathname(), strlen($root) + 1), ['.git', 'vendor', 'tests', 'lab', 'var', '.runtime', '.local-play'], true))) as $file) {
            if ($file->getExtension() === 'php') $files[substr($file->getPathname(), strlen($root) + 1)] = (string)file_get_contents($file->getPathname());
        }
        ksort($files);
        return $files;
    }

    /**
     * The functions of a file, a class's methods and the closures aside: name => its line.
     * @return array<string, int>
     */
    private static function functions(string $source): array {
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $found = [];
        $depth = 0;
        $classes = [];
        $opens = false;
        foreach ($tokens as $at => $token) {
            if ($token->is([T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM]) && ($tokens[$at - 1]->text ?? '') !== '::') $opens = true;
            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                if ($opens && $token->text === '{') { $classes[] = $depth; $opens = false; }
            } elseif ($token->text === '}') {
                if ($classes !== [] && end($classes) === $depth) array_pop($classes);
                $depth--;
            } elseif ($token->is(T_FUNCTION) && $classes === []) {
                $name = $tokens[$at + 1]->text === '&' ? $tokens[$at + 2] : $tokens[$at + 1];
                if ($name->is(T_STRING)) $found[strtolower($name->text)] = $token->line;
            }
        }
        return $found;
    }

    /** A page that loads both of two functions with one name stops with an error, so each name is one function's in all of the game. */
    public function testEachFunctionHasANameOfItsOwn(): void {
        $homes = [];
        foreach (self::shipped() as $file => $source) foreach (self::functions($source) as $name => $line) $homes[$name][] = "$file:$line";
        self::assertGreaterThan(2500, count($homes));
        self::assertSame([], array_filter($homes, static fn (array $at): bool => count($at) > 1));
        foreach (['resurrection_day_words' => 'lib/newday_page.php', 'resurrection_news_day_words' => 'lib/news_line.php'] as $name => $file) self::assertStringStartsWith($file . ':', $homes[$name][0]);
    }

    public function testNothingIsLeftOfWhatNothingCalled(): void {
        $files = self::shipped();
        foreach (['resurrection_account_back_link', 'resurrection_nav_disclos', 'IS_INSTALLER', 'rz-navmore', 'rz-admin-back'] as $gone) {
            self::assertSame([], array_keys(array_filter($files, static fn (string $source): bool => str_contains($source, $gone))), $gone);
            self::assertStringNotContainsString($gone, (string)file_get_contents(dirname(__DIR__, 2) . '/assets/ui/resurrection.css'), $gone);
        }
        // The word for every place at once: the moderator's page has a list of its own, and the chat feed goes on refusing it.
        self::assertSame(1, substr_count($files['lib/commentary.php'], "'__all__'"));
        self::assertStringContainsString("\$section === '__all__') return \$refuse(403, 'Not available.');", $files['lib/commentary.php']);
        // Whom no ban stops is asked in one place, and answered in another.
        self::assertStringNotContainsString("['banoverride']", $files['lib/account_recovery.php']);
        self::assertStringContainsString("resurrection_ban_exempt(\$account) !== ''", $files['lib/account_recovery.php']);
    }

    public function testTheCommentsSayWhatIsSo(): void {
        $files = self::shipped();
        // The help and the primer read daysperday as the game does (HelpAndAboutHttpTests).
        self::assertStringNotContainsString('FAQ read 2', $files['lib/configuration_descriptors.php']);
        self::assertMatchesRegularExpression('/and a backtick that ends the text, which begins no code\.\n \*\n/', $files['lib/output.php']);
        self::assertStringNotContainsString('past the end of the text', $files['lib/output.php']);
        // Every sign-up from an address counts, not only the accounts made.
        self::assertStringContainsString('signup_hourly, every sign-up from one address in an hour', $files['lib/settings.php']);
        self::assertStringNotContainsString('accounts made from one address', $files['lib/settings.php']);
    }
}
