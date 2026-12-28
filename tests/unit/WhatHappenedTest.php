<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * What just happened, and the small page's one way on (Maintenance task 48, docs/history/maintenance/MAINT48-20261223.md):
 * the done note and the answer (lib/what_happened.php), the wide button (lib/pageparts.php), and the reasons a letter is
 * refused for (lib/player_mail.php). The parts are shown by the game's own code, in a process of its own
 * (tests/fixtures/happened-render.php and nav-render.php).
 */
final class WhatHappenedTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string NOTE = '<p class="rz-donenote" role="status">Your letter to Page &lt;b&gt;Maren&lt;/b&gt; &amp; Co is on its way.</p>';

    public function testTheDoneNoteIsPlainEscapedText(): void
    {
        ['results' => $given] = $this->shown('happened-render.php', [['note', '`#Your letter to `^Page <b>Maren</b>`0 & Co is on its way.'], ['note', '`#`0 ']]);
        self::assertSame([self::NOTE, ''], $given);
    }

    public function testAKeptNoteIsShownOnceAndARefusalLeavesItWaiting(): void
    {
        $text = 'Your letter to Page <b>Maren</b> & Co is on its way.';
        ['results' => $given] = $this->shown('happened-render.php', [['session'], ['take'], ['keep', 'An earlier note'], ['keep', $text], ['take'], ['take']]);
        self::assertSame(['', self::NOTE . "\n", ''], [$given[1], $given[4], $given[5]], 'nothing, then the last note kept, then nothing');
        ['results' => $given] = $this->shown('happened-render.php', [['session'], ['keep', $text], ['refusal'], ['take'], ['keep', $text]]);
        self::assertSame('', $given[3]);
        self::assertSame($text, $given[4]);
    }

    public function testWithoutASessionNothingIsKeptAndNoneStarts(): void
    {
        $given = $this->shown('happened-render.php', [['keep', 'A note'], ['take']]);
        self::assertSame([['', ''], false], [$given['results'], $given['session']]);
    }

    public function testTheKeptPageLosesTheNoteAndNothingElse(): void
    {
        ['results' => $given] = $this->shown('happened-render.php', [['strip', '<h1>The inn</h1>' . self::NOTE . "\n<p>Cedrik nods.</p>"], ['strip', '<p role="status">Kept</p>']]);
        self::assertSame(['<h1>The inn</h1><p>Cedrik nods.</p>', '<p role="status">Kept</p>'], $given);
    }

    public function testTheAnswerHoldsTheGamesOwnLinesWholeAndWhatTheyBrought(): void
    {
        ['results' => $given] = $this->shown('happened-render.php', [
            ['answer', 'You sold <it>', ['`#MightyE`0 says, "`^Fine work & all`0"', '`$You `bfeel`b lighter.'], [['gold', '+243', 'gold in hand'], ['nothing-of-the-kind', '-1', '<turn>']]],
            ['answer', '`$You lost', ['The wolf wins.'], [], true],
        ]);
        self::assertStringStartsWith('<section class="rz-answer" role="status"><h2>You sold &lt;it&gt;</h2><p>', $given[0]);
        self::assertStringContainsString('MightyE</span>', $given[0]);
        self::assertMatchesRegularExpression("#<span class='[^']+'>Fine work &amp; all</span>#", $given[0]);
        self::assertSame(substr_count($given[0], '<span'), substr_count($given[0], '</span>'), 'every color is closed inside its line');
        self::assertMatchesRegularExpression('#<ul class="rz-gains"><li><img class="rz-gain-icon" src="assets/icons/[^"]+" alt="" width="28" height="28"><span class="rz-gain-text"><b class="rz-gain-number">\+243</b> <span class="rz-gain-words">gold in hand</span></span></li>'
            . '<li><span class="rz-gain-text"><b class="rz-gain-number">-1</b> <span class="rz-gain-words">&lt;turn&gt;</span></span></li></ul></section>\z#', $given[0]);
        self::assertSame('<section class="rz-answer rz-answer-lost" role="status"><h2>You lost</h2><p>The wolf wins.</p></section>', $given[1]);
    }

    public function testTheSmallPagesWayIsItsOneNavAndTheWideButton(): void
    {
        $page = $this->shown('nav-render.php', ['small' => true, 'location' => 'Degolburg', 'navs' => [[['V?Return to %s', 'Degolburg'], 'village.php']]]);
        self::assertSame('', $page['html'], 'no menu for it');
        self::assertSame(['', ''], $page['column']);
        self::assertMatchesRegularExpression('#\A<div class="rz-next"><a href="village\.php\?c=[0-9]+-[0-9]{6}" accesskey="V" aria-keyshortcuts="V" class="button rz-button-primary">Return to Degolburg</a></div>\z#', (string)$page['bigway']);
        // The same navs allowed as without the small page: one entry, with the counter and without.
        $before = $this->shown('nav-render.php', ['location' => 'Degolburg', 'navs' => [[['V?Return to %s', 'Degolburg'], 'village.php']]]);
        $places = static fn (array $given): array => array_map(static fn (string $link): string => (string)preg_replace('/[?&]c=[0-9]+-[0-9]+/', '', $link), $given['allowednavs']);
        self::assertSame($places($before), $places($page));
        self::assertNull($page['wayout']);
        // Any text is a way on, not only a "Return to"; its address and its words are escaped.
        $any = $this->shown('nav-render.php', ['small' => true, 'navs' => [['`%Try "again" <now>`0', 'newday.php?a=1&b=2']]]);
        self::assertMatchesRegularExpression('#<a href="newday\.php\?a=1&amp;b=2&amp;c=[^"]+"[^>]*>Try &quot;again&quot; [^<]*</a>#', (string)$any['bigway']);
    }

    public function testWhatAModuleGaveTheSmallPageStaysItsMenu(): void
    {
        $page = $this->shown('nav-render.php', ['small' => true, 'location' => 'Degolburg', 'before' => [['Module things'], ['Look', 'runmodule.php?module=x']], 'navs' => [['V?Return to Degolburg', 'village.php']]]);
        self::assertStringContainsString('>Return to Degolburg</a>', (string)$page['bigway']);
        self::assertStringContainsString('runmodule.php?module=x', $page['html']);
        self::assertStringNotContainsString('village.php', $page['html']);
        // A blocked way is no button.
        $blocked = $this->shown('nav-render.php', ['small' => true, 'navs' => [['V?Return to Degolburg', 'village.php']], 'block' => ['village.php']]);
        self::assertSame('', $blocked['bigway']);
    }

    public function testEveryReasonALetterIsRefusedForIsItsOwnSentence(): void
    {
        $code = 'define("RESURRECTION_ENTRY", true); require "src/autoload.php"; require "lib/player_mail.php"; $all = [];'
            . 'foreach (ResurrectionMailReason::cases() as $reason) $all[$reason->name] = (new ResurrectionMailRefused($reason, "Page Maren"))->sentence();'
            . 'try { resurrection_mail_subject(str_repeat("x", 256)); } catch (ResurrectionMailRefused $e) { $all["long"] = $e->reason->name; }'
            . 'try { resurrection_mail_subject("\xff"); } catch (ResurrectionMailRefused $e) { $all["bytes"] = $e->reason->name; }'
            . '$all["kept"] = resurrection_mail_kept(["subject" => "Tonight", "body" => "\xff"]); $all["none"] = resurrection_mail_kept(["subject" => ["x"], "body" => "  "]);'
            . 'echo json_encode($all, JSON_THROW_ON_ERROR);';
        $all = $this->read(['-r', $code], '');
        self::assertSame(['LongSubject', 'Unreadable', [['Subject, not sent:', 'Tonight']], []], [$all['long'], $all['bytes'], $all['kept'], $all['none']]);
        unset($all['long'], $all['bytes'], $all['kept'], $all['none']);
        self::assertSame(["%s's mailbox is full. Nothing was sent.", 'Page Maren'], $all['MailboxFull']);
        self::assertSame('This letter was sent already, or its page is too old. This press sent nothing.', $all['Expired']);
        self::assertSame('Say who the letter is for.', $all['NoRecipient']);
        self::assertSame('Too many players match that name. Type more of it.', $all['TooManyMatches']);
        self::assertSame('Something about this letter changed while you were writing. Nothing was sent. Copy your words and write it again.', $all['Changed']);
        self::assertSame(['Your letter is %s letters too long. Shorten it and send it again. Nothing was sent.', '0'], $all['TooLong']);
        $other = array_diff_key($all, array_flip(['MailboxFull', 'TooLong', 'Expired', 'NoRecipient', 'TooManyMatches', 'Changed']));
        self::assertNotSame([], $other);
        foreach ($other as $name => $sentence) { self::assertStringEndsWith(' Nothing was sent.', $sentence, $name); }
        self::assertCount(count($all), array_unique(array_map('serialize', $all)));
    }

    /** @param array<array-key, mixed> $input @return array<string, mixed> */
    private function shown(string $fixture, array $input): array
    {
        return $this->read(['tests/fixtures/' . $fixture], json_encode($input, JSON_THROW_ON_ERROR));
    }

    /** @param list<string> $arguments @return array<string, mixed> */
    private function read(array $arguments, string $input): array
    {
        $process = proc_open([PHP_BINARY, ...$arguments], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, self::ROOT);
        self::assertIsResource($process);
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        self::assertSame([0, ''], [proc_close($process), $err], $out . "\n" . $err);
        $page = json_decode($out, true);
        self::assertIsArray($page, $out . "\n" . $err);
        return $page;
    }
}
