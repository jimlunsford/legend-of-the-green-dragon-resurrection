<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
require_once __DIR__ . '/../../src/Ui/AssetUrl.php';

/**
 * Forms and buttons on real pages (Phase 5 task 9, docs/history/phase-5/PHASE5-TASK9-FORMS-20261031.md). In the Resurrection template:
 * each form has at most one primary button, and the forms task 9 names (create a character, bank deposit, borrow and
 * withdraw, the inn's room, the healer's heal, commentary Add, preferences Save, mail Send) exactly one; the weapon and
 * armor shops none, each affordable item's row holding its one Buy button (maintenance task 58; until then a link, task 10,
 * docs/history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md); every
 * control a player fills in has a bound label; showform()'s sections are server-drawn tabs, one aria-selected, each
 * controlling its section, with no inline event handler or inline script in the page's content: a page's of this test's own, since
 * preferences' sections are lines that open (maintenance task 73), each a form with one primary, and so are the account
 * editor's (maintenance task 75), one form with one primary.
 * Preferences has no Skin control (Phase 5 task 15: the skins and skin selection are gone).
 *
 * Until Phase 5 task 15 each page was also rendered in a 1.1.2 skin (jade.htm, by its cookie), every button's markup
 * byte for byte what 5b3ca63 printed (OLD_SKIN_BUTTONS); the skins are gone, and so is that pin
 * (docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 *
 * Pages are rendered by the PHP CLI as TemplateRenderTest renders them. The test does not depend on the order it runs
 * in: an installed database is used as it is; an empty one is installed here with scripts/install.php --modules=none
 * and emptied again afterwards. The player it creates and its mail are removed.
 */
