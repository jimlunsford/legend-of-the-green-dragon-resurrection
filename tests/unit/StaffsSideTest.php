<?php
declare(strict_types=1);
namespace Resurrection\Tests;

use PHPUnit\Framework\TestCase;
use Resurrection\Security\Csrf;

/**
 * The staff's side of what players say (maintenance task 99; lib/moderation_acts.php, lib/commentary_security.php): the one rule for what waits for a staff member, in SQL as in
 * PHP; what taking down, keeping and putting back write, and the letters, one for each player; two staff members at once; and a page as it was when it was reported.
 *
 * It runs on the installed test database, so its name sorts after FreshInstallTest's; what it writes there is removed. The pages over HTTP are
 * tests/tooling/test_staffs_side_http.py's.
 */
final class StaffsSideTest extends TestCase
{
    private const array TABLES = ['commentary_reports', 'account_pages', 'account_page_reports', 'moderatedpages', 'moderatedcomments', 'bans', 'clans'];
    private const string WHY = "It broke the game's rules.";

    /** @var list<int> */
    private array $made = [];
    /** @var array<string, list<array<string, mixed>>> */
    private array $kept = [];
    private int $firstLine = 0;
    private int $firstLog = 0;

    public static function setUpBeforeClass(): void
    {
        require_once 'lib/names.php';
        ob_start();
        foreach (['constants', 'modules', 'output', 'translator', 'sanitize', 'holiday_texts', 'http', 'datetime', 'e_rand', 'buffs', 'tempstat', 'pageparts', 'debuglog', 'addnews', 'arrayutil', 'settings', 'datacache', 'forms', 'censor',
                     'commentary', 'commentary_security', 'player_mutation', 'charcleanup', 'abuse_limits', 'moderation_list', 'moderation_acts', 'admin_authority', 'player_page', 'staff_home', 'posts'] as $library) require_once 'lib/' . $library . '.php';
        ob_end_clean();
    }

    protected function setUp(): void
    {
        if (getenv('RESURRECTION_TEST_DB_HOST') === false) self::markTestSkipped('Requires installed disposable CI database.');
        self::assertSame('resurrection_test', getenv('RESURRECTION_TEST_DB_NAME'));
        self::assertTrue(db_connect((string)getenv('RESURRECTION_TEST_DB_HOST'), (string)getenv('RESURRECTION_TEST_DB_USER'), (string)getenv('RESURRECTION_TEST_DB_PASSWORD')));
        self::assertTrue(db_select_db('resurrection_test'));
        $GLOBALS['DB_PREFIX'] = '';
        $GLOBALS['DB_USEDATACACHE'] = 0;
        $GLOBALS['DB_DATACACHEPATH'] = '';
        $GLOBALS['settings'] = null;
        foreach (['module_settings', 'module_prefs', 'modulehook_queries', 'module_preload', 'navschema', 'navbysection', 'translation_namespace_stack', 'translation_table', 'translatorbuttons', 'seentlbuttons', 'blocked_modules', 'unblocked_modules', 'nestedtags', 'comsecs'] as $key) $GLOBALS[$key] = [];
        $GLOBALS['block_all_modules'] = false;
        $GLOBALS['block_new_output'] = false;
        $GLOBALS['injected_modules'] = [0 => [], 1 => []];
        $GLOBALS['translation_namespace'] = 'moderate';
        $GLOBALS['navsection'] = $GLOBALS['output'] = $GLOBALS['resline'] = '';
        $GLOBALS['companions'] = [];
        $GLOBALS['REQUEST_URI'] = $_SERVER['REQUEST_URI'] = '/moderate.php';
        $_SERVER['SCRIPT_NAME'] = '/moderate.php';
        $GLOBALS['SCRIPT_NAME'] = 'moderate.php';
        $GLOBALS['session'] = ['loggedin' => false, 'user' => ['acctid' => 0, 'superuser' => 0, 'prefs' => []], 'allowednavs' => [], 'counter' => 1];
        $_GET = $_POST = $_SESSION = [];
        if (!defined('LANGUAGE')) translator_setup();
        foreach (self::TABLES as $table) {
            $this->kept[$table] = db_query('SELECT * FROM ' . $table);
            db_query('DELETE FROM ' . $table);
        }
        $this->firstLine = (int)db_query('SELECT COALESCE(MAX(commentid),0) AS n FROM commentary')[0]['n'];
        $this->firstLog = (int)db_query('SELECT COALESCE(MAX(id),0) AS n FROM debuglog')[0]['n'];
    }

