<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Configuration\LegacyConfig;
require_once __DIR__ . '/../../src/Ui/AssetUrl.php';

/**
 * The papers (mail, petition, MoTD; popups until maintenance task 70), the translator tool and the admin and superuser screens on real pages (Phase 5
 * task 11, docs/history/phase-5/PHASE5-TASK11-POPUPS-ADMIN-20261101.md).
 *
 * A staff account with every editor's flag reads its mail (unread, read and system mail), the MoTD with a poll, the
 * petition pages, and the Grotto and its editors. In the Resurrection template each page is checked for its new
 * components. Until Phase 5 task 15 every page was also rendered in a 1.1.2 skin (jade.htm, by its cookie) and compared
 * byte for byte with what 5dafec8 printed (tests/fixtures/popup-admin-old-skin.json); the skins are gone, and so are
 * that test and its fixture (docs/history/phase-5/PHASE5-TASK15-REMOVE-SKINS-20261105.md).
 *
 * Rendering is the other render tests': the PHP CLI over a symlinked tree, one PHP session kept across the pages. The
 * pages list what the whole database holds (players, petitions, comments, modules), so the class always works on its own
 * install: an empty database is installed here with scripts/install.php --modules=none; an install another test left
 * (the full suite's order) is set aside first (each table's definition and rows saved to a file, then dropped, since the
 * installer refuses a database that is not empty) and put back, unchanged, after.
 * The game clock is pinned (tests/unit/GameClock.php).
 */