final class FormsRenderTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string LOGIN = 'FormsRender';
    private const string PASSWORD = 'Synthetic forms render player password';

    /** The pages, each in the state set here (level 7, 5,000 gold, 2,000 in the bank, 30 of 70 hitpoints). */
    private const array PAGES = ['create.php', 'petition.php', 'village.php', 'bank.php', 'bank.php?op=deposit', 'bank.php?op=withdraw',
        'bank.php?op=borrow', 'weapons.php', 'armor.php', 'inn.php?op=room&pay=1', 'healer.php?op=buy&pct=100', 'prefs.php',
        'mail.php?op=address', 'mail.php?op=write&to=' . self::LOGIN];

    /**
     * The form, by its action, whose one primary button task 9 names on each page. The weapon and armor shops have
     * none since task 10 (Jim's review of task 9): an item the player can afford has an outlined button, not a filled one.
     */
    private const array PRIMARY = [
        'create.php' => ['create.php?op=create'],
        'village.php' => ['village.php?comment=1'],
        // Maintenance task 59: the bank is one page, whose gold button is its primary; the deposit's and the withdrawal's
        // addresses show it.
        'bank.php' => ['bank.php?op=depositall'],
        'bank.php?op=deposit' => ['bank.php?op=depositall'],
        'bank.php?op=withdraw' => ['bank.php?op=depositall'],
        'bank.php?op=borrow' => ['bank.php?op=withdrawfinish'],
        'inn.php?op=room&pay=1' => ['inn.php?op=room&pay=1'],
        'healer.php?op=buy&pct=100' => ['healer.php?op=buy&pct=100'],
        'prefs.php' => ['prefs.php?op=save'],
        'mail.php?op=write&to=' . self::LOGIN => ['mail.php?op=send'],
        // Maintenance task 70: the search is what the page is for.
        'mail.php?op=address' => ['mail.php?op=write'],
        // Phase 5 task 11: the petition's Submit is its form's primary action.
        'petition.php' => ['petition.php?op=submit'],
    ];

    public function testFormsHaveOnePrimaryAndLabelledInputs(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        $root = (string)realpath(self::ROOT);
        $work = sys_get_temp_dir() . '/resurrection-forms-render-' . bin2hex(random_bytes(6));
        $tree = $work . '/tree';
        mkdir($tree . '/.sessions', 0700, true);
        $installed = false;
        $player = 0;
        $saved = null;
        try {
            foreach (scandir($root) ?: [] as $entry) {
                if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
                symlink($root . '/' . $entry, $tree . '/' . $entry);
            }
            file_put_contents($tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
                'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
                'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
            chmod($tree . '/dbconnect.php', 0600);
            $state = $this->php($tree, 'echo resurrection_install_state();');
            self::assertContains($state, ['empty', 'installed'], 'The disposable test database must be empty or installed.');
            if ($state === 'empty') {
                [$code, $out, $err] = $this->process([PHP_BINARY, 'scripts/install.php', '--modules=none', $tree . '/dbconnect.php'], $root,
                    ['RESURRECTION_ADMIN_LOGIN' => 'FormsRenderAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic forms render admin password'] + getenv());
                self::assertSame(0, $code, $err . $out);
                $installed = true;
            }

            // Players may delete their character (selfdelete), so preferences shows its delete button; restored afterwards.
            // The game clock is pinned too (GameClock, Phase 5 task 11), so a run that crosses a game-day boundary does not
            // send the signed-in pages to a new day.
            $pinned = ['selfdelete' => '1'] + GameClock::settings();
            $saved = json_decode($this->php($tree, '$s = []; foreach (' . var_export(array_keys($pinned), true) . ' as $n) $s[$n] = db_query("SELECT value FROM settings WHERE setting=?", true, [$n]); echo json_encode($s);'), true);
            foreach ($pinned as $name => $value) { $this->php($tree, 'savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }

            $player = (int)$this->php($tree, 'require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export(self::LOGIN, true) . ', ' . var_export(self::PASSWORD, true) . ');'
                . ' db_query("UPDATE accounts SET loggedin=1, level=7, gold=5000, goldinbank=2000, hitpoints=30, maxhitpoints=70, turns=10, weaponvalue=0, armorvalue=0, boughtroomtoday=0 WHERE acctid=?", true, [$id]); echo $id;');
            self::assertGreaterThan(0, $player);
            $version = (int)$this->php($tree, 'echo db_query("SELECT authversion FROM accounts WHERE acctid=?", true, [' . $player . '])[0]["authversion"];');
            $session = ['acctid' => $player, 'authversion' => $version];

            foreach (self::PAGES as $url) {
                $signedIn = !in_array($url, ['create.php', 'petition.php'], true);
                $page = $this->visit($tree, $work, $url, $signedIn ? $session : null, $player);
                self::assertStringContainsString('<link rel="stylesheet" href="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/resurrection.css') . '">', $page, $url);
                $document = \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR);
                $this->assertPrimaries($document, $url);
                $this->assertLabelled($document, $url);
                if (in_array($url, ['weapons.php', 'armor.php'], true)) { $this->assertShopButtons($document, $url); }
                if (in_array($url, ['bank.php', 'bank.php?op=deposit', 'bank.php?op=withdraw'], true)) { $this->assertBankBox($document, $url); }
                if ($url === 'prefs.php') {
                    $this->assertParts($document, $page);
                    // No Skin row (1.1.2's "Skin" select of templates/*.htm), and no other control named template.
                    self::assertSame(0, $document->querySelectorAll('[name="template"]')->length);
                    self::assertSame(0, $document->querySelectorAll('option[value$=".htm"]')->length);
                    // 1.1.2's tab script is gone with the skins; the tabs come from the server.
                    self::assertStringNotContainsString('function prepare_form(id){', $page);
                }
            }
            // The account editor, for a player with that flag: showform() with its sections as lines; then a form with tabs, on a page in this test's own tree.
            $this->php($tree, 'db_query("UPDATE accounts SET superuser=? WHERE acctid=?", true, [SU_EDIT_USERS, ' . $player . ']);');
            $page = $this->visit($tree, $work, 'user.php?op=edit&userid=' . $player, $session, $player);
            $this->assertLines(\Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR), $page);
            file_put_contents($tree . '/forms-render.php', "<?php\ndefine('RESURRECTION_ENTRY', true); require_once __DIR__ . '/src/autoload.php'; require_once 'common.php'; require_once 'lib/showform.php';\n"
                . "page_header('Tabs'); rawoutput('<form action=\"forms-render.php\" method=\"POST\">');\n"
                . "showform(['One,title', 'a' => 'A text', 'b' => 'A number,int', 'Two,title', 'c' => 'Yes or no,bool', 'Three,title', 'd' => 'A choice,enum,0,Nothing,1,Something'], ['a' => 'x', 'b' => 1, 'c' => 1, 'd' => 0]);\n"
                . "rawoutput('</form>'); page_footer();\n");
            $page = $this->visit($tree, $work, 'forms-render.php', $session, $player);
            $this->assertTabs(\Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR), $page);
        } finally {
            $cleanup = [];
            if ($player > 0) {
                $cleanup[] = $this->php($tree, 'db_query("DELETE FROM mail WHERE msgto=? OR msgfrom=?", true, [' . $player . ', ' . $player . ']); foreach (["accounts_output", "accounts"] as $t) db_query("DELETE FROM " . db_identifier($t) . " WHERE acctid=?", true, [' . $player . ']); echo "removed";', false);
            }
            if (is_array($saved) && !$installed) {
                $restore = '';
                foreach ($saved as $name => $rows) {
                    $restore .= 'db_query("DELETE FROM settings WHERE setting=?", true, [' . var_export($name, true) . ']);';
                    foreach ($rows as $row) {
                        $restore .= ' db_query("INSERT INTO settings (setting, value) VALUES (?, ?)", true, [' . var_export($name, true) . ', ' . var_export($row['value'], true) . ']);';
                    }
                }
                $cleanup[] = $this->php($tree, $restore . ' echo "settings restored";', false);
            }
            if ($installed) {
                $cleanup[] = $this->php($tree, 'foreach (array_column(db_query("SHOW TABLES"), "Tables_in_resurrection_test") as $t) db_query("DROP TABLE " . db_identifier($t)); echo resurrection_install_state();', false);
            }
            $this->remove($work);
        }
        self::assertSame(array_merge($player > 0 ? ['removed'] : [], is_array($saved) && !$installed ? ['settings restored'] : [],
            $installed ? ['empty'] : []), $cleanup);
    }

    /** At most one primary in any form; exactly one in each form task 9 names, and at least one such form. */
    private function assertPrimaries(\Dom\HTMLDocument $document, string $url): void
    {
        $named = 0;
        foreach ($document->querySelectorAll('form') as $form) {
            // The one form of a talk's buttons (maintenance task 96) posts where the box does and has none of its own in it.
            if ($form->getAttribute('class') === 'rz-press') continue;
            $count = $form->querySelectorAll('.rz-button-primary')->length;
            self::assertLessThanOrEqual(1, $count, $url . ': ' . $form->getAttribute('action'));
            foreach (self::PRIMARY[$url] ?? [] as $action) {
                if (str_starts_with((string)$form->getAttribute('action'), $action)) {
                    self::assertSame(1, $count, $url . ': ' . $form->getAttribute('action'));
                    $named++;
                }
            }
        }
        if (isset(self::PRIMARY[$url])) {
            self::assertGreaterThan(0, $named, $url . ': no form ' . implode(', ', self::PRIMARY[$url]));
        } else {
            self::assertSame(0, $document->querySelectorAll('.rz-button-primary')->length, $url);
        }
    }

    /**
     * The weapon and armor shops (maintenance task 58): each item the player can afford is one row's one buy form, with one
     * button that says what it buys, goes once, and is not a primary; the page has no primary and no other button, and no
     * table.
     */
    private function assertShopButtons(\Dom\HTMLDocument $document, string $url): void
    {
        $forms = 0;
        foreach ($document->querySelectorAll('.rz-content form') as $form) {
            if (!str_starts_with((string)$form->getAttribute('action'), $url . '?op=buy')) { continue; }
            $forms++;
            $buttons = $form->querySelectorAll('button');
            self::assertSame(1, $buttons->length, $url);
            $button = $buttons->item(0);
            self::assertSame('button', $button->getAttribute('class'), $url);
            self::assertTrue($button->hasAttribute('data-rz-once'), $url);
            $row = $form->closest('li.rz-ware');
            self::assertNotNull($row, $url . ': the button sits in its row');
            $name = trim((string)$row->querySelector('.rz-ware-text b')?->textContent);
            self::assertStringStartsWith('Buy ' . $name . ', ', (string)$button->getAttribute('aria-label'), $url);
            self::assertMatchesRegularExpression('/\ABuy\s+[0-9,]+ gold\z/', trim((string)$button->textContent), $url);
        }
        self::assertSame(9, $forms, $url . ': every item affordable at 5,000 gold');
        self::assertSame(0, $document->querySelectorAll('.rz-content .rz-button-primary, .rz-content table')->length, $url);
        self::assertSame($forms, $document->querySelectorAll('.rz-content .button')->length, $url);
    }

    /**
     * The bank's box (maintenance task 59): one form and one one-use token for Deposit, which Enter presses, and
     * Withdraw, neither a primary; the gold button its own form, sent once.
     */
    private function assertBankBox(\Dom\HTMLDocument $document, string $url): void
    {
        $box = $document->querySelectorAll('.rz-content form.rz-bankform');
        self::assertSame(1, $box->length, $url);
        $form = $box->item(0);
        self::assertSame('bank.php?op=depositfinish', $form->getAttribute('action'), $url);
        self::assertSame(1, $form->querySelectorAll('input[name="action_token"]')->length, $url);
        $buttons = $form->querySelectorAll('button');
        self::assertSame(['Deposit', 'Withdraw'], [trim((string)$buttons->item(0)?->textContent), trim((string)$buttons->item(1)?->textContent)], $url);
        self::assertSame('bank.php?op=withdrawfinish', $buttons->item(1)?->getAttribute('formaction'), $url);
        self::assertSame(0, $form->querySelectorAll('.rz-button-primary')->length, $url);
        $all = $document->querySelector('.rz-content form[action="bank.php?op=depositall"] button');
        self::assertNotNull($all, $url);
        self::assertTrue($all->hasAttribute('data-rz-once'), $url);
        self::assertStringContainsString('Deposit It All', (string)$all->textContent, $url);
    }

    /** Every control a player fills in, in the page's content, has a <label for> or sits inside its <label>. */
    private function assertLabelled(\Dom\HTMLDocument $document, string $url): void
    {
        $controls = 0;
        foreach ($document->querySelectorAll('.rz-content input, .rz-content select, .rz-content textarea') as $control) {
            $type = strtolower((string)$control->getAttribute('type'));
            if ($control->tagName === 'INPUT' && in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) { continue; }
            $controls++;
            $id = (string)$control->getAttribute('id');
            $bound = $control->closest('label') !== null
                || ($id !== '' && $document->querySelector('label[for="' . addcslashes($id, '"\\') . '"]') !== null);
            self::assertTrue($bound, $url . ': ' . $control->tagName . ' ' . $control->getAttribute('name'));
            if ($id !== '') {
                self::assertSame(1, $document->querySelectorAll('[id="' . addcslashes($id, '"\\') . '"]')->length, $url . ': id ' . $id);
            }
        }
        if (!in_array($url, ['inn.php?op=room&pay=1', 'healer.php?op=buy&pct=100', 'weapons.php', 'armor.php'], true)) {
            self::assertGreaterThan(0, $controls, $url);
        }
    }

    /** Preferences: its parts, one open, each a form of its own with one primary and its own name; no tabs, no inline handler or script. */
    private function assertParts(\Dom\HTMLDocument $document, string $page): void
    {
        $parts = $document->querySelectorAll('.rz-content details.rz-prefs-part');
        self::assertSame(['rz-prefs-about', 'rz-prefs-talk', 'rz-prefs-mail', 'rz-prefs-email', 'rz-prefs-password', 'rz-prefs-language', 'rz-prefs-delete'],
            array_map(static fn (\Dom\Element $part): string => (string)$part->getAttribute('id'), iterator_to_array($parts)));
        foreach ($parts as $part) {
            self::assertSame($part->getAttribute('id') === 'rz-prefs-about', $part->hasAttribute('open'));
            self::assertSame('SUMMARY', $part->firstElementChild?->tagName);
            if ($part->getAttribute('id') === 'rz-prefs-about') {
                // What a player says of themselves is edited on a page of its own (maintenance task 98): the part is the way there, and saves nothing.
                self::assertSame(0, $part->querySelectorAll('form, input, textarea, select, button')->length);
                self::assertSame(['bio.php?op=edit' => 'Edit Your Page'], array_column(array_map(static fn (\Dom\Element $link): array => [(string)$link->getAttribute('href'), trim($link->textContent)], iterator_to_array($part->querySelectorAll('a.button'))), 1, 0));
                continue;
            }
            self::assertSame(1, $part->querySelectorAll('form')->length);
            self::assertSame($part->getAttribute('id') === 'rz-prefs-delete' ? 0 : 1, $part->querySelectorAll('button.rz-button-primary')->length);
        }
        self::assertNull($document->querySelector('[role="tablist"]'));
        self::assertNull($document->querySelector('[name="showFormTabIndex"]'));
        $this->assertNoInline($document);
        // Maintenance task 21: the delete button asks nothing in the browser; the press asks on a page from the server.
        self::assertNotNull($document->querySelector('.rz-content button.rz-button-danger'));
        self::assertNull($document->querySelector('[data-rz-confirm]'));
    }

    /**
     * The account editor's sections (maintenance task 75): ten lines that open with no script, the first open, each control labelled, one
     * primary at the form's end, no tab and nothing the browser would stop a save for; no inline handler or script.
     */
    private function assertLines(\Dom\HTMLDocument $document, string $page): void
    {
        $form = $document->querySelector('.rz-content form[action^="user.php?op=save"]');
        self::assertNotNull($form);
        self::assertTrue($form->hasAttribute('novalidate'));
        $lines = $form->querySelectorAll('.rz-sfolds > details.rz-fold');
        self::assertSame(10, $lines->length);
        self::assertSame(1, $form->querySelectorAll('.rz-sfolds > details[open]')->length);
        self::assertTrue($lines->item(0)?->hasAttribute('open') ?? false);
        foreach ($lines as $line) {
            self::assertNotSame('', trim((string)$line->querySelector('summary > b')?->textContent));
            self::assertNotSame('', trim((string)$line->querySelector('summary > span')?->textContent));
        }
        self::assertNull($document->querySelector('.rz-content [role="tab"], .rz-content [role="tabpanel"], .rz-content table'));
        self::assertNull($form->querySelector('[required], [pattern], [min], [max]'));
        self::assertSame(1, $form->querySelectorAll('.rz-button-primary')->length);
        self::assertNotNull($form->querySelector('.rz-ssave:last-child > button.rz-button-primary[type="submit"]'));
        $this->assertLabelled($document, 'user.php?op=edit');
        $this->assertNoInline($document);
        self::assertSame(1, substr_count($page, '<script src="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/showform.js') . '" defer></script>'));
    }

    /** showform()'s sections: server-drawn tabs, one selected, each controlling its section; no inline handler or script. */
    private function assertTabs(\Dom\HTMLDocument $document, string $page): void
    {
        $list = $document->querySelector('[role="tablist"]');
        self::assertNotNull($list);
        self::assertTrue($list->hasAttribute('hidden'), 'The tab list waits for the script');
        $tabs = $list->querySelectorAll('[role="tab"]');
        self::assertGreaterThan(1, $tabs->length);
        self::assertSame($tabs->length, $document->querySelectorAll('[role="tabpanel"]')->length);
        $selected = 0;
        foreach ($tabs as $tab) {
            self::assertSame('BUTTON', $tab->tagName);
            self::assertSame('button', $tab->getAttribute('type'));
            $panel = $document->getElementById((string)$tab->getAttribute('aria-controls'));
            self::assertNotNull($panel);
            self::assertSame($tab->getAttribute('id'), $panel->getAttribute('aria-labelledby'));
            if ($tab->getAttribute('aria-selected') === 'true') {
                $selected++;
                self::assertFalse($tab->hasAttribute('tabindex'));
            } else {
                self::assertSame('false', $tab->getAttribute('aria-selected'));
                self::assertSame('-1', $tab->getAttribute('tabindex'));
            }
        }
        self::assertSame(1, $selected);
        // showFormTabIndex is the script's to add, as 1.1.2's script added it: the form's fields are unchanged.
        self::assertNull($document->querySelector('[name="showFormTabIndex"]'));
        // No inline event handler and no inline script in the content; the static script once.
        $this->assertNoInline($document);
        self::assertSame(1, substr_count($page, '<script src="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/showform.js') . '" defer></script>'));
        self::assertNull($document->querySelector('[data-rz-confirm]'));
    }

    private function assertNoInline(\Dom\HTMLDocument $document): void
    {
        $content = $document->querySelector('.rz-content');
        self::assertNotNull($content);
        foreach ($content->querySelectorAll('*') as $element) {
            foreach ($element->attributes as $attribute) {
                self::assertStringStartsNotWith('on', strtolower($attribute->name), $element->tagName);
            }
            if ($element->tagName === 'SCRIPT') {
                self::assertTrue($element->hasAttribute('src'), 'inline script in the content');
            }
        }
    }

    /** One GET as the player (or signed out), the account's allowed navs and clock set so the page is the one asked for. */
    private function visit(string $tree, string $work, string $url, ?array $session, int $player): string
    {
        if ($session !== null) {
            $this->php($tree, 'db_query("UPDATE accounts SET allowednavs=?, laston=?, lasthit=?, restorepage=? WHERE acctid=?", true, [serialize([' . var_export($url, true) . ' => true]),'
                . ' date("Y-m-d H:i:s"), date("Y-m-d H:i:s", time() + 60), "", ' . $player . ']);');
        }
        [$script, $query] = array_pad(explode('?', $url, 2), 2, '');
        return $this->render($tree, $work, $script, $session, $query);
    }

    /**
     * One GET of a page, rendered by the PHP CLI with output_buffering=0, as TemplateRenderTest::render().
     *
     * @param array{acctid: int, authversion: int}|null $session
     */
    private function render(string $tree, string $work, string $script, ?array $session, string $query = ''): string
    {
        parse_str($query, $get);
        $uri = '/' . $script . ($query === '' ? '' : '?' . $query);
        $signin = $session === null ? '' :
            "session_save_path(" . var_export($tree . '/.sessions', true) . "); session_start();\n" .
            "\$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$session['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$session['authversion']}, 'auth_privileges' => 0];\n";
        file_put_contents($work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            $signin .
            "require '$script';\n");
        [$code, $out, $err] = $this->process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . $tree . '/.sessions', $work . '/page.php'], $tree);
        self::assertSame(0, $code, $script . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $script);
        return $out;
    }

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private function php(string $tree, string $code, bool $assert = true): string
    {
        // Any PHP message ends the child with an error that names it, as the game's own handler does, and fails here with
        // both streams shown (maintenance task 22f: with CI's display_errors=1 a message is printed before the output).
        $preamble = 'set_error_handler(static function (int $s, string $m, string $f, int $l): never { throw new ErrorException($m, 0, $s, $f, $l); });'
            . ' require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = $this->process([PHP_BINARY, '-r', $preamble . ' ' . $code], $tree);
        if ($assert) { self::assertSame([0, ''], [$exit, $err], $err . $out); }
        return $exit === 0 && $err === '' ? $out : "exit $exit: $err$out";
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        self::assertIsResource($process);
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { $this->remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
