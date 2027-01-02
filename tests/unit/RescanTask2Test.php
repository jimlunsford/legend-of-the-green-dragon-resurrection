<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Final rescan task 2: the return links, the bound mount lookup and the name length rule after a dragon kill. */
final class RescanTask2Test extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once 'lib/return_links.php';
        // lib/names.php loads the database wrapper, which installs the application's error handler.
        require_once 'lib/names.php';
        require_once 'lib/settings.php';
        require_once 'lib/datacache.php';
        require_once 'lib/mounts.php';
    }

    /**
     * What an old address of a player's page had as ret, the page it came back to, each with the page resurrection_bio_return() made of it until maintenance task 98.
     *
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function bioReturns(): array
    {
        return [
            'none' => ['', 'list.php'], 'not text' => [['village.php'], 'list.php'], 'false' => [false, 'list.php'],
            'commentary page' => ['/village.php', 'village.php'], 'install folder' => ['/logd/inn.php', 'inn.php'],
            'bare name' => ['clan.php', 'clan.php'], 'comment scroll stripped' => ['/village.php?c=12-34', 'village.php'],
            'list' => ['/list.php', 'list.php'],
            'user editor record' => ['/user.php?op=edit&userid=5', 'user.php?op=edit&userid=5'],
            // Maintenance task 76: with the petition's number it was opened from; any other query of it is still dropped.
            'user editor record from a petition' => ['/user.php?op=edit&userid=5&returnpetition=3', 'user.php?op=edit&userid=5&returnpetition=3'],
            'user editor other query' => ['/user.php?op=edit&userid=5&returnpetition=3&x=1', 'user.php'], 'user editor other op' => ['/user.php?op=special&userid=5&returnpetition=3', 'user.php'],
            'user editor petition that is none' => ['/user.php?op=edit&userid=5&returnpetition=', 'user.php'], 'user editor the other way round' => ['/user.php?op=edit&returnpetition=3&userid=5', 'user.php'],
            // Maintenance task 76: a page of a place's talk, exactly; moderate.php itself refuses a place it does not offer.
            'moderation' => ['/moderate.php', 'moderate.php'], 'a place of moderation' => ['/logd/moderate.php?area=inn&comscroll=0', 'moderate.php?area=inn&comscroll=0'],
            'a page of a place, with the nav counter' => ['moderate.php?area=clan-3&comscroll=12&c=12-34', 'moderate.php?area=clan-3&comscroll=12'],
            'a page of every place' => ['moderate.php?area=&comscroll=2', 'moderate.php?area=&comscroll=2'], 'a place alone' => ['/moderate.php?area=inn', 'moderate.php'],
            'a place and more' => ['/moderate.php?area=inn&comscroll=1&op=audit', 'moderate.php'], 'a deletion' => ['/moderate.php?op=commentdelete&area=inn&comscroll=1', 'moderate.php'],
            'the record' => ['/moderate.php?op=audit', 'moderate.php'], 'a place that is none' => ['/moderate.php?area=inn%27&comscroll=1', 'moderate.php'],
            'a place too long' => ['/moderate.php?area=' . str_repeat('a', 21) . '&comscroll=1', 'moderate.php'], 'a place on two lines' => ["/moderate.php?area=inn&comscroll=1\n", 'moderate.php'],
            'off site moderation' => ['//evil.example/moderate.php?area=inn&comscroll=1', 'list.php'], 'a script' => ['javascript:moderate.php?area=inn&comscroll=1', 'list.php'],
            'petition record' => ['/viewpetition.php?op=view&id=7', 'viewpetition.php?op=view&id=7'],
            'query dropped' => ['/pvp.php?act=attack&name=5', 'pvp.php'],
            // Maintenance task 57: a page of a ranking of the Hall of Fame, exactly; any other query of it is dropped.
            'the Hall of Fame' => ['/hof.php', 'hof.php'], 'a ranking' => ['hof.php?op=charm&subop=least&page=12', 'hof.php?op=charm&subop=least&page=12'],
            'a ranking with the nav counter' => ['/logd/hof.php?op=days&subop=most&page=1&c=12-34', 'hof.php?op=days&subop=most&page=1'],
            'no such ranking' => ['/hof.php?op=email&subop=most&page=1', 'hof.php'], 'a ranking and more' => ['/hof.php?op=charm&subop=least&page=1&x=/forest.php', 'hof.php'],
            'a ranking of page 0' => ['/hof.php?op=charm&subop=least&page=0', 'hof.php'], 'a ranking on two lines' => ["/hof.php?op=charm&subop=least&page=1\n", 'hof.php'],
            'nav bypass through a query' => ['/motd.php?x=/forest.php?op=fight', 'motd.php'],
            'unlisted page' => ['/petition.php?op=faq', 'list.php'],
            // Maintenance task 94: the other plain pages that are a page's way out, and the gallery as Dag's page.
            'the forest' => ['/forest.php?op=search', 'forest.php'], 'the graveyard' => ['graveyard.php?c=12-34', 'graveyard.php'], 'the bank' => ['/logd/bank.php?op=borrow', 'bank.php'],
            'the stables' => ['stables.php', 'stables.php'], 'the weapons' => ['weapons.php', 'weapons.php'], 'the armor' => ['armor.php', 'armor.php'], 'the camp' => ['mercenarycamp.php', 'mercenarycamp.php'],
            'the training yard' => ['train.php?op=fight', 'train.php'], 'the healer' => ['healer.php?return=//evil.example', 'healer.php'],
            'the news' => ['news.php?offset=1', 'news.php'], 'about' => ['about.php?op=license', 'about.php'],
            'the gallery' => ['runmodule.php?module=gallery', 'runmodule.php?module=gallery'], 'a page of the gallery' => ['/runmodule.php?module=gallery&op=buy&id=3', 'runmodule.php?module=gallery'],
            'module' => ['/runmodule.php?module=darkhorse', 'list.php'],
            // Maintenance task 41: any address of the Crier's Board was its front page, never the address it came from. Its module is gone (maintenance task 101); an old address can name it.
            'the board' => ['/runmodule.php?module=criersboard', 'runmodule.php?module=criersboard'],
            'the board, as its links give it' => ['runmodule.php?module=criersboard', 'runmodule.php?module=criersboard'],
            'a page of the board' => ['/runmodule.php?module=criersboard&op=following&page=3&c=12-34', 'runmodule.php?module=criersboard'],
            'an action of the board' => ['/logd/runmodule.php?op=block&module=criersboard&id=7', 'runmodule.php?module=criersboard'],
            'a longer module name' => ['/runmodule.php?module=criersboardx', 'list.php'],
            'the board in another value' => ['/runmodule.php?module=darkhorse&op=module=criersboard', 'list.php'],
            'runmodule alone' => ['/runmodule.php', 'list.php'], 'off site board' => ['//evil.example/runmodule.php?module=criersboard', 'list.php'],
            'javascript' => ['/prefs.php?a=/javascript:alert(1)', 'prefs.php'], 'scheme' => ['javascript:alert(1)', 'list.php'],
            'off site' => ['http://evil.example/village.php', 'list.php'], 'protocol relative' => ['//evil.example/village.php', 'list.php'],
            'backslash' => ['\\\\evil.example\\village.php', 'list.php'], 'quote' => ["/village.php'", 'list.php'],
            'upper case' => ['/Village.php', 'list.php'], 'longer name' => ['/xvillage.php', 'list.php'], 'bio itself' => ['/bio.php?char=1', 'list.php'],
        ];
    }

    #[DataProvider('bioReturns')]
    public function testAnOldAddressOfAPlayersPageOpensItAndItsReturnDoesNothing(mixed $ret, string $was): void
    {
        // The page is a paper: its way back is where it was opened from, by its own three words and no address (lib/player_page.php).
        require_once 'lib/player_page.php';
        self::assertNotSame('', $was);
        self::assertFalse(function_exists('resurrection_bio_return'));
        $plain = resurrection_page_asked(['char' => '7']);
        self::assertSame($plain, resurrection_page_asked(['char' => '7', 'ret' => $ret]));
        self::assertSame(['bio.php?char=7', ['badnav.php', 'The Game']], [resurrection_page_url($plain), resurrection_page_back($plain['from'])]);
        // Nor does such an address pass as where it was opened from.
        foreach ([$ret, $was] as $from) self::assertSame($plain, resurrection_page_asked(['char' => '7', 'from' => $from]));
    }

    /** @return array<string, array{0: mixed, 1: string}> */
    public static function newsReturns(): array
    {
        return [
            'default' => ['/news.php', 'news.php'], 'paging' => ['/news.php?offset=1&page=2', 'news.php?offset=1&page=2'],
            'folder' => ['/logd/news.php?offset=3', 'news.php?offset=3'], 'negative offset' => ['news.php?offset=-1', 'news.php?offset=-1'],
            'nav counter' => ['/news.php?offset=1&c=12-213045', 'news.php?offset=1'], 'other key' => ['/news.php?offset=1&op=x', 'news.php'], 'not a number' => ["/news.php?offset=1'", 'news.php'],
            'other page' => ['/village.php', 'news.php'], 'longer name' => ['/xnews.php', 'news.php'], 'off site' => ['http://evil.example/news.php', 'news.php'],
            'protocol relative' => ['//evil.example/news.php', 'news.php'], 'javascript' => ['javascript:alert(1)', 'news.php'],
            'missing' => [false, 'news.php'], 'array' => [['news.php'], 'news.php'],
        ];
    }

    #[DataProvider('newsReturns')]
    public function testNewsDeleteReturnsOnlyToTheNewsPage(mixed $return, string $expected): void
    {
        self::assertSame($expected, resurrection_news_return($return));
    }

    private function database(): void
    {
        $host = getenv('RESURRECTION_TEST_DB_HOST');
        if ($host === false) { self::markTestSkipped('Requires installed disposable CI database.'); }
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect($host, getenv('RESURRECTION_TEST_DB_USER'), getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
    }

    public function testGetmountBindsTheStoredMountId(): void
    {
        $this->database();
        $rows = db_query('SELECT * FROM mounts ORDER BY mountid');
        self::assertGreaterThan(1, count($rows), 'The fresh install ships mounts.');
        $first = $rows[0];
        self::assertSame($first, getmount((int)$first['mountid']));
        self::assertSame($first, getmount((string)$first['mountid']));
        // 1.1.2 pasted the value into `mountid='...'`, so a quote made any condition part of the query.
        foreach ([$first['mountid'] . "' OR '1", "0' OR '1", '-1', 'abc', '1.5', '05', '4294967296', null, [1], 0, '0', 999999999] as $id) {
            self::assertSame([], getmount($id), var_export($id, true));
        }
    }

    public function testNameFitsMeasuresTheAccountColumnsInCharacters(): void
    {
        $this->database();
        self::assertTrue(resurrection_name_fits(str_repeat('é', 60), str_repeat('雪', 25)));
        self::assertFalse(resurrection_name_fits(str_repeat('a', 61), 'Farmboy'));
        self::assertFalse(resurrection_name_fits('Name', str_repeat('a', 26)));
    }
}
