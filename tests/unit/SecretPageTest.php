<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * The one rule for a page that shows a secret once (Phase 6 task 5b, step 0; lib/pageparts.php): the page is sent with
 * Cache-Control: no-store, and the copy of it the game keeps (accounts_output, shown again by badnav.php and the user
 * editor) has the secret part replaced by a fixed note. Each case runs in its own process, since the secrets a page
 * shows are remembered for its request.
 */
final class SecretPageTest extends TestCase
{
    /**
     * Runs PHP code after loading lib/pageparts.php's helpers; returns its standard output. Any PHP message ends the child
     * with an error that names it, as the game's own handler does, and fails here with both streams shown (maintenance
     * task 22f).
     */
    private static function page(string $code): string
    {
        $script = "set_error_handler(static function (int \$s, string \$m, string \$f, int \$l): never { throw new ErrorException(\$m, 0, \$s, \$f, \$l); });"
            . " define('RESURRECTION_ENTRY', true); chdir(" . var_export(dirname(__DIR__, 2), true) . ");"
            . " require 'lib/names.php'; ob_start(); foreach (['constants','datacache','settings','modules','output','sanitize','translator','pageparts'] as \$l) require_once 'lib/'.\$l.'.php'; ob_end_clean();"
            . " \$GLOBALS['output'] = ''; " . $code;
        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        self::assertSame([0, ''], [proc_close($process), $err], $err . $out);
        return $out;
    }

    public function testAPageWithoutASecretIsKeptAsItIs(): void
    {
        self::assertSame('<p>page</p><!--rz-secret-->x<!--/rz-secret-->', self::page("echo resurrection_secret_kept_copy('<p>page</p><!--rz-secret-->x<!--/rz-secret-->');"));
    }

    public function testTheSecretPartIsReplacedByTheNote(): void
    {
        $out = self::page("resurrection_secret_output('<input value=\"S3cret-value-0123456789\">', 'S3cret-value-0123456789');"
            . " \$shown = \$GLOBALS['output']; echo json_encode(['shown' => \$shown, 'kept' => resurrection_secret_kept_copy('<h1>Settings</h1>' . \$shown . '<p>after</p>'), 'page' => resurrection_secret_page()]);");
        $result = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('S3cret-value-0123456789', $result['shown']);
        self::assertSame("<h1>Settings</h1><p class=\"rz-secret-note\">A secret was shown here once. It is not kept, so it cannot be shown again.</p>\n<p>after</p>", $result['kept']);
        self::assertTrue($result['page']);
    }

    public function testASecretOutsideTheMarkedPartKeepsOnlyTheNote(): void
    {
        $out = self::page("resurrection_secret_output('<b>S3cret-value-0123456789</b>', 'S3cret-value-0123456789');"
            . " echo resurrection_secret_kept_copy('<p>also S3cret-value-0123456789 here</p><!--rz-secret--><b>S3cret-value-0123456789</b><!--/rz-secret-->');");
        self::assertSame('<p class="rz-secret-note">A secret was shown here once. It is not kept, so it cannot be shown again.</p>', $out);
    }

