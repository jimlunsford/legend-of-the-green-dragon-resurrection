<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;
use Resurrection\Security\MailContent;
use Resurrection\Security\GameMasterMailSender;

final class MailContentTest extends TestCase
{
    public function testSubjectAndUtf8ByteBoundaries(): void
    {
        foreach (['','hello',str_repeat('雪',255)] as $text) self::assertSame($text, MailContent::subject($text));
        self::assertSame('abc',MailContent::subject("a`n\r\nb\0\tc"));
        foreach (['', 'abc', 'abcd', 'abcdef'] as $text) self::assertSame(substr($text,0,4),MailContent::body($text,4));
        self::assertSame("a\nb\nc\nd\ne",MailContent::body("a\r\nb\rc\nd`ne",100));
        self::assertSame('雪',MailContent::body('雪雪',5));
        self::assertSame(chr(92),MailContent::body(chr(92),1024));
        foreach ([str_repeat('x',256),str_repeat('雪',256),"\xff",[]] as $bad) {
            try { MailContent::subject($bad); self::fail('Invalid subject accepted'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        foreach ([0,-1,65536] as $bad) {
            try { MailContent::body('text',$bad); self::fail('Invalid limit accepted'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
    }
    public function testTranslationBusinessSchemaAndPlainPayload(): void
    {
        foreach ([['hello'],['%s %d %.2f %%','name',2,1.5],['%s',true]] as $valid) {
            self::assertSame($valid,MailContent::translated($valid));
            self::assertSame($valid,MailContent::stored(serialize($valid)));
        }
        foreach ([[],['x'=>1],[1],['%s',[]],['%s',new \stdClass],['%s',null],['%s',INF],['%s'],['bad %q',1],['plain',1],['%999999s','x'],array_fill(0,34,'x')] as $bad) {
            try { MailContent::translated($bad); self::fail('Invalid translation accepted'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        self::assertNull(MailContent::stored('a:1:{i:0;a:0:{}}'));
        $literal='a:1:{i:0;s:5:"hello";}';
        self::assertSame($literal,MailContent::subject($literal));
        self::assertSame($literal,MailContent::body($literal,1024));
    }
    /** Remaining legacy System callers: fixed formats, scalar arguments, worst-case persisted values. */
    public function testLegacySystemCallerEnvelopesFitStorage(): void
    {
        require_once __DIR__.'/../../lib/nltoappon.php';
        $name=str_repeat("\u{1F409}",60); // accounts.name VARCHAR(60), four-byte characters
        $reminder="`&Did you remember to read the description of the clan of your choice before applying?  Note that some clans may have requirements that you have to fulfill before you can become a member.  If you are not accepted into the clan of your choice anytime soon, it may be because you have not fulfilled these requirements.  For your convenience, the description of the clan you are applying to is reproduced below.`n`n`c`#%s`@ <`^%s`@>`0`c`n%s";
        $subjects=[['`)You have been haunted'],['`@Clan App: `&%s`0',$name],['Clan Application Reminder'],['`$Clan Withdraw: `&%s`0',$name],
            ['`^You have received a money transfer!`0'],['Your bio has been blocked'],['Your bio has been unblocked'],['Donation Point Added'],['Donation Points Added']];
        $bodies=[['`)You have been haunted by `&%s`).',$name],
            ['`^You have a new clan applicant!  `&%s`^ has completed a membership application for your clan!',$name],
            // clan_motd.php stores at most 4096 description bytes; newline expansion doubles them.
            [$reminder,str_repeat("\u{1F409}",255),str_repeat("\u{1F409}",5),nltoappon(str_repeat("\n",4096))],
            ['`^One of your clan members has resigned their membership.  `&%s`^ has surrendered their position within your clan!',$name],
            ['`&%s`6 has transferred `^%s`6 gold to your bank account!',$name,PHP_INT_MAX],
            ['The system administrators have decided that your bio entry is inappropriate, so it has been blocked.`n`nIf you wish to appeal this decision, you may do so with the petition link.'],
            ['The system administrators have decided to unblock your bio.  You can once again enter a bio entry.'],
            ['`2You have received a donation point for %s.',str_repeat('雪',21000)],
            ['`2You have received %d donation points for %s.','2147483647',str_repeat('雪',21000)]];
        foreach ($subjects as $subject) self::assertLessThanOrEqual(255,mb_strlen(serialize(MailContent::translated($subject)),'UTF-8'));
        foreach ($bodies as $body) self::assertLessThanOrEqual(65535,strlen(serialize(MailContent::translated($body))));
        self::assertSame('',nltoappon((string)null)); // New clans have a NULL description and receive no reminder.
        foreach ([[$reminder,'Clan','PRB',null],['`2You have received a donation point for %s.',['reason']]] as $bad) {
            try { MailContent::translated($bad); self::fail('Unsupported legacy argument accepted'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
    }
    public function testStrictTransportAndSenderClasses(): void
    {
        MailContent::transport('to=A&body=O%27Reilly', ['to'=>'A','body'=>"O'Reilly"], ['to','body']);
        self::assertSame(42,MailContent::id('42')); self::assertSame(0,MailContent::id(0,true));
        foreach (['0',0,-1,'1e2','System','01','4294967296',[],false,1.5] as $bad) {
            try { MailContent::id($bad); self::fail('Invalid account accepted'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        foreach (['to=a&to=b','to[]=x','to.x=x','to%20x=x','msgfrom=0','to','to=x;body=y'] as $raw) {
            try { MailContent::transport($raw,['to'=>'b'],['to']); self::fail('Malformed transport accepted'); }
            catch (\InvalidArgumentException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        $gm=['acctid'=>7,'superuser'=>SU_IS_GAMEMASTER,'locked'=>0];
        self::assertSame('Ramius',GameMasterMailSender::resolve($gm,'Ramius')->label);
        foreach (['System','`^System','0','1','1e2','1foo','',"bad\nlabel",'<img>',str_repeat('a',256)] as $label) {
            try { GameMasterMailSender::resolve($gm,$label); self::fail('Invalid display identity'); }
            catch (\DomainException $e) { self::assertNotEmpty($e->getMessage()); }
        }
        $gm['superuser']=0;
        $this->expectException(\DomainException::class); GameMasterMailSender::resolve($gm,'Ramius');
    }

    /**
     * A player's own words are never cut (maintenance task 70): over() says by how many letters they are over the cap, which
     * counts bytes. A letter is what a reader sees as one.
     */
    public function testOver(): void
    {
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"; // one picture of three people: 18 bytes
        foreach ([['', 5, 0], ['12345', 5, 0], ['123456', 5, 1], [str_repeat('x', 1500), 1024, 476], ['éé', 4, 0], ['ééé', 4, 1], ['ééé', 5, 1], ["e\u{301}e\u{301}", 5, 1],
            [$family, 18, 0], [$family, 17, 1], ['ab' . $family . 'cd', 20, 2], ['ab' . $family . 'cd', 19, 3], ["a\r\nb", 3, 0], ['a`nb', 3, 0], ["a\r\nb", 2, 1]] as [$words, $limit, $over]) {
            self::assertSame($over, MailContent::over($words, $limit), json_encode([$words, $limit]));
            // What is left once that many are gone fits, and one more letter would not.
            if ($over > 0) {
                preg_match_all('/\X/u', str_replace(["\r\n", '`n'], "\n", $words), $letters);
                self::assertSame(0, MailContent::over(implode('', array_slice($letters[0], 0, -$over)), $limit));
                self::assertGreaterThan(0, MailContent::over(implode('', array_slice($letters[0], 0, count($letters[0]) - $over + 1)), $limit));
            }
        }
        $this->expectException(\DomainException::class);
        MailContent::over("a\x01", 5);
    }

    /**
     * The one count of letters (maintenance task 73): a letter's, a petition's and the words on a player's page, each with its own
     * limit, in bytes or in characters. A row of emoji is as many letters, with the PCRE2 10.42 of Debian 12 and Ubuntu 24.04 too,
     * whose \X takes it for one.
     */
    public function testLettersOver(): void
    {
        $characters = static fn (string $text): int => mb_strlen($text, 'UTF-8');
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"; // 18 bytes, 5 characters
        $england = "\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}"; // 28 bytes, 7 characters
        $rows = [
            // The text, a limit in bytes and the letters over it, a limit in characters and the letters over that.
            'plain' => ['abcdef', 4, 2, 4, 2], 'accents' => ['éééé', 5, 2, 3, 1], 'an accent of its own' => ["ae\u{301}", 2, 1, 2, 1], 'line ends' => ["a\r\nb\r\nc", 4, 2, 4, 2],
            'emoji' => ["\u{1F409}\u{1F600}\u{1F600}\u{1F600}", 8, 2, 2, 2], 'families' => [$family . $family, 35, 1, 9, 1], 'families, none fits' => [$family . $family, 17, 2, 4, 2],
            'flags' => ["\u{1F1E9}\u{1F1EA}\u{1F1EB}\u{1F1F7}", 8, 1, 2, 1], 'skin tones' => ["\u{1F44D}\u{1F3FD}\u{1F44D}\u{1F3FD}", 8, 1, 3, 1], 'hearts' => ["\u{2764}\u{FE0F}\u{2764}\u{FE0F}", 6, 1, 2, 1],
            'flags of tags' => [$england . $england, 28, 1, 13, 1], 'trade marks' => ["\u{2122}\u{2122}\u{2122}", 3, 2, 1, 2], 'exclamations' => ["\u{203C}\u{FE0F}\u{2049}\u{FE0F}", 6, 1, 2, 1],
            'keycaps' => ["1\u{FE0F}\u{20E3}2\u{FE0F}\u{20E3}", 7, 1, 3, 1], 'words between' => ["ab\u{1F600}\u{1F600}cd", 6, 3, 3, 3], 'it fits' => ["\u{1F600}a", 5, 0, 2, 0],
        ];
        foreach ($rows as $name => [$text, $bytes, $overbytes, $most, $over]) {
            self::assertSame([$overbytes, $over], [MailContent::lettersOver($text, $bytes), MailContent::lettersOver($text, $most, $characters)], $name);
            // A letter's line ends are one byte each as it is stored.
            self::assertSame($name === 'line ends' ? 1 : $overbytes, MailContent::over($text, $bytes), $name . ', a letter');
        }
        // A long one is counted whole, and fast: a letter of 60,000 emoji and a petition pressed full.
        self::assertSame(60000 - 256, MailContent::over(str_repeat("\u{1F409}", 60000), 1024));
        self::assertSame(300000 - 4096, MailContent::lettersOver(str_repeat('x', 300000), 4096));
        self::assertSame(1, MailContent::lettersOver('a' . str_repeat("\u{301}", 5000), 255, $characters), 'one letter, however long');
    }

    /** Nothing else in the game counts the letters of a text that is too long. */
    public function testThereIsOneCountOfLetters(): void
    {
        $counts = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator('.', \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', 'tests', '.git', 'docs', '.phpstan-cache'], true))) as $file) {
            if ($file->getExtension() === 'php' && preg_match('/\\\\X|1F1E5/', (string)file_get_contents($file->getPathname())) === 1) $counts[] = ltrim($file->getPathname(), './');
        }
        self::assertSame(['src/Security/MailContent.php'], $counts);
    }

    public function testReadableAndAnswered(): void
    {
        self::assertSame("a\tb\nc", MailContent::readable("a\tb\n\x00c\x07"));
        self::assertSame('caf?', MailContent::readable("caf\xc3"));
        foreach (["\n\nTheirs" => true, "\r\nTheirs" => true, 'Theirs' => false, ' Theirs' => false, '' => false] as $text => $answered) self::assertSame($answered, MailContent::answered((string)$text));
    }
}