    protected function tearDown(): void
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        if ($connection->inTransaction()) $connection->rollBack();
        foreach (self::TABLES as $table) {
            db_query('DELETE FROM ' . $table);
            foreach ($this->kept[$table] as $row) db_query('INSERT INTO ' . $table . ' (' . implode(',', array_map('db_identifier', array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', true, array_values($row));
        }
        db_query('DELETE FROM commentary WHERE commentid>?', true, [$this->firstLine]);
        db_query('DELETE FROM debuglog WHERE id>?', true, [$this->firstLog]);
        foreach ($this->made as $id) {
            db_query('DELETE FROM mail WHERE msgto=?', true, [$id]);
            db_query('DELETE FROM accounts_output WHERE acctid=?', true, [$id]);
            db_query('DELETE FROM accounts WHERE acctid=?', true, [$id]);
        }
        $GLOBALS['settings'] = null;
        $GLOBALS['comsecs'] = $GLOBALS['modulehook_queries'] = [];
        $GLOBALS['session'] = ['user' => ['acctid' => 0]];
        $_GET = $_POST = $_SESSION = [];
        unset($GLOBALS['resurrection_reported_waiting']);
    }

    // The fixtures.

    /** @param array<string, int|string|null> $fields */
    private function account(string $login, array $fields = []): int
    {
        $values = $fields + ['login' => $login, 'name' => 'Page ' . $login, 'password' => 'x', 'laston' => date('Y-m-d H:i:s'), 'regdate' => date('Y-m-d H:i:s'), 'restorepage' => 'village.php', 'badguy' => '', 'companions' => 'a:0:{}', 'uniqueid' => 'browser' . $login,
            'allowednavs' => 'a:0:{}', 'specialmisc' => '', 'bufflist' => 'a:0:{}', 'dragonpoints' => 'a:0:{}', 'prefs' => 'a:0:{}', 'donationconfig' => '', 'emailaddress' => '', 'emailverified' => '', 'emailvalidation' => '', 'race' => 'Human', 'hitpoints' => 10];
        db_query('INSERT INTO accounts (' . implode(',', array_map('db_identifier', array_keys($values))) . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')', true, array_values($values));
        return $this->made[] = (int)db_insert_id();
    }

    private static function signIn(int $id): void
    {
        $user = db_query('SELECT * FROM accounts WHERE acctid=?', true, [$id])[0];
        $GLOBALS['baseaccount'] = $user;
        $user['prefs'] = [];
        $user['dragonpoints'] = [];
        $user['loggedin'] = true;
        $user['alive'] = true;
        $GLOBALS['session'] = ['loggedin' => true, 'user' => $user, 'allowednavs' => [], 'counter' => 1, 'bufflist' => []];
        $GLOBALS['companions'] = [];
        unset($GLOBALS['resurrection_reported_waiting']);
    }

    private static function line(int $author, string $words, string $section = 'village', int $parent = 0): int
    {
        db_query('INSERT INTO commentary (section,author,comment,postdate,parent,answered) VALUES (?,?,?,?,?,?)', true, [$section, $author, $words, date('Y-m-d H:i:s'), $parent, resurrection_comment_answered($parent)]);
        return (int)db_insert_id();
    }

    private static function report(int $line, int $by, string $why = '', int $minutes = 5): void
    {
        db_query('INSERT INTO commentary_reports (commentid,reporter,reason,reportdate,closed) VALUES (?,?,?,?,0)', true, [$line, $by, $why, date('Y-m-d H:i:s', time() - 60 * $minutes)]);
    }

    /** @param array{motto?: string, words?: string, links?: list<string>}|null $was */
    private static function pageReport(int $page, int $by, string $why = '', int $minutes = 5, ?array $was = null): void
    {
        db_query('INSERT INTO account_page_reports (acctid,reporter,reason,reportdate,closed,`was`) VALUES (?,?,?,?,0,?)', true, [$page, $by, $why, date('Y-m-d H:i:s', time() - 60 * $minutes), $was === null ? null : json_encode($was)]);
    }

    /** @return list<array{0: int, 1: string, 2: string}> the letters to these accounts, the oldest first: to whom, the subject and the words */
    private function letters(): array
    {
        $says = static fn (string $stored): string => str_replace('`n', "\n", (string)translate_mail(\Resurrection\Security\MailContent::stored($stored) ?? $stored));
        return array_map(static fn (array $row): array => [(int)$row['msgto'], $says($row['subject']), $says($row['body'])],
            array_values(db_query('SELECT msgto,subject,body FROM mail WHERE msgto IN (' . implode(',', array_fill(0, count($this->made), '?')) . ') ORDER BY messageid', true, $this->made)));
    }

    /** @return list<array{0: string, 1: int}> what waits for the one who is signed in, in its order */
    private static function waits(): array
    {
        unset($GLOBALS['resurrection_reported_waiting']);
        $found = [];
        $page = 1;
        do {
            $list = resurrection_reported_list($page);
            foreach ($list['items'] as $item) $found[] = [$item['kind'], $item['id']];
        } while ($page++ < $list['pages']);
        self::assertSame(count($found), resurrection_reported_waiting()['n'], 'the number is the list\'s');
        return $found;
    }

    /** Everything a press could write. @return array<string, mixed> */
    private function everything(): array
    {
        $all = ['commentary' => db_query('SELECT * FROM commentary ORDER BY commentid'), 'mail' => db_query('SELECT * FROM mail ORDER BY messageid'), 'log' => db_query('SELECT * FROM debuglog ORDER BY id'),
            'accounts' => db_query('SELECT acctid,bio,biotime,loggedin FROM accounts ORDER BY acctid')];
        foreach (self::TABLES as $table) $all[$table] = db_query('SELECT * FROM ' . $table . ' ORDER BY 1,2');
        return $all;
    }

    // What waits.

    /** The rule for a line's place is one in PHP and one in SQL: for every staff member and every place they say the same. */
    public function testTheRuleForAPlaceIsTheSameInSqlAsInPhp(): void
    {
        $sections = ['village', 'inn', 'superuser', 'shade', 'veterans', 'clan-3', 'CLAN-3', 'clan-3-vault', 'clan-3x', 'clan-31', 'clan-', 'clan-03', 'clans', 'clan3', 'pet-5', 'Pet-5', 'pet-', 'pets', 'at-bank', 'x-clan-3', 'x-pet-5'];
        foreach ($sections as $section) self::line(0, $section, $section);
        $users = [];
        foreach ([0, SU_EDIT_COMMENTS, SU_AUDIT_MODERATION, SU_EDIT_COMMENTS | SU_EDIT_PETITIONS, SU_EDIT_COMMENTS | SU_MODERATE_CLANS, SU_EDIT_PETITIONS | SU_MODERATE_CLANS, SU_EDIT_COMMENTS | SU_EDIT_PETITIONS | SU_MODERATE_CLANS, 0xffffffff] as $flags) {
            foreach ([[0, 0], [3, CLAN_APPLICANT], [3, CLAN_MEMBER], [3, CLAN_OFFICER], [31, CLAN_LEADER], [5, CLAN_MEMBER]] as [$clan, $rank]) $users[] = ['superuser' => $flags, 'clanid' => $clan, 'clanrank' => $rank];
        }
        foreach ($users as $user) {
            [$where, $values] = resurrection_comment_theirs_where($user);
            $theirs = array_column(db_query('SELECT c.section FROM commentary AS c WHERE c.commentid>? AND ' . $where . ' ORDER BY c.commentid', true, [$this->firstLine, ...$values]), 'section');
            self::assertSame(array_values(array_filter($sections, static fn (string $section): bool => resurrection_comment_theirs($user, $section))), $theirs, (string)json_encode($user));
        }
    }

    public function testWhatWaitsIsInItsOrderAndOnlyWhatIsTheirs(): void
    {
        [$staff, $author, $one, $two, $three, $locked] = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]), $this->account('SideAuthor'), $this->account('SideOne'), $this->account('SideTwo'), $this->account('SideThree'), $this->account('SideLocked', ['locked' => 1])];
        $lines = [self::line($author, 'a'), self::line($author, 'b'), self::line($author, 'c', 'clan-7'), self::line($author, 'd', 'pet-7')];
        self::signIn($staff);
        self::assertSame([['n' => 0, 'oldest' => null], []], [resurrection_reported_waiting(), self::waits()]);
        self::report($lines[0], $one, '', 30);
        self::report($lines[1], $one, '', 20);
        self::report($lines[1], $two, '', 10);
        self::pageReport($author, $one, '', 40);
        self::pageReport($two, $one, '', 60);
        foreach ([$one, $three] as $who) self::pageReport($two, $who, '', 5);
        foreach ([[2, 50], [3, 55]] as [$n, $minutes]) self::report($lines[$n], $one, '', $minutes);
        // The most reports first, and then the oldest; two reports of one thing count once.
        self::assertSame([['page', $two], ['line', $lines[1]], ['page', $author], ['line', $lines[0]]], self::waits());
        self::assertSame(date('Y-m-d H:i', time() - 3600), substr((string)resurrection_reported_waiting()['oldest'], 0, 16));
        // A reply while its post is down, and anything of a locked author, waits for nobody, and comes back.
        $reply = self::line($one, 'e', 'village', $lines[0]);
        self::report($reply, $two, '', 1);
        self::assertContains(['line', $reply], self::waits());
        $post = db_query('SELECT * FROM commentary WHERE commentid=?', true, [$lines[0]])[0];
        db_query('DELETE FROM commentary WHERE commentid=?', true, [$lines[0]]);
        self::assertNotContains(['line', $reply], self::waits());
        db_query('INSERT INTO commentary (' . implode(',', array_keys($post)) . ') VALUES (?,?,?,?,?,?,?)', true, array_values($post));
        self::assertContains(['line', $reply], self::waits());
        $theirs = self::line($locked, 'f');
        self::report($theirs, $one);
        self::pageReport($locked, $one);
        self::assertSame([], array_values(array_filter(self::waits(), static fn (array $item): bool => in_array($item, [['line', $theirs], ['page', $locked]], true))));
        // A clan's hall for its member and for the flag, a petition's notes for the petition flag, and nothing for anybody else.
        foreach ([[['superuser' => SU_EDIT_COMMENTS, 'clanid' => 7, 'clanrank' => CLAN_MEMBER], [$lines[2]]], [['superuser' => SU_EDIT_COMMENTS, 'clanid' => 7, 'clanrank' => CLAN_APPLICANT], []], [['superuser' => SU_EDIT_COMMENTS | SU_MODERATE_CLANS], [$lines[2]]],
                     [['superuser' => SU_EDIT_COMMENTS | SU_EDIT_PETITIONS], [$lines[3]]]] as [$who, $closed]) {
            $GLOBALS['session']['user'] = $who + ['clanid' => 0, 'clanrank' => 0] + $GLOBALS['session']['user'];
            self::assertSame($closed, array_values(array_intersect(array_map(static fn (array $item): int => $item[0] === 'line' ? $item[1] : 0, self::waits()), [$lines[2], $lines[3]])));
        }
        $GLOBALS['session']['user']['superuser'] = SU_AUDIT_MODERATION | SU_EDIT_USERS;
        unset($GLOBALS['resurrection_reported_waiting']);
        self::assertSame(0, resurrection_reported_waiting()['n']);
    }

    public function testTheNumberIsAskedForOnceAPage(): void
    {
        $staff = $this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]);
        self::report(self::line($staff, 'x'), $this->account('SideOne'));
        self::signIn($staff);
        $asked = static function (): int {
            $before = (int)$GLOBALS['dbinfo']['queriesthishit'];
            resurrection_reported_waiting();
            return (int)$GLOBALS['dbinfo']['queriesthishit'] - $before;
        };
        $GLOBALS['dbinfo']['queriesthishit'] ??= 0;
        self::assertSame([1, 0, 0], [$asked(), $asked(), $asked()]);
        self::assertSame([1, 1], [resurrection_staff_reported(), array_column(resurrection_staff_home_queue(time()), 'number', 'name')['Reported by Players']]);
    }

    // Taking down.

    /** One letter to each player, however many lines: with the first ten of them, how many more, each place, and the reason; the record, the reports and the letters are there together. */
    public function testOneLetterToEachPlayerHoweverManyLines(): void
    {
        [$staff, $author, $two, $three, $reporter] = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]), $this->account('SideAuthor'), $this->account('SideTwo'), $this->account('SideThree'), $this->account('SideReporter')];
        $ids = [];
        for ($n = 1; $n <= 12; $n++) $ids[] = self::line($author, "Line $n.", ['village', 'inn', 'at-forest'][$n % 3]);
        $ids[] = self::line($two, ':`3whispers, "`#Psst `4<b>you</b> ``x`3"', 'gardens');
        $ids[] = self::line($three, '`^:waves `$wildly.', 'clan-7');
        $ids[] = self::line($staff, 'My own.');
        $ids[] = self::line(0, '/gameThe wind howls.');
        $ids[] = self::line(4294967000, 'Of somebody who is gone.');
        self::report($ids[0], $reporter, 'Rude.');
        self::report($ids[12], $reporter, 'Rude too.');
        $beside = self::line($two, 'Beside.');
        self::report($beside, $reporter);
        db_query("INSERT INTO clans (clanid,clanname,clanshort,clanmotd,clandesc,customsay) VALUES (7,'Ember of the North','EMBER','','','')");
        self::signIn($staff);
        $GLOBALS['session']['user']['superuser'] |= SU_MODERATE_CLANS;
        $done = resurrection_moderate_comments($GLOBALS['session'], [...$ids, $beside + 1000], 'Not `4here`0, 100% sure.', false);
        self::assertSame(['deleted' => 17, 'gone' => 1, 'nobody' => 0, 'told' => ['Page SideAuthor', 'Page SideTwo', 'Page SideThree'], 'banned' => [], 'longer' => [], 'nobrowser' => []], $done);
        self::assertSame('17 lines are taken down. Letters tell Page SideAuthor, Page SideTwo and Page SideThree why. 1 line was gone already.', resurrection_moderation_taken($done, false));
        $town = trim((string)full_sanitize((string)getsetting('villagename', LOCATION_FIELDS)));
        $inn = (string)getsetting('innname', LOCATION_INN);
        $quoted = [];
        for ($n = 1; $n <= 10; $n++) $quoted[] = ["$town Square", $inn, 'The Forest'][$n % 3] . ": \"Line $n.\"";
        $ends = "\n\nWhy: Not ``4here``0, 100% sure.\n\nIf you think that's wrong, say so with Petition for Help.";
        self::assertSame([
            [$author, 'Staff took down something you said', "Staff took these down:\n\n" . implode("\n", $quoted) . "\nAnd 2 more." . $ends],
            [$two, 'Staff took down something you said', "Staff took this down:\n\nGardens: \"Psst <b>you</b> ``\"" . $ends],
            [$three, 'Staff took down something you said', "Staff took this down:\n\nClan hall: Ember of the North: \"waves wildly.\"" . $ends],
        ], $this->letters());
        // No letter names a staff member or who reported.
        foreach ($this->letters() as [, , $words]) self::assertDoesNotMatchRegularExpression('/SideStaff|SideReporter|Rude/', $words);
        // The record says by whom and why, and the open reports of what went are closed with the staff member's number; the others stay.
        self::assertSame([['moderator' => (string)$staff, 'reason' => 'Not `4here`0, 100% sure.', 'banned' => '0', 'byauthor' => '0']], db_query('SELECT DISTINCT moderator,reason,banned,byauthor FROM moderatedcomments'));
        self::assertSame([[(string)$ids[0], (string)$staff], [(string)$ids[12], (string)$staff], [(string)$beside, '0']], array_map('array_values', db_query('SELECT commentid,closed FROM commentary_reports ORDER BY commentid')));
        // One line more, one letter more.
        $done = resurrection_moderate_comments($GLOBALS['session'], [$beside], self::WHY, false);
        self::assertSame('Taken down. A letter tells Page SideTwo why.', resurrection_moderation_taken($done, false));
        self::assertCount(4, $this->letters());
        // Nothing but one's own, the game's or nobody's: no letter.
        foreach ([$staff, 0, 4294967000] as $whose) self::assertSame('Taken down.', resurrection_moderation_taken(resurrection_moderate_comments($GLOBALS['session'], [self::line($whose, 'x')], self::WHY, false), false));
        self::assertCount(4, $this->letters());
    }

    /** A ban is the one that was there: 3 days, none where one as long is there, none without a browser; the record says which lines went with one. */
    public function testTheBanIsTheOneThatWasThereAndTheRecordSaysSo(): void
    {
        $staff = $this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS | SU_EDIT_USERS]);
        [$one, $held, $bare] = [$this->account('SideOne', ['loggedin' => 1]), $this->account('SideHeld', ['loggedin' => 1]), $this->account('SideBare', ['uniqueid' => '', 'loggedin' => 1])];
        db_query("INSERT INTO bans (uniqueid,banexpire,banreason,banner) VALUES ('browserSideHeld',NULL,'For good.','x')");
        self::signIn($staff);
        $ids = [self::line($one, 'a'), self::line($one, 'b'), self::line($held, 'c'), self::line($bare, 'd'), self::line(0, '/gamee')];
        $done = resurrection_moderate_comments($GLOBALS['session'], $ids, 'Swords, again.', true);
        self::assertSame("5 lines are taken down. Letters tell Page SideOne, Page SideHeld and Page SideBare why. Page SideOne is banned for 3 days. Page SideHeld isn't banned again: a ban as long or longer is there already. "
            . "Page SideBare isn't banned: there is no browser on record for them. 1 line was nobody's, so it bans nobody.", resurrection_moderation_taken($done, true));
        $bans = db_query("SELECT uniqueid,banexpire,banreason,banner FROM bans WHERE banreason<>'For good.'");
        self::assertSame([['browserSideOne', 'Swords, again.', 'Page SideStaff']], array_map(static fn (array $row): array => [$row['uniqueid'], $row['banreason'], $row['banner']], $bans));
        self::assertEqualsWithDelta(time() + 3 * 86400, strtotime((string)$bans[0]['banexpire']), 90);
        self::assertSame(['0', '1', '1'], array_map(static fn (int $id): string => (string)db_query('SELECT loggedin FROM accounts WHERE acctid=?', true, [$id])[0]['loggedin'], [$one, $held, $bare]));
        self::assertSame(['1', '1', '0', '0', '0'], array_column(db_query('SELECT banned FROM moderatedcomments ORDER BY commentid'), 'banned'));
    }

    /** A press that fails writes nothing of it: no letter, no record, no closed report and no ban. */
    public function testAPressThatFailsSendsNothing(): void
    {
        $staff = $this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS | SU_EDIT_USERS]);
        [$one, $two] = [$this->account('SideOne'), $this->account('SideTwo')];
        $ids = [self::line($one, 'a'), self::line($two, 'b'), self::line($two, 'c', 'pet-9')];
        self::report($ids[0], $two);
        self::signIn($staff);
        $was = $this->everything();
        try { resurrection_moderate_comments($GLOBALS['session'], $ids, self::WHY, true); self::fail('A petition\'s note was taken down.'); } catch (\ResurrectionCommentNotTheirs) {}
        self::assertSame($was, $this->everything());
        // The database refuses the second line's record: the first line's goes with it.
        db_query("ALTER TABLE moderatedcomments ADD CONSTRAINT fixture_staffs_side CHECK (author<>$two)");
        try {
            try { resurrection_moderate_comments($GLOBALS['session'], array_slice($ids, 0, 2), self::WHY, true); self::fail('The record was written past the constraint.'); } catch (\RuntimeException) {}
        } finally { db_query('ALTER TABLE moderatedcomments DROP CONSTRAINT fixture_staffs_side'); }
        self::assertSame($was, $this->everything());
        self::assertArrayNotHasKey('mail_notifications', $GLOBALS);
        // And a player whose stored preferences nobody can read gets none, which is said; the line goes.
        db_query("UPDATE accounts SET prefs='broken' WHERE acctid=?", true, [$one]);
        $log = (string)ini_set('error_log', '/dev/null');
        try { self::assertSame([1, []], array_values(array_intersect_key(resurrection_moderate_comments($GLOBALS['session'], [$ids[0]], self::WHY, false), ['deleted' => 0, 'told' => 0]))); }
        finally { ini_set('error_log', $log); }
        self::assertSame([], $this->letters());
    }

    // Two at once.

    /**
     * Runs each call in a process of its own, as its staff member, while this connection holds the lock all of them need, until they all wait for it.
     *
     * @param list<array{0: int, 1: string}> $calls
     * @return list<mixed> their answers
     */
    private function atOnce(string $held, array $calls): array
    {
        $connection = $GLOBALS['dbinfo']['connection'];
        $running = [];
        $connection->beginTransaction();
        try {
            db_query($held . ' FOR UPDATE');
            foreach ($calls as [$staff, $call]) {
                $code = 'define("RESURRECTION_ENTRY", true); require "src/autoload.php"; ob_start(); foreach (["dbwrapper_pdo", "constants", "datacache", "settings", "modules", "output", "sanitize", "translator", "holiday_texts", "datetime", "http", "censor", "buffs", "pageparts", "debuglog", "commentary", "commentary_security", "moderation_acts", "admin_authority", "player_page"] as $library) require_once "lib/$library.php"; ob_end_clean();'
                    . ' $DB_PREFIX = ""; $DB_USEDATACACHE = 0; $DB_DATACACHEPATH = ""; $settings = null; $modulehook_queries = $module_settings = $module_prefs = $blocked_modules = $unblocked_modules = $translation_namespace_stack = $translation_table = $translatorbuttons = $seentlbuttons = $comsecs = $nestedtags = $companions = []; $block_all_modules = $block_new_output = false; $injected_modules = [0 => [], 1 => []]; $translation_namespace = "moderate"; $output = ""; $REQUEST_URI = "/moderate.php";'
                    . ' db_connect(getenv("RESURRECTION_TEST_DB_HOST"), getenv("RESURRECTION_TEST_DB_USER"), getenv("RESURRECTION_TEST_DB_PASSWORD")) && db_select_db("resurrection_test") or exit(2); translator_setup();'
                    . ' $user = $baseaccount = db_query("SELECT * FROM accounts WHERE acctid=' . $staff . '")[0]; $user["prefs"] = $user["dragonpoints"] = []; $session = ["loggedin" => true, "user" => $user, "bufflist" => []]; $_SESSION = []; echo json_encode(' . $call . ');';
                $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
                self::assertIsResource($process);
                $running[] = [$process, $pipes];
            }
            for ($tries = 0; $tries < 300; $tries++) {
                $waiting = (int)db_query("SELECT COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND COMMAND<>'Sleep' AND INFO LIKE '%FOR UPDATE%'")[0]['n'];
                if ($waiting === count($calls)) break;
                usleep(50_000);
            }
            self::assertSame(count($calls), $waiting, 'all of them wait for the lock');
            $connection->commit();
        } finally {
            if ($connection->inTransaction()) $connection->rollBack();
            $answers = [];
            foreach ($running as [$process, $pipes]) {
                $answers[] = [(string)stream_get_contents($pipes[1]), (string)stream_get_contents($pipes[2])];
                proc_close($process);
            }
        }
        return array_map(static function (array $answer): mixed {
            self::assertSame('', $answer[1], $answer[0]);
            return json_decode($answer[0], true, 512, JSON_THROW_ON_ERROR);
        }, $answers);
    }

    /** Two staff members at the same thing: both take it down, or one keeps it while the other takes it down. One letter and one record, whoever is first. */
    public function testTwoStaffMembersAtOnce(): void
    {
        $staff = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]), $this->account('SideOther', ['superuser' => SU_EDIT_COMMENTS | SU_AUDIT_MODERATION])];
        [$author, $reporter] = [$this->account('SideAuthor'), $this->account('SideReporter')];
        $line = self::line($author, 'Rude.');
        self::report($line, $reporter);
        $take = static fn (int $id): string => "resurrection_moderate_comments(\$session, [$id], 'Why.', false)['deleted']";
        $lock = static fn (int $id): string => "SELECT acctid FROM accounts WHERE acctid=$id";
        $done = $this->atOnce($lock($author), [[$staff[0], $take($line)], [$staff[1], $take($line)]]);
        sort($done);
        self::assertSame([0, 1], $done);
        self::assertSame([1, 1], [count($this->letters()), count(db_query('SELECT modid FROM moderatedcomments'))]);
        // One keeps it: the reports are closed once, by the one who was first, and the line is down.
        $line = self::line($author, 'Rude again.');
        self::report($line, $reporter);
        [$down, $kept] = $this->atOnce("SELECT commentid FROM commentary WHERE commentid=$line", [[$staff[0], $take($line)], [$staff[1], "resurrection_reported_keep('line', $line)"]]);
        self::assertSame(1, $down);
        self::assertSame((string)$staff[$kept ? 1 : 0], (string)db_query('SELECT closed FROM commentary_reports WHERE commentid=?', true, [$line])[0]['closed']);
        self::assertSame([2, 2], [count($this->letters()), count(db_query('SELECT modid FROM moderatedcomments'))]);
        // A page: the second finds another page than it was shown.
        db_query("INSERT INTO account_pages (acctid,motto,link1) VALUES (?,'Hail','https://one.example')", true, [$author]);
        $stands = resurrection_pages_stand([$author])[$author];
        $seen = resurrection_page_seen($stands);
        self::pageReport($author, $reporter);
        $page = "(static function (): string { try { resurrection_page_take_down($author, ['motto'], 'Why.', '$seen'); return 'down'; } catch (ResurrectionPageChanged) { return 'changed'; } })()";
        $done = $this->atOnce($lock($author), [[$staff[0], $page], [$staff[1], $page]]);
        sort($done);
        self::assertSame(['changed', 'down'], $done);
        self::assertSame([3, 1], [count($this->letters()), count(db_query('SELECT modid FROM moderatedpages'))]);
        // And put back at once: once.
        $record = (int)db_query('SELECT modid FROM moderatedpages')[0]['modid'];
        $done = array_column($this->atOnce($lock($author), [[$staff[1], "resurrection_page_put_back($record)"], [$staff[1], "resurrection_page_put_back($record)"]]), 'result');
        sort($done);
        self::assertSame(['back', 'gone'], $done);
        self::assertSame([['motto' => 'Hail', 'mottoblocked' => '0']], db_query('SELECT motto,mottoblocked FROM account_pages WHERE acctid=?', true, [$author]));
        self::assertCount(4, $this->letters());
    }

    // Keeping, and a page as it was.

    public function testKeepingClosesTheReportsAndTheCopiesGo(): void
    {
        [$staff, $author, $one, $two] = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]), $this->account('SideAuthor'), $this->account('SideOne'), $this->account('SideTwo')];
        $line = self::line($author, 'x');
        $note = self::line($author, 'y', 'pet-3');
        foreach ([$one, $two] as $who) { self::report($line, $who); self::report($note, $who); self::pageReport($author, $who, '', 5, ['motto' => 'Was', 'words' => '', 'links' => []]); }
        self::signIn($staff);
        self::assertTrue(resurrection_reported_keep('line', $line));
        self::assertSame([(string)$staff], array_values(array_unique(array_column(db_query('SELECT closed FROM commentary_reports WHERE commentid=?', true, [$line]), 'closed'))));
        self::assertCount(1, db_query('SELECT commentid FROM commentary WHERE commentid=?', true, [$line]));
        self::assertTrue(resurrection_reported_keep('page', $author));
        self::assertSame([['closed' => (string)$staff, 'was' => null]], db_query('SELECT DISTINCT closed,`was` FROM account_page_reports'), 'a closed report holds no copy');
        $was = $this->everything();
        foreach ([['line', $line], ['page', $author], ['line', 4294967000], ['page', 4294967000]] as [$kind, $id]) self::assertFalse(resurrection_reported_keep($kind, $id));
        try { resurrection_reported_keep('line', $note); self::fail('A petition\'s note was kept.'); } catch (\ResurrectionCommentNotTheirs) {}
        self::assertSame($was, $this->everything());
        self::assertSame([], self::waits());
        // A page can be reported again, and waits again; no letter went.
        self::signIn($one);
        self::assertSame('reported', resurrection_page_report($author, 'Again.')['result']);
        self::signIn($staff);
        self::assertSame([['page', $author]], self::waits());
        self::assertSame([], $this->letters());
    }

    public function testAPageSaysWhatItWasWhenItWasReported(): void
    {
        $now = ['motto' => 'Now', 'words' => 'The same.', 'links' => ['https://new.example']];
        $report = static fn (?array $was): array => ['name' => 'x', 'reason' => '', 'was' => $was === null ? null : (string)json_encode($was)];
        $was = ['motto' => '`4Then <b>', 'words' => 'The same.', 'links' => ['https://old.example/a', 'https://old.example/b']];
        self::assertSame([['motto', 'Then <b>'], ['links', 'old.example/a, old.example/b']], resurrection_page_was($now, [$report($was), $report($was)]), 'once, however many reports say so');
        self::assertSame([['motto', ''], ['motto', 'Then <b>'], ['links', ''], ['links', 'old.example/a, old.example/b']], resurrection_page_was($now, [$report(['motto' => '', 'words' => 'The same.', 'links' => []]), $report($was)]), 'the oldest first');
        self::assertSame([], resurrection_page_was($now, [$report($now), $report(null)]));
        self::assertSame(['When it was reported the motto said: "Then <b>"', 'When it was reported there were no links.', 'When it was reported the links were: "old.example"', 'When it was reported there were no words.'],
            [resurrection_moderation_was('motto', 'Then <b>'), resurrection_moderation_was('links', ''), resurrection_moderation_was('links', 'old.example'), resurrection_moderation_was('words', '')]);
        // What can't be read says nothing.
        foreach (['', '{', '[]x', '"x"', '{"other":"x"}', '{"motto":1}', '{"links":"x"}', '{"links":{"a":"x"}}', '{"links":["1","2","3","4","5","6"]}', (string)json_encode(['motto' => str_repeat('x', 256)])] as $stored) self::assertNull(resurrection_page_parts_read($stored), $stored);
    }

    // Putting back.

    /** @return array<string, mixed> */
    private static function putBack(int $record): array
    {
        $state = [];
        $token = Csrf::token($state);
        return resurrection_restore_comment_said($GLOBALS['session'], $state, 'POST', $record, $token);
    }

    public function testALinePutBackTellsItsAuthor(): void
    {
        [$staff, $author] = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS | SU_AUDIT_MODERATION]), $this->account('SideAuthor')];
        $post = self::line($author, 'A post.', 'inn');
        $reply = self::line($author, 'A reply.', 'inn', $post);
        $mine = self::line($staff, 'Mine.');
        $gone = self::line(4294967000, 'Nobody\'s.');
        $was = db_query('SELECT * FROM commentary WHERE commentid>? ORDER BY commentid', true, [$this->firstLine]);
        self::signIn($staff);
        resurrection_moderate_comments($GLOBALS['session'], [$post, $reply, $mine, $gone], self::WHY, false);
        $records = array_column(db_query('SELECT commentid,modid FROM moderatedcomments'), 'modid', 'commentid');
        $inn = (string)getsetting('innname', LOCATION_INN);
        $done = self::putBack((int)$records[$reply]);
        self::assertSame("Back in its place. It answers a post that is down, so it shows once that is back. A letter tells Page SideAuthor.", resurrection_moderation_returned($done));
        self::assertSame([$author, 'Staff put back something you said', "Staff put this back:\n\n$inn: \"A reply.\"\n\nIt answers a post that isn't there, so it shows once that is back."], $this->letters()[1]);
        self::assertSame('Back in its place. A letter tells Page SideAuthor.', resurrection_moderation_returned(self::putBack((int)$records[$post])));
        self::assertSame([$author, 'Staff put back something you said', "Staff put this back:\n\n$inn: \"A post.\""], $this->letters()[2]);
        foreach ([$mine, $gone] as $line) self::assertSame('Back in its place.', resurrection_moderation_returned(self::putBack((int)$records[$line])), 'no letter to oneself, and none to nobody');
        self::assertCount(3, $this->letters());
        self::assertSame($was, db_query('SELECT * FROM commentary WHERE commentid>? ORDER BY commentid', true, [$this->firstLine]));
        // Pressed twice.
        $all = $this->everything();
        self::assertSame("Nothing was put back. It isn't in the record any more.", resurrection_moderation_returned(self::putBack((int)$records[$post])));
        self::assertSame($all, $this->everything());
    }

    public function testAPartOfAPagePutBackAndWhatIsNewSinceStays(): void
    {
        [$staff, $player] = [$this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS | SU_AUDIT_MODERATION]), $this->account('SidePlayer', ['bio' => 'I hunt.', 'biotime' => '2026-12-01 10:00:00'])];
        db_query("INSERT INTO account_pages (acctid,motto,link2,link5,banner,pinned,changed) VALUES (?,'Hail `^all','https://one.example','https://two.example','inn',0,'2026-12-01 09:00:00')", true, [$player]);
        $stands = static fn (): array => resurrection_pages_stand([$player])[$player];
        $take = static fn (array $parts): array => resurrection_page_take_down($player, $parts, 'Why.', resurrection_page_seen($stands()));
        $page = static fn (): array => db_query('SELECT motto,mottoblocked,link1,link2,banner,changed FROM account_pages WHERE acctid=?', true, [$player])[0];
        self::signIn($staff);
        self::pageReport($player, $staff);
        $take(['motto', 'words', 'links']);
        self::assertSame(['motto' => '', 'words' => '', 'links' => []], $stands());
        self::assertSame(['motto' => RESURRECTION_BIO_BLOCKED, 'mottoblocked' => '1', 'link1' => '', 'link2' => '', 'banner' => 'inn', 'changed' => '2026-12-01 09:00:00'], $page(), 'when its player wrote there last stays');
        self::assertSame([['motto' => 'Hail `^all', 'words' => 'I hunt.', 'links' => ['https://one.example', 'https://two.example']]], array_map(static fn (array $row): ?array => resurrection_page_parts_read((string)$row['parts']), db_query('SELECT parts FROM moderatedpages')));
        $record = (int)db_query('SELECT modid FROM moderatedpages')[0]['modid'];
        // Whom staff stopped, and who did it and when.
        self::assertSame([['motto', $player, 'Page SideStaff'], ['words', $player, 'Page SideStaff']], array_map(static fn (array $one): array => [$one['part'], (int)$one['account']['acctid'], $one['by']],
            array_values(array_filter(resurrection_pages_stopped(), static fn (array $one): bool => (int)$one['account']['acctid'] === $player))));
        // Everything back.
        $done = resurrection_page_put_back($record);
        self::assertSame('Back on their page. A letter tells Page SidePlayer.', resurrection_moderation_returned($done, true));
        self::assertSame(['motto' => 'Hail `^all', 'words' => 'I hunt.', 'links' => ['https://one.example', 'https://two.example']], $stands());
        self::assertSame([$player, 'Staff put back part of your page', "Staff put this back on your page:\n\nYour motto: \"Hail all\"\nYour words: \"I hunt.\"\nYour links: \"one.example, two.example\"\n\nYou can write a new motto and new words again."], $this->letters()[1]);
        self::assertSame([], db_query('SELECT modid FROM moderatedpages'));
        self::assertSame(['result' => 'gone'], resurrection_page_put_back($record), 'pressed twice');
        // New since: the motto and the links. The words come back, and what stays is still in the record.
        $take(['motto', 'words', 'links']);
        $record = (int)db_query('SELECT modid FROM moderatedpages')[0]['modid'];
        resurrection_page_let_write('motto', $player);
        resurrection_page_write($player, ['motto' => 'Another.', 'link1' => 'https://three.example']);
        $done = resurrection_page_put_back($record);
        self::assertSame('Back on their page. A letter tells Page SidePlayer. They have a new motto since, which stays. They have new links since, which stay.', resurrection_moderation_returned($done, true));
        self::assertSame(['motto' => 'Another.', 'words' => 'I hunt.', 'links' => ['https://three.example']], $stands());
        self::assertSame([['parts' => '{"motto":"Hail `^all","links":["https://one.example","https://two.example"]}']], db_query('SELECT parts FROM moderatedpages'));
        self::assertStringEndsWith("Your words: \"I hunt.\"\n\nYou can write new words again.", $this->letters()[4][2]);
        $was = $this->everything();
        self::assertSame('Nothing was put back. They have a new motto since, which stays. They have new links since, which stay.', resurrection_moderation_returned(resurrection_page_put_back($record), true));
        self::assertSame($was, $this->everything());
        // Gone since: then they come back too, and a stop goes with them.
        db_query("UPDATE account_pages SET motto=?,mottoblocked=1,link1='' WHERE acctid=?", true, [RESURRECTION_BIO_BLOCKED, $player]);
        self::assertSame('back', resurrection_page_put_back($record)['result']);
        self::assertSame(['motto' => 'Hail `^all', 'words' => 'I hunt.', 'links' => ['https://one.example', 'https://two.example']], $stands());
        // One that can't be read, and one's own page, without a letter.
        db_query("INSERT INTO moderatedpages (acctid,moderator,moddate,parts) VALUES (?,1,NOW(),'x')", true, [$player]);
        self::assertSame(['result' => 'broken'], resurrection_page_put_back((int)db_insert_id()));
        $letters = count($this->letters());
        db_query("INSERT INTO account_pages (acctid,motto) VALUES (?,'Mine')", true, [$staff]);
        self::assertFalse(resurrection_page_take_down($staff, ['motto'], 'x', resurrection_page_seen(resurrection_pages_stand([$staff])[$staff]))['told']);
        self::assertCount($letters, $this->letters());
    }

    /** What players put on their page is one list, the newest first, a page with nothing on it left out. */
    public function testPlayersPagesAreOneListTheNewestFirst(): void
    {
        $staff = $this->account('SideStaff', ['superuser' => SU_EDIT_COMMENTS]);
        $day = static fn (int $n): string => sprintf('2031-01-%02d 10:00:00', $n);
        $words = $this->account('SideWords', ['bio' => 'Words.', 'biotime' => $day(5)]);
        $both = $this->account('SideBoth', ['bio' => 'Older.', 'biotime' => $day(2)]);
        $never = $this->account('SideNever', ['bio' => 'Nobody knows when.']);
        $off = $this->account('SideOff', ['bio' => RESURRECTION_BIO_BLOCKED, 'biotime' => RESURRECTION_BIO_BLOCKED_TIME]);
        $links = $this->account('SideLinks', ['bio' => RESURRECTION_BIO_BLOCKED, 'biotime' => RESURRECTION_BIO_BLOCKED_TIME]);
        $pinned = $this->account('SidePinned');
        foreach ([[$both, 'Newer', 0, '', $day(6)], [$off, RESURRECTION_BIO_BLOCKED, 1, '', $day(9)], [$links, RESURRECTION_BIO_BLOCKED, 1, 'https://x.example', $day(3)], [$pinned, '', 0, '', null]] as [$id, $motto, $stopped, $link, $changed]) {
            db_query('INSERT INTO account_pages (acctid,motto,mottoblocked,link3,changed) VALUES (?,?,?,?,?)', true, [$id, $motto, $stopped, $link, $changed]);
        }
        foreach ([$words, $both] as $n => $who) self::pageReport($staff, $who);
        self::pageReport($both, $staff);
        self::pageReport($both, $words);
        $found = array_values(array_filter(resurrection_pages_written(), fn (array $row): bool => in_array((int)$row['account']['acctid'], $this->made, true)));
        self::assertSame([[$both, $day(6), 2], [$words, $day(5), 0], [$links, $day(3), 0], [$never, null, 0]], array_map(static fn (array $row): array => [(int)$row['account']['acctid'], $row['when'], $row['reports']], $found));
        self::assertSame(['motto' => '', 'words' => '', 'links' => ['https://x.example']], $found[2]['stands']);
        self::assertSame($pinned, (int)resurrection_pages_written($pinned)[0]['account']['acctid'], 'the one a press was refused for');
    }

    public function testWhatIsWrongWithAReason(): void
    {
        foreach (["It broke the game's rules.", str_repeat('é', 255), '`4Red'] as $why) self::assertSame('', resurrection_take_down_wrong($why));
        foreach (['', '   ', '`4', ' `4 `0 '] as $why) self::assertSame('Say why. The player reads this.', resurrection_take_down_wrong($why));
        self::assertSame('Too long. Use 255 letters at most.', resurrection_take_down_wrong(str_repeat('é', 256)));
        foreach (["a\nb", "\xff", "a\x00"] as $why) self::assertSame("That can't be read. Write it again, on one line.", resurrection_take_down_wrong($why));
    }
}