final class PopupAdminRenderTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string PASSWORD = 'Synthetic popup render player password';
    /** Every editor's flag, without the debug output, the source viewer, the SQL console, the payment log or the
     * translator's (which puts a translate link before every string); the translator tool's page adds that one. */
    private const int STAFF = 80206847 & ~262144;
    private const int TRANSLATOR = 262144;
    private const string COPYRIGHT = 'Game Design and Code: Copyright &copy; 2002-2005, Eric Stevens & JT Traub, &copy; 2006-2007, Dragonprime Development Team';
    private const string ATTRIBUTION = '<p class="rz-attribution">Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>.'
        . ' A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.</p>';

    /** The papers and the one popup, by label: their URL ({unread}, {read}, {system} and {pen} are the fixture's ids). */
    private const array POPUPS = [
        'mail inbox' => 'mail.php',
        'mail read' => 'mail.php?op=read&id={unread}',
        'mail read system' => 'mail.php?op=read&id={system}',
        'mail address' => 'mail.php?op=address',
        'mail write' => 'mail.php?op=write&to=RzPen',
        'mail reply' => 'mail.php?op=write&replyto={read}',
        'petition' => 'petition.php',
        'petition faq' => 'petition.php?op=faq',
        'petition faq1' => 'petition.php?op=faq1',
        'petition faq2' => 'petition.php?op=faq2',
        'petition faq3' => 'petition.php?op=faq3',
        'petition primer' => 'petition.php?op=primer',
        'motd' => 'motd.php',
        'motd add' => 'motd.php?op=add',
        'motd add poll' => 'motd.php?op=addpoll',
        'translator' => 'translatortool.php?u=village&t=The+village+square+hustles+and+bustles.',
    ];

    /** The Grotto and the editors. */
    private const array ADMIN = [
        'grotto' => 'superuser.php',
        'configuration' => 'configuration.php',
        'creatures' => 'creatures.php',
        'creature edit' => 'creatures.php?op=edit&creatureid={creature}',
        'creature add' => 'creatures.php?op=add',
        'users' => 'user.php',
        'user edit' => 'user.php?op=edit&userid={pen}',
        'user ban' => 'user.php?op=setupban&userid={pen}',
        'mounts' => 'mounts.php',
        'mount add' => 'mounts.php?op=add',
        'companions' => 'companions.php',
        'companion add' => 'companions.php?op=add',
        'weapons' => 'weaponeditor.php?level=0',
        'armor' => 'armoreditor.php?level=0',
        'titles' => 'titleedit.php',
        'modules' => 'modules.php',
        'petitions' => 'viewpetition.php',
        'petition view' => 'viewpetition.php?op=view&id={petition}',
        'moderate' => 'moderate.php',
        'everything said' => 'moderate.php?op=said',
        'players\' pages' => 'moderate.php?op=pages',
        'moderation record' => 'moderate.php?op=audit',
        'donators' => 'donators.php',
        'referers' => 'referers.php',
        'gamelog' => 'gamelog.php',
        'untranslated' => 'untranslated.php',
        'badwords' => 'badword.php',
        'masters' => 'masters.php',
        'master edit' => 'masters.php?op=edit&id=1',
        'taunts' => 'taunt.php',
        'taunt edit' => 'taunt.php?op=edit&tauntid=1',
    ];

    private static string $tree = '';
    private static string $work = '';
    /** The file holding another test's install while this class runs ('' when none is set aside). */
    private static string $aside = '';
    /** Whether the database holds this class's install (or its start), to drop afterwards. */
    private static bool $owned = false;
    /** @var array<string, string> the fixture's ids */
    private static array $ids = [];
    /** @var array<string, mixed> the staff session */
    private static array $staff = [];

    public static function setUpBeforeClass(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { return; }
        $root = (string)realpath(self::ROOT);
        self::$work = sys_get_temp_dir() . '/resurrection-popup-render-' . bin2hex(random_bytes(6));
        self::$tree = self::$work . '/tree';
        mkdir(self::$tree . '/.sessions', 0700, true);
        foreach (scandir($root) ?: [] as $entry) {
            if (in_array($entry, ['.', '..', '.git', 'dbconnect.php'], true)) { continue; }
            symlink($root . '/' . $entry, self::$tree . '/' . $entry);
        }
        file_put_contents(self::$tree . '/dbconnect.php', LegacyConfig::render(['DB_HOST' => $host,
            'DB_USER' => (string)getenv('RESURRECTION_TEST_DB_USER'), 'DB_PASS' => (string)getenv('RESURRECTION_TEST_DB_PASSWORD'),
            'DB_NAME' => 'resurrection_test', 'DB_PREFIX' => '', 'DB_USEDATACACHE' => 0, 'DB_DATACACHEPATH' => '']));
        chmod(self::$tree . '/dbconnect.php', 0600);
        $state = self::php('echo resurrection_install_state();');
        if ($state === 'installed') {
            self::setAside(self::$work . '/aside.json');
            $state = self::php('echo resurrection_install_state();');
        }
        try {
            if ($state !== 'empty') {
                throw new \RuntimeException('The disposable test database must be empty or installed, not ' . $state);
            }
            self::$owned = true;
            [$code, $out, $err] = self::process([PHP_BINARY, 'scripts/install.php', '--modules=none', self::$tree . '/dbconnect.php'], $root,
                ['RESURRECTION_ADMIN_LOGIN' => 'PopupRenderAdmin', 'RESURRECTION_ADMIN_PASSWORD' => 'Synthetic popup render admin password'] + getenv());
            if ($code !== 0) { throw new \RuntimeException('Install failed: ' . $err . $out); }
            foreach (GameClock::settings() as $name => $value) { self::php('savesetting(' . var_export($name, true) . ', ' . var_export($value, true) . ');'); }
            self::fixture();
        } catch (\Throwable $e) {
            self::restore();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree === '') { return; }
        try {
            self::restore();
        } finally {
            self::remove(self::$work);
            self::$tree = '';
        }
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) { self::markTestSkipped('Requires disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
    }

    /**
     * Every popup and admin page in the Resurrection template: the frame's head, the copyright line and the attribution
     * line once each, after it; no page-wide italics or bold left open (each tag the content opens, it closes).
     */
    public function testEveryPageRendersInTheResurrectionFrame(): void
    {
        foreach (self::POPUPS + self::ADMIN as $label => $url) {
            $page = $this->page($url);
            self::assertStringStartsWith("<!DOCTYPE html>\n<html lang=\"en\">", $page, $label);
            self::assertStringContainsString('<link rel="stylesheet" href="' . \Resurrection\Ui\AssetUrl::versioned('assets/ui/resurrection.css') . '">', $page, $label);
            self::assertSame(1, substr_count($page, self::COPYRIGHT), $label);
            self::assertSame(1, substr_count($page, self::ATTRIBUTION), $label);
            self::assertGreaterThan(strpos($page, self::COPYRIGHT), strpos($page, self::ATTRIBUTION), $label);
            $document = $this->document($page);
            self::assertNotNull($document->querySelector('.rz-footer-credits'), $label);
            // The translator's page was the game's last window until maintenance task 82b.
            self::assertNull($document->querySelector('body.rz-popup'), $label . ': none is a window');
            self::assertNotNull($document->querySelector('main .rz-content'), $label);
            self::assertNull($document->querySelector('i .rz-footer-credits, b .rz-footer-credits, em .rz-footer-credits'), $label . ': the footer is not inside an open tag');
        }
    }

    /**
     * The mail (maintenance task 70; tests/tooling/test_papers_http.py plays it): no tabs; the letters as a list, unread first,
     * each one link with its picture, its subject, who and when, and New while unread; Write a Letter the one primary; the
     * settings' line plain; no italics anywhere in the page. A letter: its subject the title, who and when, its body, then
     * Reply (the one primary action, on a player's letter), Delete, Mark Unread and Report, and the letters beside it. The
     * letters to delete are picked on a page of their own, each box in its label.
     */
    public function testMail(): void
    {
        $ids = self::$ids;
        $inbox = $this->document($this->page('mail.php'));
        self::assertNull($inbox->querySelector('[role="tablist"], [role="tab"]'));
        self::assertSame('Your Mail', trim((string)$inbox->querySelector('h1.rz-title')?->textContent));
        self::assertSame('Ye Olde Poste Office', $inbox->title);
        $letters = $inbox->querySelectorAll('.rz-content ul.rz-letters > li > a.rz-letter');
        self::assertSame(3, $letters->length);
        self::assertSame(3, $inbox->querySelectorAll('.rz-content ul.rz-letters > li')->length);
        $order = [];
        foreach ($letters as $letter) {
            self::assertSame(1, preg_match('/\Amail\.php\?op=read&id=(\d+)\z/', (string)$letter->getAttribute('href'), $found));
            $order[] = $id = $found[1];
            $unread = $id !== $ids['read'];
            self::assertSame($unread, str_contains((string)$letter->getAttribute('class'), 'rz-letter-new'), "letter $id");
            $mark = $letter->querySelector('.rz-letter-mark');
            self::assertSame($unread ? 'New' : null, $mark === null ? null : trim((string)$mark->textContent), "letter $id: New only while unread");
            // The game's star, and the empty frame of a player without a portrait: neither says anything of its own.
            self::assertNotNull($letter->querySelector($id === $ids['system'] ? 'img[alt=""]' : '.rz-who-none[aria-hidden="true"]'), "letter $id: its picture");
            self::assertNotNull($letter->querySelector('.rz-letter-text > b'));
            self::assertMatchesRegularExpression('/\A2026-1[01]-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d\z/', (string)$letter->querySelector('small time')?->getAttribute('datetime'));
        }
        self::assertSame([$ids['unread'], $ids['system'], $ids['read']], $order, 'unread first, then newest first');
        self::assertSame('Meet me at the inn', trim((string)$letters->item(0)?->querySelector('b')?->textContent));
        self::assertStringStartsWith('The game ·', trim((string)$letters->item(1)?->querySelector('small')?->textContent));
        self::assertStringStartsWith('assets/icons/experience.svg?v=', (string)$letters->item(1)?->querySelector('img')?->getAttribute('src'));
        self::assertStringContainsString('RzPen', (string)$letters->item(2)?->querySelector('small')?->textContent);
        $primary = $inbox->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(['Write a Letter', 'mail.php?op=address'], [trim((string)$primary->item(0)?->textContent), $primary->item(0)?->getAttribute('href')]);
        self::assertSame(1, $primary->length);
        self::assertSame("Letters are deleted after 14 days. With 50 unread, players can't send you more.", trim((string)$inbox->querySelector('.rz-content p.rz-hint')?->textContent));
        $this->assertNoItalics($inbox, 'mail inbox');
        $html = $inbox->saveHtml();
        foreach (['newscroll.GIF', 'oldscroll.GIF', 'onClick', 'onclick', 'type="checkbox"'] as $gone) { self::assertStringNotContainsString($gone, $html, 'mail inbox'); }

        // The letters to delete: the same rows, each a box and its label; Check All only where the page's script shows it.
        self::assertSame('Pick Letters to Delete', trim((string)$inbox->querySelector('a[href="mail.php?op=pick"]')?->textContent));
        $pick = $this->document($this->page('mail.php?op=pick'));
        $form = $pick->querySelector('form[action="mail.php?op=process"]');
        self::assertNotNull($form?->querySelector('input[name="csrf_token"]'));
        $picked = [];
        foreach ($form->querySelectorAll('ul.rz-letters > li > label.rz-letter > input[type="checkbox"][name="msg[]"]') as $box) { $picked[] = (string)$box->getAttribute('value'); }
        self::assertSame($order, $picked);
        self::assertSame('Check All', trim((string)$form->querySelector('div[hidden][data-rz-scripted] > button[type="button"][data-rz-checkall="msg[]"]')?->textContent));
        self::assertSame('Delete the Picked Letters', trim((string)$form->querySelector('button[type="submit"].rz-button-danger')?->textContent));
        self::assertNull($pick->querySelector('.rz-content .rz-button-primary'), 'picking has no primary action');
        self::assertNotNull($pick->querySelector('script[src^="assets/ui/showform.js?v="]'));
        $this->assertLabelled($pick, 'mail pick');
        $this->assertNoItalics($pick, 'mail pick');

        // A player's unread letter.
        $read = $this->document($this->page('mail.php?op=read&id={unread}'));
        self::assertSame('Meet me at the inn', trim((string)$read->querySelector('h1.rz-title')?->textContent));
        self::assertNull($read->querySelector('.rz-content h2'), 'no heading says it again');
        self::assertStringContainsString('RzPen', (string)$read->querySelector('.rz-from b')?->textContent);
        self::assertStringStartsWith('2026-10-31T18:40:00', (string)$read->querySelector('.rz-from time')?->getAttribute('datetime'));
        $body = $read->querySelector('.rz-mail-body');
        self::assertNotNull($body);
        self::assertStringContainsString('The bard plays tonight.', (string)$body->textContent);
        self::assertStringContainsString('Save me a seat by the fire.', (string)$body->textContent);
        self::assertNotNull($body->querySelector('br'));
        $primary = $read->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length, 'Reply is the one primary action');
        self::assertSame('Reply', trim((string)$primary->item(0)?->textContent));
        self::assertSame('mail.php?op=write&replyto=' . $ids['unread'], $primary->item(0)?->getAttribute('href'));
        foreach (['del' => 'Delete', 'unread' => 'Mark Unread'] as $op => $label) {
            $form = $read->querySelector('.rz-letteracts form[action="mail.php?op=' . $op . '"]');
            self::assertNotNull($form, $label);
            self::assertSame($ids['unread'], $form->querySelector('input[name="id"]')?->getAttribute('value'));
            self::assertNotNull($form->querySelector('input[name="csrf_token"]'));
            self::assertSame($label, trim((string)$form->querySelector('button[type="submit"]')?->textContent));
        }
        // Its number alone since maintenance task 71: until then the address held the whole letter.
        $report = $read->querySelector('.rz-letteracts a[href="petition.php?letter=' . $ids['unread'] . '"]');
        self::assertNotNull($report);
        self::assertSame('Report', trim((string)$report->textContent));
        self::assertSame('Older Letter', trim((string)$read->querySelector('.rz-also a[href="mail.php?op=read&id=' . $ids['read'] . '"]')?->textContent));
        self::assertSame('Newer Letter', trim((string)$read->querySelector('.rz-also a[href="mail.php?op=read&id=' . $ids['system'] . '"]')?->textContent));
        $this->assertNoItalics($read, 'mail read');
        self::assertStringNotContainsString('scroll.GIF', $read->saveHtml());
        self::assertSame('1', self::php('echo db_query("SELECT seen FROM mail WHERE messageid=?", true, [' . (int)$ids['unread'] . '])[0]["seen"];'), 'reading marks the letter read');

        // The game's own letter: no Reply and no Report; the last letter has no Newer.
        $system = $this->document($this->page('mail.php?op=read&id={system}'));
        self::assertNull($system->querySelector('.rz-content .rz-button-primary'));
        self::assertNull($system->querySelector('.rz-content a[href^="mail.php?op=write"]'));
        self::assertNull($system->querySelector('.rz-content a[href^="petition.php"]'));
        self::assertSame('The game', trim((string)$system->querySelector('.rz-from b')?->textContent));
        self::assertSame('The clan has accepted you.', trim((string)$system->querySelector('.rz-mail-body')?->textContent));
        self::assertSame(['Older Letter'], array_map(static fn (\Dom\Element $link): string => trim((string)$link->textContent), iterator_to_array($system->querySelectorAll('.rz-also a'))));
        self::assertStringNotContainsString('aria-disabled', $system->saveHtml(), 'nothing is shown greyed');
        $this->assertNoItalics($system, 'mail read system');

        // Writing: every field labelled, Search and then Send the one primary action.
        foreach (['mail address' => 'mail.php?op=address', 'mail write' => 'mail.php?op=write&to=RzPen', 'mail reply' => 'mail.php?op=write&replyto={read}'] as $label => $url) {
            $page = $this->document($this->page($url));
            $this->assertLabelled($page, $label);
            $this->assertNoItalics($page, $label);
            $primary = $page->querySelectorAll('.rz-content .rz-button-primary');
            self::assertSame(1, $primary->length, $label);
            self::assertSame($label === 'mail address' ? 'Search' : 'Send', trim((string)$primary->item(0)?->textContent));
            self::assertSame($label === 'mail reply', $page->querySelector('.rz-content form + details.rz-answering > summary') !== null, $label);
        }
        $write = $this->document($this->page('mail.php?op=write&to=RzPen'));
        self::assertSame('Subject', trim((string)$write->querySelector('label[for="subject"]')?->textContent));
        self::assertSame('Letter', trim((string)$write->querySelector('label[for="inputbody"]')?->textContent));
    }

    /**
     * The petition (a labelled form, Send to the Staff the primary action), its FAQ pages, the Message of the Day (title, author
     * and date, body; the poll as a labelled form with Vote primary and bars, not rule.gif; reading it clears the unread mark as 1.1.2
     * did) and the translator's One Text (staff only, labelled, Save primary).
     */
    public function testPetitionMotdAndTranslator(): void
    {
        $petition = $this->document($this->page('petition.php'));
        $this->assertLabelled($petition, 'petition');
        $primary = $petition->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length);
        self::assertSame('Send to the Staff', trim((string)$primary->item(0)?->textContent));
        self::assertSame('petition.php?op=submit', $primary->item(0)?->closest('form')?->getAttribute('action'));
        foreach (['petition faq' => 'petition.php?op=faq', 'petition faq1' => 'petition.php?op=faq1', 'petition faq2' => 'petition.php?op=faq2',
                  'petition faq3' => 'petition.php?op=faq3', 'petition primer' => 'petition.php?op=primer'] as $label => $url) {
            $page = $this->document($this->page($url));
            self::assertGreaterThan(200, strlen(trim((string)$page->querySelector('.rz-content')?->textContent)), $label);
            self::assertNull($page->querySelector('.rz-content .rz-button-primary'), $label);
        }

        $motd = $this->document($this->page('motd.php'));
        $items = [];
        $inWords = static fn (string $date): string => date(date('Y', (int)strtotime($date)) === date('Y') ? 'F j' : 'F j, Y', (int)strtotime($date));
        foreach ($motd->querySelectorAll('.rz-content article.rz-motd') as $article) {
            $items[preg_replace('/\s+/', ' ', trim((string)$article->querySelector('h2.rz-motd-title')?->textContent))] = $article;
        }
        foreach (['Popup render fixture: the bridge is open' => ['2026-10-29 10:00:00', 'Travellers may pass at no charge.'],
                  'Popup render fixture: harvest fair' => ['2026-10-30 12:00:00', 'The harvest fair opens in the village square at noon.']] as $title => [$date, $text]) {
            self::assertArrayHasKey($title, $items);
            $article = $items[$title];
            // In words since maintenance task 71, with the exact time beside them for a program.
            self::assertSame($inWords($date), trim((string)$article->querySelector('.rz-motd-meta time.rz-motd-date')?->textContent), $title);
            self::assertStringStartsWith(str_replace(' ', 'T', $date), (string)$article->querySelector('.rz-motd-date')?->getAttribute('datetime'), $title);
            self::assertStringContainsString('RzStaff', (string)$article->querySelector('.rz-motd-meta .rz-motd-author')?->textContent, $title);
            self::assertStringContainsString($text, (string)$article->querySelector('.rz-motd-body')?->textContent, $title);
            self::assertNotNull($article->querySelector('.rz-motd-admin a.button[href^="motd.php?op=add&id="]'), $title);
            // Maintenance task 20: Delete asks on a page from the server (lib/motd.php), not in the browser.
            self::assertNotNull($article->querySelector('.rz-motd-admin form[action^="motd.php?op=del&id="] > button'), $title);
            self::assertNull($article->querySelector('[data-rz-confirm]'), $title);
        }
        self::assertNotNull($items['Popup render fixture: the bridge is open']->querySelector('.rz-motd-body br'), 'the body keeps its line breaks');
        self::assertArrayHasKey('Popup render fixture: the caravan', $items);
        $poll = $items['Popup render fixture: the caravan'];
        self::assertSame($inWords('2026-10-31 08:00:00'), trim((string)$poll->querySelector('.rz-motd-date')?->textContent));
        self::assertSame('Which road should the caravan take?', trim((string)$poll->querySelector('fieldset.rz-poll > legend.rz-poll-question')?->textContent));
        // Each row is its answer's label, whole, with the votes in words and a bar as long as its share of all of them.
        $options = $poll->querySelectorAll('fieldset.rz-poll > label.rz-poll-row');
        self::assertSame(2, $options->length);
        foreach ([['The river road', '0 votes', '0'], ['The mountain pass', '1 vote', '100']] as $n => [$text, $count, $bar]) {
            $option = $options->item($n);
            self::assertNotNull($option);
            $radio = $option->querySelector('input[type="radio"][name="choice"]');
            self::assertSame((string)$n, $radio?->getAttribute('value'));
            self::assertSame($count, trim((string)$option->querySelector('.rz-poll-votes')?->textContent));
            self::assertSame($text, trim((string)$option->querySelector('.rz-poll-text')?->textContent));
            self::assertNotNull($option->querySelector('.rz-need[aria-hidden="true"] > .rz-need-fill.rz-fill-' . $bar), $text);
        }
        $vote = $poll->querySelectorAll('.rz-button-primary');
        self::assertSame(1, $vote->length);
        self::assertSame('Vote', trim((string)$vote->item(0)?->textContent));
        self::assertSame('Vote: Popup render fixture: the caravan', $vote->item(0)?->getAttribute('aria-label'));
        self::assertSame('motd.php?op=vote', $vote->item(0)?->closest('form')?->getAttribute('action'));
        self::assertStringNotContainsString('rule.gif', $motd->saveHtml());
        $this->assertLabelled($motd, 'motd');
        $this->assertNoItalics($motd, 'motd');
        self::assertSame(self::php('echo db_query("SELECT MAX(motddate) AS d FROM motd")[0]["d"];'),
            self::php('echo db_query("SELECT lastmotd FROM accounts WHERE acctid=?", true, [' . (int)self::$ids['staff'] . '])[0]["lastmotd"];'),
            'reading the MoTD clears its unread mark');
        foreach (['motd add' => 'motd.php?op=add', 'motd add poll' => 'motd.php?op=addpoll'] as $label => $url) {
            $this->assertLabelled($this->document($this->page($url)), $label);
        }

        $translator = $this->document($this->page(self::POPUPS['translator']));
        $this->assertLabelled($translator, 'translator');
        $primary = $translator->querySelectorAll('.rz-content .rz-button-primary');
        self::assertSame(1, $primary->length);
        // Maintenance task 82b: a paper, whose one box is the translation; the part and the text in English are shown.
        self::assertSame('Save', trim((string)$primary->item(0)?->textContent));
        self::assertSame('One Text', trim((string)$translator->querySelector('h1.rz-title')?->textContent));
        self::assertStringStartsWith('badnav.php', (string)$translator->querySelector('a.rz-wayout')?->getAttribute('href'));
        self::assertSame('Your translation', trim((string)$translator->querySelector('label[for="text-trans"]:not(.rz-sr)')?->textContent));
        self::assertSame(1, $translator->querySelectorAll('.rz-content :is(input:not([type="hidden"]), textarea, select)')->length);
        self::assertSame(['Part of the game' => 'village', 'In English' => 'The village square hustles and bustles.'],
            array_combine(...array_map(fn (string $of): array => array_map(static fn ($part): string => trim((string)$part->textContent), iterator_to_array($translator->querySelectorAll('.rz-stext ' . $of), false)), ['.rz-sfield-name > b', '.rz-stored-value'])));
    }

    /**
     * The Grotto and the editors: every control labelled; the staff's petition counts as badges, each status's count as
     * the database holds it, Unhandled the one --accent badge, in the header of a game page (since Maintenance task 13 a
     * staff page is in the staff shell, whose Petitions entry says how many wait in words: "Petitions, 3 waiting"); the
     * settings a page for each of ten groups; the
     * creature list a table in the content's scroll box; the moderation page the commentary list with each comment's
     * checkbox labelled and its Ban link kept.
     */
    public function testAdminScreens(): void
    {
        foreach (self::ADMIN as $label => $url) {
            $this->assertLabelled($this->document($this->page($url)), $label);
        }

        // Maintenance task 13: the Grotto (Staff home) is in the staff shell, with no badges; its Petitions entry says how many
        // petitions wait, in words. The badges stay in the header of the game's pages, as a staff member sees the village.
        $grotto = $this->document($this->page('superuser.php'));
        self::assertNull($grotto->querySelector('.rz-petitioncount'));
        self::assertNull($grotto->querySelector('.rz-petition-badges'));
        $waiting = $grotto->querySelectorAll('nav.rz-staffnav a[href^="viewpetition.php"] .rz-navlabel');
        self::assertSame(1, $waiting->length);
        self::assertSame('Petitions, 3 waiting', trim((string)$waiting->item(0)?->textContent));
        $village = $this->document($this->page('village.php'));
        $counts = json_decode(self::php('$c = array_fill(0, 8, 0); foreach (db_query("SELECT status, COUNT(*) AS c FROM petitions GROUP BY status") as $r) $c[(int)$r["status"]] = (int)$r["c"]; echo json_encode($c);'), true);
        // Maintenance task 15: each count shows its status's name in words, in the petition list's order (until then the
        // name was for screen readers only, and the screen showed eight bare numbers).
        $names = [5 => 'Top Level', 4 => 'Escalated', 0 => 'New', 1 => 'Being Worked On', 6 => 'Bug or Suggestion', 7 => 'Awaiting Points', 3 => 'Informational', 2 => 'Closed'];
        $badges = $village->querySelectorAll('.rz-petitioncount .rz-petition-badges .rz-badge.rz-petition-badge');
        self::assertSame(8, $badges->length);
        $n = 0;
        foreach ($names as $status => $name) {
            $badge = $badges->item($n++);
            self::assertNotNull($badge);
            self::assertSame($name . ' ' . $counts[$status], trim((string)$badge->textContent));
            self::assertSame($name, $badge->querySelector('.rz-petition-badge-name')?->textContent);
            self::assertNull($badge->querySelector('.rz-sr'));
            self::assertFalse($badge->hasAttribute('title'), $name);  // the name is on the screen, so no tooltip repeats it
            self::assertSame($status === 0, str_contains((string)$badge->getAttribute('class'), 'rz-petition-unhandled'), $name);
        }
        // The fixture's petitions, by status: on this class's own install, they are all there are.
        self::assertSame([0 => 3, 1 => 1, 2 => 2, 3 => 1, 4 => 1, 5 => 1, 6 => 0, 7 => 1], $counts);
        self::assertSame('user.php', $village->querySelector('.rz-petitioncount a.rz-staff-link')?->getAttribute('href'));
        self::assertNotNull($village->querySelector('.rz-petitioncount a.rz-staff-link[href="viewpetition.php"]'));

        // Maintenance task 78: Settings is a row for each of the ten groups, each the way to a page of its own, whose title is the row's name.
        $rows = $this->document($this->page('configuration.php'))->querySelectorAll('.rz-content ul.rz-topics > li > a');
        self::assertSame(10, $rows->length);
        self::assertSame('Server and Mail', trim((string)$rows->item(0)?->querySelector('b')?->textContent));
        $whole = '';
        foreach ($rows as $row) {
            $page = $this->document($this->page((string)$row->getAttribute('href')));
            self::assertSame(trim((string)$row->querySelector('b')?->textContent), trim((string)$page->querySelector('h1')?->textContent));
            self::assertSame('Save', trim((string)$page->querySelector('.rz-content form .rz-ssave > .rz-button-primary')?->textContent), 'one save, gold');
            $this->assertLabelled($page, (string)$row->getAttribute('href'));
            $whole .= $page->saveHtml($page->querySelector('.rz-content'));
        }
        $configuration = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body><div class="rz-content">' . $whole . '</div></body></html>', LIBXML_NOERROR);
        self::assertNull($configuration->querySelector('[role="tablist"]'));
        self::assertNull($configuration->querySelector('input[name="showFormTabIndex"]'));
        // Phase 6 task 18: the settings nothing reads are gone (N11), and so, since Maintenance task 11, are dictionary
        // and defaultsuperuser; beta, betaperplayer and charset leave the form (their rows stay, as code reads them). The
        // three sign-in limits are number fields inside their bounds (F4).
        foreach (['newdaycron', 'show_notices', 'notify_on_warn', 'notify_on_error', 'notify_address', 'notify_every', 'dictionary', 'defaultsuperuser'] as $name) {
            self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        }
        foreach (['beta', 'betaperplayer', 'charset'] as $name) self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        // Maintenance task 12: permacollect and tl_maxallowed leave the form with the line that showed collecttexts.
        foreach (['permacollect', 'tl_maxallowed', 'collecttexts'] as $name) self::assertNull($configuration->querySelector('[name="' . $name . '"]'), $name);
        self::assertStringNotContainsString('Collecting untranslated texts now', (string)$configuration->querySelector('.rz-content')?->textContent);
        self::assertStringNotContainsString('pavilion.php', (string)$configuration->querySelector('.rz-content')?->textContent);
        self::assertStringNotContainsString('Error Notification', (string)$configuration->querySelector('.rz-content')?->textContent);
        // Maintenance task 4: the limits on sign-ups, comments and player mail are number fields inside their bounds too;
        // Maintenance task 12: player mail's size and inbox limits and its age.
        foreach (['signin_fail_pair' => ['3', '100', '5'], 'signin_fail_address' => ['5', '1000', '20'], 'signin_fail_account' => ['20', '1000', '50'],
                     'signup_hourly' => ['1', '100', '5'], 'comment_post_limit' => ['1', '100', '6'], 'comment_post_window' => ['10', '3600', '60'],
                     'mail_send_limit' => ['1', '100', '10'], 'mail_send_window' => ['60', '86400', '600'],
                     'mailsizelimit' => ['1', '65535', '1024'], 'inboxlimit' => ['1', '10000', '50'], 'oldmail' => ['1', '3650', '14']] as $name => [$min, $max, $value]) {
            $field = $configuration->querySelector('input[name="' . $name . '"]');
            self::assertNotNull($field, $name);
            // Maintenance task 78: a plain box, whose help says the range and which sends back whatever was typed (before: a number field with its ends).
            self::assertSame(['text', 'numeric', $value], [$field->getAttribute('type'), $field->getAttribute('inputmode'), $field->getAttribute('value')], $name);
            self::assertStringStartsWith('From ' . $min . ' to ' . $max . ' ', trim((string)$configuration->getElementById('rz-set-' . $name . '-help')?->textContent), $name);
        }
        // Maintenance task 12: the village's and the inn's names hold no more than a stored location's 25 characters.
        foreach (['villagename', 'innname'] as $name) self::assertSame('25', $configuration->querySelector('input[name="' . $name . '"]')?->getAttribute('maxlength'), $name);
        self::assertSame(10, $configuration->querySelectorAll('script[src^="assets/ui/showform.js?v="]')->length);

        $creatures = $this->document($this->page('creatures.php'));
        // Maintenance task 80: the creatures are the staff's rows, each the way in to its page, with "Edit" beside it and "Copy" and "Delete" under
        // "More", each a 44 x 44 tap target (Phase 6 task 18's fix, N3, kept; test_ui_forms checks the rules); the Delete asks first, since
        // maintenance task 20 on a page from the server, not in the browser.
        $rows = $creatures->querySelector('.rz-content ul.rz-srows');
        self::assertNotNull($rows);
        self::assertNull($creatures->querySelector('.rz-content table'));
        self::assertNotNull($rows->querySelector('li.rz-srow-in > a.rz-srow-text[href^="creatures.php?op=edit&creatureid="]'));
        self::assertNotNull($rows->querySelector('.rz-srow-acts > a.button[href^="creatures.php?op=edit&creatureid="]'));
        self::assertNotNull($rows->querySelector('details.rz-smore > div > a.button[href^="creatures.php?op=add&from="]'));
        self::assertNotNull($rows->querySelector('details.rz-smore > div > form[action^="creatures.php?op=del&creatureid="] > button.rz-button-danger'));
        self::assertNull($rows->querySelector('[data-rz-confirm]'));
        // Maintenance task 82: the titles are the same rows (before: maintenance task 16's table), each named by its words, with "Edit" beside it and
        // "Delete" under "More"; the question about the delete comes from the server.
        $titles = $this->document($this->page('titleedit.php'));
        $rows = $titles->querySelector('.rz-content ul.rz-srows');
        self::assertNotNull($rows);
        self::assertNull($titles->querySelector('.rz-content table'));
        self::assertNotNull($rows->querySelector('li.rz-srow-in > a.rz-srow-text[href^="titleedit.php?op=edit&id="]'));
        self::assertNotNull($rows->querySelector('.rz-srow-acts > a.button[href^="titleedit.php?op=edit&id="]'));
        self::assertNotNull($rows->querySelector('details.rz-smore > div > form[action^="titleedit.php?op=delete&id="] > button.rz-button-danger'));
        self::assertNull($titles->querySelector('[data-rz-confirm]'));
        $edit = $this->document($this->page('creatures.php?op=edit&creatureid={creature}'));
        // A box to a line, each named by its label and told by its help, and the browser checks nothing (maintenance task 80; before: showform()'s table).
        $form = $edit->querySelector('.rz-content form.rz-seditor[action^="creatures.php?op=save&"][novalidate]');
        self::assertNotNull($form);
        self::assertSame(['creaturename', 'creatureweapon', 'creaturelevel', 'lives', 'creaturelose', 'creaturewin'],
            array_map(static fn (\Dom\Element $box): string => (string)$box->getAttribute('name'), iterator_to_array($form->querySelectorAll('.rz-sfield :is(input, select, textarea)'))));
        foreach ($form->querySelectorAll('.rz-sfield :is(input, select, textarea)') as $box) self::assertNotNull($form->querySelector('label[for="' . $box->getAttribute('id') . '"]'), (string)$box->getAttribute('name'));

        $moderate = $this->document($this->page('moderate.php?op=said'));
        $comments = [];
        foreach ($moderate->querySelectorAll('.rz-content ul.rz-comments > li.rz-comment') as $item) {
            if (str_ends_with(trim((string)$item->querySelector('.rz-comment-section')?->textContent), 'rzrender')) { $comments[] = $item; }
        }
        self::assertCount(3, $comments);
        foreach ($comments as $item) {
            // Maintenance task 36: each a row, its section in the head line and its controls at its end. Maintenance task 76: the whole
            // row is its box's label, and the box says whose line it ticks.
            $label = $item->firstElementChild;
            self::assertSame(['LABEL', 1], [$label?->tagName, $item->childElementCount]);
            self::assertSame('rzrender', trim((string)$label->querySelector('.rz-comment-body > .rz-comment-head > .rz-comment-section')?->textContent));
            self::assertSame('rz-comment-mod', $label->lastElementChild?->getAttribute('class'));
            $box = $label->querySelector('.rz-comment-mod > input[type="checkbox"][name^="comment["]');
            self::assertNotNull($box);
            self::assertSame($box->getAttribute('id'), $label->getAttribute('for'));
            $name = $label->querySelector('.rz-comment-name');
            self::assertStringStartsWith($name === null ? 'The game: ' : trim((string)$name->textContent) . ': ', (string)$box->getAttribute('aria-label'));
            self::assertNotNull($item->querySelector('.rz-comment-mod > a[href^="user.php?op=setupban&userid="]'));
        }
        self::assertNull($moderate->querySelector('.rz-pagenav'));
        self::assertNotNull($moderate->querySelector('.rz-content form.rz-sfind[action="moderate.php?op=said"][method="POST"] select[name="area"]'));
        self::assertNotNull($moderate->querySelector('label[for="rz-why"]'));
    }

    // The fixture.

    /** The staff account and a pen pal, three letters, two MoTD items and a poll, petitions in each status, comments. */
    private static function fixture(): void
    {
        // Fixed ids, so the pages print the same ids every run.
        $make = function (string $login, int $superuser, int $acctid): int {
            $now = date('Y-m-d H:i:s');
            return (int)self::php('require_once "lib/accounts.php"; $id = resurrection_create_account(' . var_export($login, true) . ', ' . var_export(self::PASSWORD, true) . ');'
                . ' db_query("UPDATE accounts SET acctid=? WHERE acctid=?", true, [' . $acctid . ', $id]); db_query("UPDATE accounts_output SET acctid=? WHERE acctid=?", true, [' . $acctid . ', $id]);'
                . ' db_query("UPDATE accounts SET loggedin=1, laston=?, lasthit=?, superuser=?, lastmotd=?, regdate=?, lastip=?, uniqueid=? WHERE acctid=?", true, [' . var_export($now, true) . ', ' . var_export(date('Y-m-d H:i:s', time() + 60), true) . ', ' . $superuser . ', "2026-10-31 09:00:00", "2026-10-01 12:00:00", "127.0.0.1", "rzrender' . $acctid . '", ' . $acctid . ']); echo ' . $acctid . ';');
        };
        $staff = $make('RzStaff', self::STAFF, 910001);
        $pen = $make('RzPen', 0, 910002);
        $ids = ['staff' => (string)$staff, 'pen' => (string)$pen];
        $mail = function (int $id, int|string $from, string $subject, string $body, string $sent, int $seen) use ($staff): string {
            return self::php('db_query("INSERT INTO mail (messageid, msgfrom, msgto, subject, body, sent, seen) VALUES (?, ?, ?, ?, ?, ?, ?)", true, [' . $id . ', ' . var_export((string)$from, true) . ', ' . $staff . ', '
                . var_export($subject, true) . ', ' . var_export($body, true) . ', ' . var_export($sent, true) . ', ' . $seen . ']); echo ' . $id . ';');
        };
        $ids['read'] = $mail(920001, $pen, 'Supplies for the road', "Bring rope and two torches.\nWe leave at dawn.", '2026-10-30 08:15:00', 1);
        $ids['unread'] = $mail(920002, $pen, 'Meet me at the inn', "The bard plays tonight.\nSave me a seat by the fire.", '2026-10-31 18:40:00', 0);
        $ids['system'] = $mail(920003, 0, 'Your Clan Application', 'The clan has accepted you.', '2026-10-31 07:05:00', 0);
        $poll = self::php('require_once "src/Security/MotdPoll.php"; echo \Resurrection\Security\MotdPoll::encode(["body" => "Which road should the caravan take?", "opt" => ["The river road", "The mountain pass", "", ""]]);');
        foreach ([['Popup render fixture: the bridge is open', "The bridge over the river is open again.\nTravellers may pass at no charge.", '2026-10-29 10:00:00', 0, ''],
                  ['Popup render fixture: harvest fair', 'The harvest fair opens in the village square at noon.', '2026-10-30 12:00:00', 0, ''],
                  ['Popup render fixture: the caravan', $poll, '2026-10-31 08:00:00', 1, '']] as $n => [$title, $body, $date, $type]) {
            $ids['motd' . $n] = self::php('db_query("INSERT INTO motd (motditem, motdtitle, motdbody, motddate, motdtype, motdauthor) VALUES (?, ?, ?, ?, ?, ?)", true, [' . (930001 + $n) . ', ' . var_export($title, true) . ', ' . var_export($body, true) . ', ' . var_export($date, true) . ', ' . $type . ', ' . $staff . ']); echo ' . (930001 + $n) . ';');
        }
        self::php('db_query("INSERT INTO pollresults (choice, account, motditem) VALUES (?, ?, ?)", true, [1, ' . $pen . ', ' . $ids['motd2'] . ']);');
        // Petitions in each status: 0 unhandled (3), 1 in progress, 2 closed (2), 3 informational, 4 escalated, 5 top level, 7 awaiting points.
        foreach ([0, 0, 0, 1, 2, 2, 3, 4, 5, 7] as $n => $status) {
            // Dates a whole number of days ago, so their age reads the same ("2d") all day.
            $ids['petition'] = self::php('db_query("INSERT INTO petitions (petitionid, author, date, status, body, pageinfo, closedate, closeuserid, ip, id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", true, [' . (940001 + $n) . ', ' . $pen . ', ' . var_export(date('Y-m-d H:i:s', time() - (2 + $n % 3) * 86400), true) . ', ' . $status . ', '
                . var_export("Popup render fixture petition $n.\n[charname] RzPen\n[email] \n[description] The forest path is blocked.", true) . ', "", ' . var_export(date('Y-m-d H:i:s', time() - 86400), true) . ', 0, "127.0.0.1", "rzrender"]); echo ' . (940001 + $n) . ';');
        }
        foreach ([[$pen, 'Has anyone seen the healer today?'], [$staff, ':waves to the crowd.'], [$pen, 'The forest was quiet this morning.']] as $n => [$author, $text]) {
            self::php('db_query("INSERT INTO commentary (section, author, comment, postdate) VALUES (?, ?, ?, ?)", true, ["rzrender", ' . $author . ', ' . var_export($text, true) . ', ' . var_export(sprintf('2026-10-31 0%d:00:00', 8 + $n), true) . ']);');
        }
        $ids['creature'] = self::php('$r = db_query("SELECT MIN(creatureid) AS c FROM creatures"); echo $r[0]["c"];');
        self::$ids = $ids;
        $row = json_decode(self::php('echo json_encode(db_query("SELECT authversion, superuser FROM accounts WHERE acctid=?", true, [' . $staff . '])[0]);'), true);
        self::$staff = ['id' => 'rzpopup' . bin2hex(random_bytes(8)), 'acctid' => $staff, 'authversion' => (int)$row['authversion'], 'superuser' => (int)$row['superuser']];
    }

    /** The letters' read marks as the fixture made them, before each page (reading a letter marks it read). */
    private function resetMail(): void
    {
        self::php('db_query("UPDATE mail SET seen=1 WHERE messageid=?", true, [' . (int)self::$ids['read'] . ']); db_query("UPDATE mail SET seen=0 WHERE messageid IN (?, ?)", true, [' . (int)self::$ids['unread'] . ', ' . (int)self::$ids['system'] . ']);'
            . ' db_query("UPDATE accounts SET lastmotd=? WHERE acctid=?", true, ["2026-10-31 09:00:00", ' . (int)self::$ids['staff'] . ']);');
    }

    // Pages.

    /**
     * One GET in the staff session, with the URL as the account's one allowed navigation. The translator's pages (the
     * tool and the untranslated texts) run in a second session of the same account with the translator's flag added.
     */
    /**
     * Every stylesheet and script URL on a rendered page carries ?v= and its file's version (Phase 6 task 18, N1): the
     * first 12 hex characters of the file's SHA-256. At least the stylesheet and behaviors.js are on every page.
     */
    public static function assertAssetsVersioned(string $page, string $label): void
    {
        preg_match_all('#\b(?:href|src)="(assets/ui/[^"]+)"#', $page, $found);
        self::assertNotEmpty(array_filter($found[1], static fn (string $u): bool => str_starts_with($u, 'assets/ui/resurrection.css')), $label);
        self::assertNotEmpty(array_filter($found[1], static fn (string $u): bool => str_starts_with($u, 'assets/ui/behaviors.js')), $label);
        foreach ($found[1] as $url) {
            self::assertSame(1, preg_match('#\A(assets/ui/[a-z]+\.(?:css|js))\?v=([0-9a-f]{12})\z#', $url, $part), $label . ': ' . $url);
            self::assertSame(substr((string)hash_file('sha256', dirname(__DIR__, 2) . '/' . $part[1]), 0, 12), $part[2], $label . ': ' . $url);
        }
    }

    private function page(string $url): string
    {
        $url = strtr($url, array_combine(array_map(fn ($k) => '{' . $k . '}', array_keys(self::$ids)), array_values(self::$ids)));
        $s = self::$staff;
        if (str_starts_with($url, 'translatortool.php') || str_starts_with($url, 'untranslated.php')) { $s['id'] .= 't'; $s['superuser'] |= self::TRANSLATOR; }
        $this->resetMail();
        self::php('db_query("UPDATE accounts SET allowednavs=?, restorepage=?, laston=?, lasthit=?, superuser=? WHERE acctid=?", true, [serialize([' . var_export($url, true) . ' => true]), "", '
            . var_export(date('Y-m-d H:i:s'), true) . ', ' . var_export(date('Y-m-d H:i:s', time() + 60), true) . ', ' . $s['superuser'] . ', ' . $s['acctid'] . ']);');
        [$script, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $get);
        $uri = '/' . $script . ($query === '' ? '' : '?' . $query);
        file_put_contents(self::$work . '/page.php', "<?php\n" .
            "\$_SERVER = ['SCRIPT_NAME' => '/$script', 'PHP_SELF' => '/$script', 'REQUEST_URI' => " . var_export($uri, true) . ", 'QUERY_STRING' => " . var_export($query, true) . ",\n" .
            "    'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '127.0.0.1',\n" .
            "    'HTTP_HOST' => 'localhost'] + \$_SERVER;\n" .
            "\$_GET = " . var_export($get, true) . ";\n" .
            "\$_POST = [];\n" .
            "session_save_path(" . var_export(self::$tree . '/.sessions', true) . "); session_id(" . var_export($s['id'], true) . "); session_start();\n" .
            "if (!isset(\$_SESSION['session'])) \$_SESSION = ['session' => ['loggedin' => true, 'lasthit' => time(), 'allowednavs' => [], 'user' => ['acctid' => {$s['acctid']}, 'loggedin' => true]],\n" .
            "    'auth_version' => {$s['authversion']}, 'auth_privileges' => {$s['superuser']}];\n" .
            "mt_srand(20261101);\n" .
            "require '$script';\n");
        [$code, $out, $err] = self::process([PHP_BINARY, '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
            '-d', 'session.save_path=' . self::$tree . '/.sessions', self::$work . '/page.php'], self::$tree);
        self::assertSame(0, $code, $url . ': ' . $err . substr($out, 0, 2000));
        self::assertSame('', $err, $url);
        self::assertStringContainsString('</html>', $out, $url . ': ' . substr($out, 0, 2000));
        self::assertAssetsVersioned($out, $url);
        if (getenv('RESURRECTION_POPUP_RENDER_DUMP')) {
            file_put_contents(getenv('RESURRECTION_POPUP_RENDER_DUMP') . '/' . preg_replace('/[^a-z0-9]+/i', '-', $url) . '.html', $out);
        }
        return $out;
    }

    private function document(string $page): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString($page, LIBXML_NOERROR);
    }

    /**
     * Maintenance task 42: every link a staff pager draws carries the tap-target class, the one-digit page numbers
     * included (alone they are narrower than 44px on a phone); an unavailable end, a span, does not.
     */
    public function testStaffPagerLinksAreTapTargets(): void
    {
        $draw = fn (int $page): \Dom\HTMLDocument => $this->document(self::php('function addnav(...$a) {} function translate_inline(string $t): string { return $t; }'
            . ' require "lib/admin_table.php"; echo resurrection_admin_pager(' . $page . ', 12, static fn (int $n): string => "list.php?page=" . $n, "Pages");'));
        $middle = $draw(6);
        $links = [];
        foreach ($middle->querySelectorAll('nav.rz-admin-pager a') as $link) {
            $links[] = trim((string)$link->textContent);
            self::assertContains('rz-tap', explode(' ', (string)$link->getAttribute('class')), trim((string)$link->textContent));
            self::assertContains('button', explode(' ', (string)$link->getAttribute('class')));
        }
        self::assertSame(['Previous', '1', '3', '4', '5', '6', '7', '8', '9', '12', 'Next'], $links);
        self::assertSame(0, $middle->querySelectorAll('nav.rz-admin-pager span.button')->length);
        foreach ([1 => 'Previous', 12 => 'Next'] as $page => $end) {
            $off = $draw($page)->querySelectorAll('nav.rz-admin-pager span.button');
            self::assertSame(1, $off->length, $end);
            self::assertSame($end, trim((string)$off->item(0)?->textContent));
            self::assertNotContains('rz-tap', explode(' ', (string)$off->item(0)?->getAttribute('class')), $end);
        }
    }

    // Checks.

    /** No italics anywhere in the content (1.1.2's mail note left `i open to the page's end). */
    private function assertNoItalics(\Dom\HTMLDocument $document, string $label): void
    {
        self::assertNull($document->querySelector('.rz-content i, .rz-content em'), $label . ': no italics');
    }

    /** Every visible control in the content has a label (around it or naming its id), and each id is used once. */
    private function assertLabelled(\Dom\HTMLDocument $document, string $label): void
    {
        foreach ($document->querySelectorAll('.rz-content input, .rz-content select, .rz-content textarea') as $control) {
            $type = strtolower((string)$control->getAttribute('type'));
            if ($control->tagName === 'INPUT' && in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) { continue; }
            $id = (string)$control->getAttribute('id');
            $bound = $control->closest('label') !== null
                || ($id !== '' && $document->querySelector('label[for="' . addcslashes($id, '"\\') . '"]') !== null);
            self::assertTrue($bound, $label . ': ' . $control->tagName . ' ' . $control->getAttribute('name') . ' has no label');
            if ($id !== '') {
                self::assertSame(1, $document->querySelectorAll('[id="' . addcslashes($id, '"\\') . '"]')->length, $label . ': id ' . $id . ' is used once');
            }
        }
    }

    // Processes.

    /** Runs PHP code with the tree's dbconnect.php and the database libraries loaded, in a separate process. */
    private static function php(string $code): string
    {
        $preamble = 'require "dbconnect.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "installer/fresh_install"] as $l) require "lib/" . $l . ".php";'
            . ' ob_end_clean(); $DB_USEDATACACHE = 0; db_connect($DB_HOST, $DB_USER, $DB_PASS) && db_select_db($DB_NAME) or exit(2);';
        [$exit, $out, $err] = self::process([PHP_BINARY, '-r', $preamble . ' ' . $code], self::$tree);
        if ($exit !== 0 || $err !== '') { throw new \RuntimeException("exit $exit: $err$out"); }
        return $out;
    }

    /**
     * @param list<string> $command
     * @param array<string, string>|null $environment
     * @return array{0: int, 1: string, 2: string}
     */
    private static function process(array $command, string $directory, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('proc_open failed'); }
        $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    /** Drops this class's install and puts back the install set aside, as it was. */
    private static function restore(): void
    {
        if (self::$owned) self::php('foreach (array_map(fn ($r) => (string)reset($r), db_query("SHOW TABLES")) as $t) db_query("DROP TABLE " . db_identifier($t));');
        self::$owned = false;
        if (self::$aside === '') { return; }
        // Each table as it was: its definition (with its next auto-increment value), then its rows, values bound.
        self::php('foreach (json_decode(file_get_contents(' . var_export(self::$aside, true) . '), true) as $table) {'
            . ' db_query($table["create"]);'
            . ' foreach (array_chunk($table["rows"], 100) as $rows) {'
            . '  $columns = array_keys($rows[0]); $one = "(" . implode(",", array_fill(0, count($columns), "?")) . ")";'
            . '  $values = []; foreach ($rows as $row) foreach ($row as $v) $values[] = $v === null ? null : base64_decode($v);'
            . '  db_query("INSERT INTO " . db_identifier($table["name"]) . " (" . implode(",", array_map("db_identifier", $columns)) . ") VALUES " . implode(",", array_fill(0, count($rows), $one)), true, $values); } }');
        self::$aside = '';
    }

    /** Saves every table of the install another test left (definition and rows) to $file, then drops them. */
    private static function setAside(string $file): void
    {
        self::php('$out = []; foreach (array_map(fn ($r) => (string)reset($r), db_query("SHOW TABLES")) as $t) {'
            . ' $create = db_query("SHOW CREATE TABLE " . db_identifier($t))[0]["Create Table"];'
            . ' $rows = array_map(fn ($row) => array_map(fn ($v) => $v === null ? null : base64_encode((string)$v), $row), db_query("SELECT * FROM " . db_identifier($t)));'
            . ' $out[] = ["name" => $t, "create" => $create, "rows" => $rows]; }'
            . ' file_put_contents(' . var_export($file, true) . ', json_encode($out, JSON_THROW_ON_ERROR)); chmod(' . var_export($file, true) . ', 0600);'
            . ' foreach ($out as $table) db_query("DROP TABLE " . db_identifier($table["name"]));');
        self::$aside = $file;
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) { unlink($path); return; }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') { self::remove($path . '/' . $entry); }
        }
        rmdir($path);
    }
}
