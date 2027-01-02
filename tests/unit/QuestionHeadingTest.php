<?php
declare(strict_types=1);

namespace Resurrection\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PhpToken;

/**
 * The heading of every question the game asks before something is done is in title case (maintenance task 89b; docs/UI-DESIGN-SPEC.md, "Staff
 * screens: the pattern"). It reads the code: wherever resurrection_staff_question() is called, each text that ends in a question mark up to its
 * third argument, in the function the call stands in, is a heading it may show. A call whose heading this cannot find fails too, so that the next
 * question is caught however it's written.
 */
final class QuestionHeadingTest extends TestCase
{
    /** The words that stay small, but at a heading's two ends. A verb's "In" and "On" ("Sign In", "Turn On") may be capitals, so those two may be either. */
    private const array SMALL = ['a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'nor', 'of', 'or', 'the', 'to'];
    private const array EITHER = ['in', 'on', 'up', 'off'];

    /** @return array<string, array{0: string, 1: int, 2: list<string>, 3: bool}> "file:line" => the file, the line, the headings, and whether the third argument is '' */
    public static function questions(): array {
        $questions = [];
        $root = dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !in_array(substr($file->getPathname(), strlen($root) + 1), ['.git', 'vendor', 'tests', 'lab', 'var', '.runtime', '.local-play'], true)));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            $source = (string)file_get_contents($file->getPathname());
            if (!str_contains($source, 'resurrection_staff_question')) continue;
            $name = substr($file->getPathname(), strlen($root) + 1);
            foreach (self::asked($source) as [$line, $headings, $none]) $questions[$name . ':' . $line] = [$name, $line, $headings, $none];
        }
        ksort($questions);
        return $questions;
    }

    /**
     * Each call in a file: its line, the headings it may show, and whether its third argument is the empty text.
     * @return list<array{0: int, 1: list<string>, 2: bool}>
     */
    private static function asked(string $source): array {
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $calls = [];
        foreach ($tokens as $at => $token) {
            if (!$token->is(T_STRING) || $token->text !== 'resurrection_staff_question' || $tokens[$at + 1]->text !== '(' || $tokens[$at - 1]->is(T_FUNCTION)) continue;
            // The third argument, by its commas.
            $depth = 0;
            $argument = 0;
            $third = [];
            for ($next = $at + 1; ; $next++) {
                if (in_array($tokens[$next]->text, ['(', '[', '{'], true) || $tokens[$next]->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
                elseif (in_array($tokens[$next]->text, [')', ']', '}'], true) && --$depth === 0) break;
                elseif ($depth === 1 && $tokens[$next]->text === ',') { if (++$argument === 3) break; continue; }
                if ($argument === 2) $third[] = $tokens[$next];
            }
            $calls[] = [$token->line, self::headings(array_slice($tokens, self::opens($tokens, $at), $next - self::opens($tokens, $at))), count($third) === 1 && self::text($third[0]) === ''];
        }
        return $calls;
    }

    /**
     * Where the function a call stands in begins, or 0 for a page's own lines.
     * @param list<PhpToken> $tokens
     */
    private static function opens(array $tokens, int $call): int {
        $depth = 0;
        for ($at = $call; $at >= 0; $at--) {
            if ($tokens[$at]->text === '}') $depth++;
            elseif ($tokens[$at]->text === '{' || $tokens[$at]->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth--;
            // A named function whose braces hold the call; a closure in a function is the function's.
            elseif ($depth < 0 && $tokens[$at]->is(T_FUNCTION) && $tokens[$at + 1]->is(T_STRING)) return $at;
        }
        return 0;
    }

    /**
     * The texts that end in a question mark, with a word before it: a query's value has a sign or a space there.
     * @param list<PhpToken> $tokens
     * @return list<string>
     */
    private static function headings(array $tokens): array {
        $headings = [];
        foreach ($tokens as $token) {
            $text = self::text($token);
            if ($text !== null && preg_match('/\A[a-z%"\'].*[a-z0-9"\')]\?\z/is', $text) === 1 && !str_contains($text, '.php')) $headings[] = $text;
        }
        return array_values(array_unique($headings));
    }

    /** A text as the code has it, or null for anything else. */
    private static function text(PhpToken $token): ?string {
        return $token->is(T_CONSTANT_ENCAPSED_STRING) ? stripslashes(substr($token->text, 1, -1)) : null;
    }

    /** What keeps a heading from being in title case, or ''. */
    private static function wrong(string $heading): string {
        $words = explode(' ', rtrim($heading, '?'));
        foreach ($words as $place => $word) {
            $plain = trim($word, "\"'(),.:;!");
            $end = $place === 0 || $place === count($words) - 1;
            // A name or a number that is put in.
            if ($plain === '' || $plain[0] === '%' || ctype_digit($plain[0])) continue;
            $small = in_array(strtolower($plain), self::SMALL, true);
            if ($small && !$end && ctype_upper($plain[0])) return "'$plain' is small in a title";
            if (!ctype_upper($plain[0]) && ($end || (!$small && !in_array($plain, self::EITHER, true)))) return "'$plain' has a capital in a title";
        }
        return '';
    }

    public function testTheCodeAsksTheQuestionsItIsKnownToAsk(): void {
        $questions = self::questions();
        // The calls are found: fewer than these would mean that this test reads less than the game asks.
        // Three of them went with maintenance task 99: what staff took off a page for good, they asked about first ("Block This Bio?", "Block This Motto?", "Clear These Links?"); it can be put back now.
        // The Crier's Board's module asked whether to take down one's notice, and went with maintenance task 101; the talk asks the same of a post.
        self::assertGreaterThanOrEqual(24, count($questions), implode("\n", array_keys($questions)));
        $headings = array_merge(...array_values(array_map(static fn (array $question): array => $question[2], $questions)));
        foreach (['Delete This Account?', 'Lift This Ban?', 'Lift These Bans?', 'Delete This News Line?', 'Delete This Letter?', 'Turn Down This Application?', 'Remove This Member From Your Clan?', 'Step Down as Founder?',
            'Are You Sure You Want to Withdraw From Your Clan?', "Block This Clan's Public Description?", 'Take Down Your Post?', 'Take Down Your Reply?', 'Grant This Account a New Day?',
            "Fix This Account's Navigation?", 'Let This Account Sign In Without Confirming Its Email Address?', 'Give Every Player the Title of Their Dragon Kills?', "Clear This Weapon's Name?", "Clear This Armor's Name?",
            "Clear This Mount's Name?", "Clear This Name's Colors?", 'Turn On %s?', 'Uninstall These %s Modules?', 'Delete %s?', 'Close the Bounty on %s?', 'Turn Off Web Maintenance?'] as $heading) self::assertContains($heading, $headings);
    }

    /** @param list<string> $headings */
    #[DataProvider('questions')]
    public function testEveryQuestionsHeadingIsInTitleCase(string $file, int $line, array $headings, bool $none): void {
        // A page that only reads the answer has no heading to show: its question stood on another.
        if (!$none) self::assertNotSame([], $headings, "$file:$line asks a question whose heading this test cannot find. Write it in the function that asks.");
        self::assertSame([], array_filter(array_combine($headings, array_map(self::wrong(...), $headings))), "$file:$line");
    }

    public function testWhatATitleIs(): void {
        foreach (['Delete This Account?', 'Step Down as Founder?', 'Let This Account Sign In Without Confirming Its Email Address?', 'Turn On These %s Modules?', 'Close the Bounty on %s?', 'Sort 3 Addresses?'] as $right) self::assertSame('', self::wrong($right), $right);
        foreach (['Delete this account?', 'delete This Account?', 'Step Down As Founder?', 'Give Every Player The Title?', 'What Is This For the?', 'Remove This Member from Your Clan?'] as $wrong) self::assertNotSame('', self::wrong($wrong), $wrong);
        // A call in the next page somebody writes, however it gives its heading.
        self::assertSame([[2, ['Burn this letter?', 'Burn it?'], false]], self::asked("<?php function a() { \$q = 'Burn this letter?'; \$r = ['b' => 'Burn it?']; if (1) {\nresurrection_staff_question('a.php?', f('x', 'y'), \$q, 'And this?'); } }"));
        self::assertSame([[1, [], false]], self::asked("<?php function b() { return 'Not this?'; } function a(\$q) { resurrection_staff_question('a.php', 'A', \$q, ''); }"));
        self::assertSame([[1, [], true]], self::asked("<?php function a() { resurrection_staff_question('a.php', 'A', '', ''); }"));
    }
}