    /**
     * A part that is the player's alone (maintenance task 70) goes by the same rule, and the page that has one may be opened
     * again by its own address: only the answer to a GET, with no real secret, and the address in the session alone.
     */
    public function testAPrivatePartIsNotKeptAndItsPageMayBeOpenedAgain(): void
    {
        $page = static fn (string $print, string $method, string $address): array => json_decode(self::page("\$_SESSION = ['page_opened' => 'old.php']; \$session = ['user' => ['acctid' => 7]]; \$_SERVER['REQUEST_METHOD'] = '$method'; \$REQUEST_URI = '$address'; $print"
            . " \$kept = resurrection_secret_kept_copy('<h1>Page</h1>' . \$GLOBALS['output']); resurrection_page_again_keep(\$kept); echo json_encode([\$kept, \$_SESSION]);"), true, 512, JSON_THROW_ON_ERROR);
        $note = "<p class=\"rz-secret-note\">A secret was shown here once. It is not kept, so it cannot be shown again.</p>\n";
        foreach (['<b>Unfollow</b>', ''] as $part) {
            [$kept, $session] = $page("resurrection_private_output('$part');", 'GET', 'bio.php?char=5&c=7-101010');
            self::assertSame('<h1>Page</h1>' . $note, $kept);
            self::assertSame(['page_again' => ['account' => 7, 'address' => 'bio.php?char=5&c=7-101010', 'copy' => hash('sha256', $kept)]], $session);
        }
        // A quiet one leaves nothing in its place, whatever is in it, beside one that leaves the note (maintenance task 96).
        foreach (['<b>Unblock</b>', ''] as $part) {
            [$kept, $session] = $page("resurrection_private_output('<b>Unfollow</b>'); resurrection_private_output('$part', true);", 'GET', 'bio.php?char=5');
            self::assertSame('<h1>Page</h1>' . $note . "\n", $kept);
            self::assertSame('bio.php?char=5', $session['page_again']['address']);
        }
        foreach (["resurrection_private_output('x');|POST|bio.php" => 'a POST', "resurrection_private_output('x'); resurrection_secret_output('<b>key</b>', 'key');|GET|bio.php" => 'a real secret beside it',
                  "resurrection_secret_output('<b>key</b>', 'key');|GET|bio.php" => 'a real secret', 'rawoutput("plain");|GET|bio.php' => 'no part', "resurrection_private_output('x');|GET|//elsewhere.example/" => 'no page of the game',
                  "define('RESURRECTION_REFUSAL_PRESENTATION', true); resurrection_private_output('x');|GET|bio.php" => 'a refusal'] as $case => $label) {
            self::assertSame([], $page(...explode('|', $case))[1], $label);
        }
    }

    public function testPageFooterKeepsTheMaskedCopy(): void
    {
        // The rule sits where the kept copy is made: page_footer() hands saveuser() the copy, never the page.
        $source = (string)file_get_contents('lib/pageparts.php');
        self::assertSame(1, substr_count($source, "\$session['output']=resurrection_secret_kept_copy(\$output);"));
        self::assertSame(0, preg_match("/\\\$session\\['output'\\]\\s*=\\s*\\\$output\\s*;/", $source));
        // The copy then keeps markers for the session's form tokens, never the tokens (Phase 6 task 9).
        self::assertSame(1, substr_count($source, "\$session['output']=resurrection_secret_kept_copy(\$output);\n\t// The setup page's frame has no session before a grant (Phase 6 task 5b): nothing to replace then.\n"
            . "\t// Nor Mail's count and the MoTD's dot, which are the moment's (Maintenance task 70), nor the feed's number, which is the player's alone (task 97): a\n\t// marker stands for each.\n"
            . "\t\$session['output']=\\Resurrection\\Security\\KeptPage::keep(\$session['output'], \$_SESSION ?? [], resurrection_marks_shown());"));
        // Both pages that show a secret use it: Web Maintenance and the setup page.
        self::assertStringContainsString('resurrection_secret_output(resurrection_webcron_once(', (string)file_get_contents('lib/webcron_page.php'));
        // Nothing else prints the part that holds it (maintenance task 78b).
        $calls = [];
        foreach (['.', 'lib', 'lib/setup', 'modules'] as $folder) {
            foreach (glob($folder . '/*.php') ?: [] as $file) {
                if (preg_match('/(?<!function )\bresurrection_webcron_once\(/', (string)file_get_contents($file)) === 1) $calls[] = $file;
            }
        }
        self::assertSame(['lib/webcron_page.php'], $calls);
        self::assertStringContainsString('resurrection_secret_output(', (string)file_get_contents('lib/setup/page.php'));
    }
}
