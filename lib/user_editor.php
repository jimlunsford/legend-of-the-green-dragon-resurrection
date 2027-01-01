<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/admin_authority.php';
require_once __DIR__ . '/names.php';
require_once __DIR__ . '/../src/Security/Passwords.php';

/** A field the staff member changed was changed underneath since their page was made: the whole save is refused. */
final class ResurrectionFieldChanged extends DomainException {
    public function __construct(public readonly string $field) { parent::__construct('Field changed underneath: ' . $field); }
}

/** A name with its title is longer than the column that holds both. */
final class ResurrectionNameTooLong extends InvalidArgumentException {}

/**
 * The way on from a refusal under an account. A petition's number stays with it.
 * @return array{0: string, 1: string}
 */
function resurrection_user_editor_way(int $userid, string $returnpetition): array {
    return ['Back to the Account', "user.php?op=edit&userid=$userid$returnpetition"];
}

/** The way on when the account itself is gone. */
const RESURRECTION_ACCOUNTS_WAY = ['Back to Accounts', 'user.php'];

/**
 * Spend a form's one-use token, as resurrection_consume_action() does, with the way back to the account it was for.
 * @param array{0: string, 1: string} $way
 */
function resurrection_user_editor_spend(string $scope, string $context, array $way): void {
    resurrection_require_post();
    try { \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
}

/**
 * The editor's layout with the choices the game has now: the mounts, the specialties and the clan ranks, with what modules
 * add to them, and the clans.
 * @return array<array-key, mixed>
 */
function resurrection_user_editor_userinfo(int $userid, int $editor): array {
    $mounts = '0,' . translate_inline('None');
    foreach (db_query('SELECT mountid,mountname,mountcategory FROM ' . db_prefix('mounts') . ' ORDER BY mountcategory') as $row) {
        $mounts .= ",{$row['mountid']},{$row['mountcategory']}: " . color_sanitize($row['mountname']);
    }
    $enum = '';
    foreach (modulehook('specialtynames', ['' => translate_inline('Undecided')]) as $key => $name) {
        if ($enum) $enum .= ',';
        $enum .= "$key,$name";
    }
    //Inserted for v1.1.0 Dragonprime Edition to extend clan possibilities
    $ranks = [CLAN_APPLICANT => '`!Applicant`0', CLAN_MEMBER => '`#Member`0', CLAN_OFFICER => '`^Officer`0', CLAN_LEADER => '`&Leader`0', CLAN_FOUNDER => '`$Founder'];
    $ranks = modulehook('clanranks', ['ranks' => $ranks, 'clanid' => null, 'userid' => $userid])['ranks'];
    $rankstring = '';
    foreach ($ranks as $rankid => $rankname) {
        if ($rankstring != '') $rankstring .= ',';
        $rankstring .= $rankid . ',' . sanitize($rankname);
    }
    // Maintenance task 21: every field posts under its 1.1.2 name; the beta field is gone, and the stored values are text.
    $userinfo = resurrection_user_editor_layout($editor, $mounts, $enum, $rankstring);
    foreach (db_query('SELECT clanid,clanname,clanshort FROM ' . db_prefix('clans') . ' ORDER BY clanshort') as $row) {
        $userinfo['clanid'] .= ",{$row['clanid']},<{$row['clanshort']}> {$row['clanname']}";
    }
    return $userinfo;
}

/**
 * The editable fields of the historical $userinfo list: key => type, options, bitfield mask. Titles and
 * viewonly fields are not editable. A `hidden` title (edittitles off) still posts its value, as in 1.1.2.
 * @param array<array-key, mixed> $userinfo
 * @return array<string, array{type: string, options: list<string>, mask: int}>
 */
function resurrection_user_editor_schema(array $userinfo): array {
    $schema = [];
    foreach ($userinfo as $key => $declaration) {
        if (!is_string($key)) continue;
        if (is_array($declaration)) $declaration = $declaration[0];
        $parts = explode(',', (string)$declaration);
        $type = trim($parts[1] ?? '');
        if ($type === 'viewonly' || $type === 'viewlist') continue;
        $field = ['type' => $type, 'options' => [], 'mask' => 0];
        if ($type === '' || $type === 'hidden') {
            $field['type'] = 'text';
        } elseif ($type === 'enum' || $type === 'enumpretrans') {
            $field['type'] = 'enum';
            for ($i = 2; $i < count($parts); $i += 2) $field['options'][] = $parts[$i];
        } elseif ($type === 'bitfield') {
            $field['mask'] = (int)($parts[2] ?? 0);
        } elseif (!in_array($type, ['int', 'bool', 'password'], true)) {
            throw new DomainException('Unsupported user field declaration: ' . $key);
        }
        $schema[$key] = $field;
    }
    return $schema;
}

/**
 * Column limits of the accounts table, so a value that strict SQL would refuse is refused before any write.
 * @return array<string, array{type: string, unsigned: bool, length: int|null, nullable: bool}>
 */
function resurrection_user_editor_columns(): array {
    $columns = [];
    $rows = db_query('SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', true, [db_prefix('accounts')]);
    foreach ($rows as $row) {
        $columns[$row['COLUMN_NAME']] = ['type' => strtolower($row['DATA_TYPE']), 'unsigned' => str_contains(strtolower($row['COLUMN_TYPE']), 'unsigned'),
            'length' => $row['CHARACTER_MAXIMUM_LENGTH'] === null ? null : (int)$row['CHARACTER_MAXIMUM_LENGTH'], 'nullable' => $row['IS_NULLABLE'] === 'YES'];
    }
    return $columns;
}

/**
 * The most of a field that staff can give an account, where its column holds more than a player can use (maintenance task 91): with more than 2147483647 gold or
 * gems every action of theirs is refused (lib/player_mutation.php). It is what staff can put on one player's head in bounties, for the same reason (Dag's
 * DAG_STAFF_BOUNTY_MOST): it leaves room for what the player earns.
 */
const RESURRECTION_USER_EDITOR_MOST = ['gold' => 1000000000, 'gems' => 1000000000];

/**
 * A posted field value checked against its descriptor and its column, and against $most, a lower top than the column's. Returns the value to store.
 * @param array{type: string, options: list<string>, mask: int} $field
 * @param array{type: string, unsigned: bool, length: int|null, nullable: bool}|null $column
 */
function resurrection_user_editor_value(array $field, ?array $column, mixed $value, ?int $most = null): string|int|null {
    if (!is_string($value) || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) throw new InvalidArgumentException('Invalid account field.');
    if ($field['type'] === 'password') {
        if ($value !== '') \Resurrection\Security\Passwords::hash($value);
        return $value;
    }
    if ($column === null) throw new InvalidArgumentException('Unknown account column.');
    $integer = [
        'tinyint' => [-128, 127, 255], 'smallint' => [-32768, 32767, 65535], 'mediumint' => [-8388608, 8388607, 16777215],
        'int' => [-2147483648, 2147483647, 4294967295], 'bigint' => [PHP_INT_MIN, PHP_INT_MAX, PHP_INT_MAX],
    ][$column['type']] ?? null;
    if ($field['type'] === 'bool' && !in_array($value, ['0', '1'], true)) throw new InvalidArgumentException('Invalid boolean.');
    if ($field['type'] === 'enum' && !in_array($value, $field['options'], true)) throw new InvalidArgumentException('Invalid choice.');
    if ($field['type'] === 'int' && $integer === null) throw new InvalidArgumentException('Not an integer column.');
    if ($integer !== null) {
        if (!preg_match('/\A-?(?:0|[1-9][0-9]*)\z/', $value)) throw new InvalidArgumentException('Invalid number.');
        $number = filter_var($value, FILTER_VALIDATE_INT);
        $min = $column['unsigned'] ? 0 : $integer[0];
        $max = $most ?? ($column['unsigned'] ? $integer[2] : $integer[1]);
        if ($number === false || $number < $min || $number > $max) throw new InvalidArgumentException('Number out of range.');
        return $number;
    }
    if ($column['type'] === 'datetime' || $column['type'] === 'date') {
        if ($value === '' && $column['nullable']) return null;
        $format = $column['type'] === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($date === false || $date->format($format) !== $value || (int)$date->format('Y') < 1000) throw new InvalidArgumentException('Invalid date.');
        return $value;
    }
    $limit = $column['length'] ?? 0;
    if (!in_array($column['type'], ['varchar', 'char', 'text', 'tinytext', 'mediumtext'], true)) throw new InvalidArgumentException('Unsupported column.');
    if (in_array($column['type'], ['text', 'tinytext', 'mediumtext'], true) ? strlen($value) > $limit : mb_strlen($value, 'UTF-8') > $limit) throw new InvalidArgumentException('Text too long.');
    return $value;
}

/**
 * The posted superuser checkboxes: the hidden `[0]` plus one key per single bit, each with the value 1.
 * 1.1.2 added the keys of every truthy entry.
 */
function resurrection_user_editor_bits(mixed $value): int {
    if (!is_array($value)) throw new InvalidArgumentException('Invalid privileges.');
    $bits = 0;
    foreach ($value as $bit => $checked) {
        if ($checked !== '1' || !is_int($bit) || $bit < 0 || $bit > 0x80000000 || ($bit & ($bit - 1)) !== 0) throw new InvalidArgumentException('Invalid privileges.');
        $bits += $bit;
    }
    return $bits;
}

/**
 * The 1.1.2 superuser rules, unchanged: strip requested flags the editor cannot set (flags the account
 * already holds may stay), then put back the account's flags the editor cannot set. A megauser sets all.
 */
function resurrection_user_editor_superuser(int $requested, int $old, int $editor): int {
    $all = $editor & SU_MEGAUSER ? 0xFFFFFFFF : 0;
    //strip off an attempt to set privs that the user doesn't
    //have authority to set.
    $stripfield = ($old | $editor | SU_ANYONE_CAN_SET | $all);
    $value = $requested & $stripfield;
    //put back on privs that the user used to have but the
    //current user can't set.
    $unremovable = ~ ($editor | SU_ANYONE_CAN_SET | $all);
    $filteredunremovable = $old & $unremovable;
    return $value | $filteredunremovable;
}

/**
 * The flags the editor offers (maintenance task 15; the table of every flag is in docs/history/maintenance/MAINT15-20261203.md): only the
 * flags something in this code checks, each named by what it opens now, in the staff shell's groups. Not offered:
 * SU_EDIT_PAYLOG (the payment log is removed), SU_VIEW_SOURCE (the source viewer is removed), SU_EDIT_RIDDLES (no
 * riddle editor ships), SU_SHOW_PHPNOTICE (nothing reads it), SU_EDIT_ITEMS (it opens only a loot editor, which does
 * not ship) and the bits no flag defines. Labels hold no comma: the showform() declaration is comma separated.
 * @return array<string, array<int, string>> group => [flag => what it opens]
 */
function resurrection_user_editor_flag_groups(): array {
    return [
        'Every flag' => [SU_MEGAUSER => 'Megauser: may set and clear every flag here and always has Accounts; runs the web upgrade; sees the update notice; sets how a creature fights'],
        'Players' => [
            SU_EDIT_USERS => 'Accounts and bans and titles; the ban from moderation; bounties and drinks',
            SU_EDIT_PETITIONS => 'Petitions',
            SU_EDIT_COMMENTS => 'Moderation and bios and rude words; delete any comment',
            SU_MODERATE_CLANS => 'Moderate the clan halls\' comments',
            SU_AUDIT_MODERATION => 'Moderation audit: see and restore deleted comments',
            SU_EDIT_DONATIONS => 'Contributor Points',
            SU_POST_MOTD => 'Message of the Day',
            SU_IS_GAMEMASTER => 'Post comments and send mail as the game master',
        ],
        'World' => [
            SU_EDIT_CREATURES => 'Creatures and masters and taunts',
            SU_RAW_SQL => 'How a creature fights (its page in Creatures)',
            SU_EDIT_EQUIPMENT => 'Weapons and armor',
            SU_EDIT_MOUNTS => 'Mounts and companions',
        ],
        'Game and Records' => [
            SU_EDIT_CONFIG => 'Settings and web maintenance and account mail; game log and stats and referring sites',
            SU_MANAGE_MODULES => 'Modules',
            SU_IS_TRANSLATOR => 'Texts to translate; a T beside every text while it is turned on',
        ],
        'Staff and testing' => [
            SU_GIVE_GROTTO => 'Staff Home and Staff Chat for an account with no other staff flag',
            SU_INFINITE_DAYS => 'A New Day link in the village and the Shades and the news',
            SU_DEVELOPER => 'Developer tools in play: force an event; abort a fight; god mode and restart in the dragon fight',
            SU_DEBUG_OUTPUT => 'Debug output at the foot of every page',
            SU_OVERRIDE_YOM_WARNING => 'No staff warning for players who write to this account',
            SU_NEVER_EXPIRE => 'The account never expires',
        ],
    ];
}

/** Every flag the editor offers. */
function resurrection_user_editor_offered_flags(): int {
    $offered = 0;
    foreach (resurrection_user_editor_flag_groups() as $flags) foreach (array_keys($flags) as $flag) $offered |= $flag;
    return $offered;
}

/**
 * The bits the editor does not offer: their stored values stay as they are, whatever a save posts (maintenance task
 * 15; until then only SU_EDIT_PAYLOG and SU_VIEW_SOURCE). Nobody can set or clear one here.
 */
function resurrection_user_editor_hidden_flags(): int {
    return 0xFFFFFFFF & ~resurrection_user_editor_offered_flags();
}

/**
 * The Staff flags tab's field (Superuser Flags until maintenance task 21): the rule the editor applies (resurrection_user_editor_superuser(), unchanged from
 * 1.1.2), the offered flags in their groups (a 0 entry is a group heading, lib/showform.php) and what * means. The
 * mask is 1.1.2's: the flags this editor can change; the others show greyed out. Since maintenance task 22 the rule and
 * what * means are the row's one line of help, as every other row's is (task 15 wrote them as two italic notes).
 */
function resurrection_user_editor_flag_field(int $editor): string {
    $comma = static fn(string $text): string => str_replace(',', '&#44;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $help = resurrection_user_editor_label('Staff flags', 'You can turn a flag on or off only if you hold it yourself, or if it is one that anyone with this page may set (the New Day link, debug output and the staff warning in mail). A megauser can set every flag. The others are greyed out, and a save leaves them as they are. * An account that holds a flag marked * is left out of the Hall of Fame and never expires.');
    $declaration = $help . ',bitfield,' . ($editor | SU_ANYONE_CAN_SET | ($editor & SU_MEGAUSER ? 0xFFFFFFFF : 0));
    foreach (resurrection_user_editor_flag_groups() as $group => $flags) {
        $declaration .= ',0,' . $comma(translate_inline($group));
        foreach ($flags as $flag => $label) {
            $declaration .= ',' . $flag . ',' . $comma(translate_inline($label)) . (($flag & SU_HIDE_FROM_LEADERBOARD) ? ' *' : '');
        }
    }
    return $declaration;
}

/**
 * A label for the account editor's showform() layout (maintenance task 21): the label and its one line of help, each
 * translated, escaped and with its commas written as &#44; (the declaration is comma separated). showform() shows the
 * help under the label, outside the <label> element. `$after` is already escaped text that follows the label (the
 * name of the overlord of death, a setting).
 */
function resurrection_user_editor_label(string $label, ?string $help = null, string $after = ''): string {
    $text = static fn(string $words): string => str_replace(',', '&#44;', htmlspecialchars(translate_inline($words), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    return $text($label) . $after . ($help === null ? '' : "<span class='rz-form-help'>" . $text($help) . '</span>');
}

/**
 * The account editor's tabs and fields (maintenance task 21; the table, with 1.1.2's labels, is in
 * docs/history/maintenance/MAINT21-20261204.md). Every field that posted in 1.1.2 posts under the same name with the same values; the beta
 * field is gone (its column stays, and a save refuses it); "Specialty", a tab of one field, sits on Stats beside Race.
 * Each help line was checked against what the code does with the field. The stored values (and the other fields no one
 * edits) are "viewlist" rows: text, never a field that posts. user_edit.php fills in what they show.
 *
 * @param int $editor the staff member's flags
 * @param string $mounts the mount choices ("0,None,id,name..."), $specialties the specialty choices, $ranks the clan ranks
 * @return array<array-key, mixed> the showform() layout
 */
function resurrection_user_editor_layout(int $editor, string $mounts, string $specialties, string $ranks): array {
    $l = 'resurrection_user_editor_label';
    $overlord = ' ' . str_replace(',', '&#44;', htmlspecialchars((string)getsetting('deathoverlord', '`$Ramius'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '`0';
    return [
        $l('Account') . ',title',
        'acctid' => $l('Account ID') . ',viewlist',
        'login' => $l('Login name', 'The name the player signs in with.'),
        'newpassword' => $l('New password', 'Leave it empty to keep the password. A new password signs the account out of every session.') . ',password',
        'emailaddress' => $l('Email address', 'A new address here starts unconfirmed.'),
        'emailconfirmed' => $l('Address confirmed') . ',viewlist',
        'locked' => $l('Locked', 'Yes: the account cannot sign in, is signed out on its next page, and is left out of the player lists, mail, bank transfers and player fights.') . ',bool,radio',
        'banoverride' => $l('Never stopped by a ban', 'Yes: a ban on the address or computer the account uses does not stop it. An account with a staff flag (other than the New Day link, debug output or never expires) is never stopped either.') . ',bool,radio',
        'referer' => $l('Referred by', 'The account ID of the player who referred this one; 0 for nobody. Only staff with the Contributor Points flag can change it.')
            . (($editor & SU_EDIT_DONATIONS) ? ',int' : ',viewlist'),
        'refererawarded' => $l('Referral reward given', 'Yes once the referring player has had their referral points: when this character first reached the referral level or killed the dragon.') . ',viewlist',

        $l('Character') . ',title',
        'name' => $l('Character name', 'The name alone. Its title is added in front of it.'),
        'title' => $l('Dragon kill title', 'Given at each dragon kill. It stands in front of the name while there is no custom title.') . (getsetting('edittitles', 1) ? '' : ',hidden'),
        'ctitle' => $l('Custom title', 'When set, it stands in front of the name instead of the dragon kill title.'),
        'sex' => $l('Sex') . ',enum,0,Male,1,Female',
        'age' => $l('Age in days', 'One more each new day; back to 0 at each dragon kill.') . ',int',
        'dragonkills' => $l('Dragon kills') . ',int',
        'dragonage' => $l('Age at the last dragon kill', 'The age in days the character had when it last killed the dragon. The Hall of Fame shows it.') . ',int',
        'bestdragonage' => $l('Fewest days to a dragon kill', 'The lowest age at any dragon kill; the Hall of Fame ranks by it. 0 until the first kill.') . ',int',
        'pk' => $l('Has attacked another player', 'A new character is safe from other players for its first days and its first experience (the PvP immunity settings), but only while this is No.') . ',bool,radio',
        'bio' => $l('Bio', 'The text on the character\'s bio page.'),

        $l('Stats') . ',title',
        'level' => $l('Level') . ',int',
        'race' => $l('Race', 'Human, Elf, Dwarf or Troll. Empty makes the player choose one at their next new day.'),
        'specialty' => $l('Specialty', 'Undecided makes the player choose one at their next new day.') . ',enumpretrans,' . $specialties,
        'experience' => $l('Experience') . ',int',
        'hitpoints' => $l('Hitpoints', 'The character\'s hitpoints now.') . ',int',
        'maxhitpoints' => $l('Maximum hitpoints') . ',int',
        'turns' => $l('Turns left today', 'Forest fights the character can still take today. Each new day sets them again.') . ',int',
        'playerfights' => $l('Player fights left today', 'Each new day sets them again.') . ',int',
        'attack' => $l('Attack', 'Includes the damage of the weapon.') . ',int',
        'defense' => $l('Defense', 'Includes the defense of the armor.') . ',int',
        'spirits' => $l('Spirits', 'Shown on the stats panel only. Each new day draws it again and adds it to that day\'s turns; a resurrection sets Resurrected.')
            . ',enum,-6,Resurrected,-2,Very Low,-1,Low,0,Normal,1,High,2,Very High',
        'resurrections' => $l('Resurrections', 'How many times the character has been resurrected.') . ',int',
        'location' => $l('Location', 'The name of the place the character is in.'),

        $l('While dead') . ',title',
        'deathpower' => $l('Favor with', 'Earned in graveyard fights. 100 buys a resurrection, 25 a haunting, and restoring soul points costs some.', $overlord) . ',int',
        'gravefights' => $l('Torments left today', 'Graveyard fights left today. Each new day sets them again.') . ',int',
        'soulpoints' => $l('Soul points', 'Hitpoints while dead, for graveyard fights. Each new day sets them to 50 + 5 × level.') . ',int',

        $l('Gold and gear') . ',title',
        'gems' => $l('Gems') . ',int',
        'gold' => $l('Gold in hand') . ',int',
        'goldinbank' => $l('Gold in the bank', 'Below 0 is a debt to the bank.') . ',int',
        'transferredtoday' => $l('Transfers received today', 'Bank transfers this character has received today. At the daily limit it can receive no more; back to 0 each new day.') . ',int',
        'amountouttoday' => $l('Gold sent today', 'Gold this character has sent by bank transfer today, against its daily limit (level × the transfer setting). Back to 0 each new day.') . ',int',
        'weapon' => $l('Weapon'),
        'weapondmg' => $l('Weapon damage') . ',int',
        'weaponvalue' => $l('Weapon price', 'What the character paid; the trade-in at the shop is based on it.') . ',int',
        'armor' => $l('Armor'),
        'armordef' => $l('Armor defense') . ',int',
        'armorvalue' => $l('Armor price', 'What the character paid; the trade-in at the shop is based on it.') . ',int',

        $l('Daily and personal') . ',title',
        'charm' => $l('Charm') . ',int',
        'seendragon' => $l('Has sought the dragon today', 'Yes once the character (at level 15) has gone to seek the Green Dragon today; it cannot go again until the next new day.') . ',bool,radio',
        'seenmaster' => $l('Has challenged the master today', 'Yes once the character has challenged its master at the training ground today; a win sets it back to No. While it is Yes, the character cannot challenge again until the next new day.') . ',bool,radio',
        'hashorse' => $l('Mount') . ',enumpretrans,' . $mounts,
        'fedmount' => $l('Mount fed today', 'Yes once the mount has been fed at the stables today.') . ',bool,radio',
        'boughtroomtoday' => $l('Paid for an inn room today', 'Yes once the character has paid for a room today; another room that day costs nothing.') . ',bool,radio',
        'marriedto' => $l('Married to', '0: not married. 4294967295: the inn\'s barmaid (for a male character) or bard. Any other number: the account ID of the player character they married. Only a megauser can change it.')
            . (($editor & SU_MEGAUSER) ? ',int' : ',viewlist'),

        $l('Clan') . ',title',
        'clanid' => $l('Clan') . ',enumpretrans,0,' . translate_inline('None'),
        'clanrank' => $l('Rank') . ',enum,' . $ranks,
        'clanjoindate' => $l('Joined on', 'The date and time, as YYYY-MM-DD HH:MM:SS; empty when not in a clan.'),

        $l('Staff flags') . ',title',
        // Maintenance task 15: only the flags something checks, named by what they open now.
        'superuser' => resurrection_user_editor_flag_field($editor),

        $l('Records and stored values') . ',title',
        'regdate' => $l('Signed up on') . ',viewlist',
        'laston' => $l('Last on (server time)') . ',viewlist',
        'lasthit' => $l('Last new day (UTC)') . ',viewlist',
        'lastmotd' => $l('Last message of the day read', 'The date of the newest message of the day the player has seen.') . ',viewlist',
        'lastip' => $l('Last IP address') . ',viewlist',
        'uniqueid' => $l('Computer ID', 'The ID the game\'s cookie gave the player\'s browser; a ban can match it.') . ',viewlist',
        'gentime' => $l('Page build time', 'How long the server has spent building this account\'s pages in all.') . ',viewlist',
        'gentimecount' => $l('Pages viewed') . ',viewlist',
        'allowednavs' => $l('Allowed links', 'The links the player may follow from the page they are on.') . ',viewlist',
        'dragonpoints' => $l('Dragon points spent') . ',viewlist',
        'bufflist' => $l('Buffs') . ',viewlist',
        'prefs' => $l('Preferences') . ',viewlist',
        'donationconfig' => $l('Contributor point purchases', 'Kept for modules; nothing in the shipped game writes it.') . ',viewlist',

        $l('Companions and fight') . ',title',
        'companions' => $l('Companions') . ',viewlist',
        'badguy' => $l('Fight in progress') . ',viewlist',
    ];
}

/** The posted flags with each hidden flag as the account already has it, so a save never changes a hidden bit. */
function resurrection_user_editor_keep_hidden(int $requested, int $old): int {
    $hidden = resurrection_user_editor_hidden_flags();
    return ($requested & ~$hidden) | ($old & $hidden);
}

/**
 * What the edit form showed for each field, as showform() renders it: the name without its title, the
 * selected yes/no or choice (the browser selects the first option when none matches), an empty password.
 * @param array<string, array{type: string, options: list<string>, mask: int}> $schema
 * @param array<string, mixed> $row
 * @return array<string, string|int>
 */
function resurrection_user_editor_displayed(array $schema, array $row): array {
    $shown = [];
    foreach ($schema as $key => $field) {
        $value = $row[$key] ?? null;
        $shown[$key] = match ($field['type']) {
            'password' => '',
            'bool' => $value == 1 ? '1' : '0',
            'bitfield' => (int)$value,
            'enum' => (static function () use ($field, $value): string {
                $selected = $field['options'][0] ?? '';
                foreach ($field['options'] as $option) if ($value !== null && $value == $option) $selected = $option;
                return $selected;
            })(),
            default => $key === 'name' ? get_player_basename($row) : (string)$value,
        };
    }
    return $shown;
}

/**
 * The stored values the edit form was built from. The form's intent is bound to them.
 * @param array<string, array{type: string, options: list<string>, mask: int}> $schema
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function resurrection_user_editor_snapshot(array $schema, array $row): array {
    $snapshot = ['acctid' => (string)$row['acctid']];
    foreach ($schema as $key => $field) if (array_key_exists($key, $row)) $snapshot[$key] = $row[$key] === null ? null : (string)$row[$key];
    return $snapshot;
}

/** @param array<string, mixed> $snapshot */
function resurrection_user_editor_context(array $snapshot): string {
    return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * 1.1.2's `returnpetition`: a petition ID carried through the editor's links. Only a positive integer.
 */
function resurrection_user_editor_petition(mixed $value): string {
    return is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value) && (int)$value <= 4294967295 ? $value : '';
}

/**
 * The issued edit form: its intent and the snapshot it was built from, kept in the editor's session.
 * @param array<string, mixed> $snapshot
 */
function resurrection_user_editor_fields(int $id, array $snapshot): string {
    $_SESSION['user_editor_snapshots'][$id] = $snapshot;
    return resurrection_action_fields('user-edit-' . $id, resurrection_user_editor_context($snapshot));
}

/** A field's label as plain text: its declaration's, without its line of help, its markup and its color codes. */
function resurrection_user_editor_name(mixed $declaration): string {
    $label = explode(',', (string)(is_array($declaration) ? $declaration[0] : $declaration))[0];
    return trim((string)full_sanitize(html_entity_decode(strip_tags(explode("<span class='rz-form-help'>", $label)[0]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/**
 * A choice's words, by its value, as the field's declaration has them.
 * @return array<string, string>
 */
function resurrection_user_editor_choices(mixed $declaration): array {
    $parts = explode(',', (string)(is_array($declaration) ? $declaration[0] : $declaration));
    $choices = [];
    for ($place = 2; $place + 1 < count($parts); $place += 2) $choices[$parts[$place]] = trim((string)full_sanitize(html_entity_decode($parts[$place + 1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    return $choices;
}

/**
 * What a field was saved as, in words, for the line that says so.
 * @param array{type: string, options: list<string>, mask: int} $field
 */
function resurrection_user_editor_saved(mixed $declaration, array $field, string|int|null $value): string {
    if ($value === null || $value === '') return $field['type'] === 'enum' ? (resurrection_user_editor_choices($declaration)[''] ?? translate_inline('empty')) : translate_inline('empty');
    return match ($field['type']) {
        'bool' => translate_inline((int)$value ? 'Yes' : 'No'),
        'enum' => translate_inline(resurrection_user_editor_choices($declaration)[(string)$value] ?? (string)$value),
        'int' => is_int($value) ? number_format($value) : $value,
        default => (string)$value,
    };
}

/**
 * What is wrong with a value resurrection_user_editor_value() or resurrection_user_editor_bits() refused, to stand beside its box.
 * @param array{type: string, options: list<string>, mask: int} $field
 * @param array{type: string, unsigned: bool, length: int|null, nullable: bool}|null $column
 */
function resurrection_user_editor_wrong(array $field, ?array $column, #[\SensitiveParameter] mixed $value, ?int $most = null): string {
    if ($field['type'] === 'bitfield' || $field['type'] === 'bool' || $field['type'] === 'enum') return translate_inline('Choose from what stands here.');
    if (!is_string($value) || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) return translate_inline("That couldn't be read. Type it again.");
    if ($field['type'] === 'password') {
        return \Resurrection\Security\Passwords::broken($value) === 'short' ? translate_inline('Too short. Use at least 12 characters. A short sentence works.') : translate_inline('Too long. Use a shorter one.');
    }
    $ranges = ['tinyint' => [-128, 127, 255], 'smallint' => [-32768, 32767, 65535], 'mediumint' => [-8388608, 8388607, 16777215], 'int' => [-2147483648, 2147483647, 4294967295]];
    $type = $column['type'] ?? '';
    if (isset($ranges[$type]) && $column !== null) {
        // The ends of an int are no rule of the account's: they are named to a number past them alone (maintenance task 91, as resurrection_editor_whole()).
        if ($type === 'int' && preg_match($column['unsigned'] ? '/\A[1-9][0-9]*\z/' : '/\A-?[1-9][0-9]*\z/', $value) !== 1) {
            return $column['unsigned'] ? sprintf_translate('Use a whole number, %s or more, with no commas.', '0') : translate_inline('Use a whole number, with no commas.');
        }
        return sprintf_translate('Use a whole number from %s to %s, with no commas.', $column['unsigned'] ? '0' : (string)$ranges[$type][0], (string)($most ?? $ranges[$type][$column['unsigned'] ? 2 : 1]));
    }
    if ($type === 'bigint') return translate_inline('Use a whole number, with no commas.');
    if ($type === 'datetime') return translate_inline('Write it as 2026-12-31 18:00:00.');
    if ($type === 'date') return translate_inline('Write it as 2026-12-31.');
    return in_array($type, ['varchar', 'char'], true) ? sprintf_translate('Too long. It holds %s letters.', number_format((int)($column['length'] ?? 0))) : translate_inline('Too long. Shorten it.');
}

/**
 * Save the edit form. Only the fields the editor changed from what the form showed are written; a
 * field the editor changed that changed underneath since the form was shown refuses the whole save.
 * Validation precedes every write; the account update, its debug log rows and the editor's own session
 * commit together.
 *
 * Since maintenance task 75 a done save gives its line in words ('said'). A value the editor refuses writes nothing, and what
 * comes back holds, by field, what is wrong ('wrong') and what was typed, never a password ('typed'), with the snapshot the
 * form was made from, which the page's form is made from again: a field nobody touched here is still never written over a
 * newer value. Its one-use token stays good, so a second press of the same form gets the same answer. The form's token was
 * checked first (resurrection_require_post(), user.php), and its one-use token before a value is looked at. Every other
 * refusal ends in the small page.
 * @param array<array-key, mixed> $userinfo
 * @return array{said: string, wrong: array<string, string>, typed: array<string, string|int>, snapshot: array<string, mixed>|null}
 */
function resurrection_user_editor_save(int $userid, array $userinfo, string $returnpetition = ''): array {
    global $session;
    $schema = resurrection_user_editor_schema($userinfo);
    $way = resurrection_user_editor_way($userid, $returnpetition);
    try {
        foreach (array_keys($_POST) as $key) {
            if (!isset($schema[$key]) && !in_array($key, ['csrf_token', 'action_token', 'showFormTabIndex'], true)) throw new InvalidArgumentException('Unexpected field.');
        }
        if (resurrection_admin_account($userid, 'acctid') === null) throw new OutOfBoundsException('Account not found.');
        $columns = resurrection_user_editor_columns();
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $error instanceof OutOfBoundsException ? RESURRECTION_ACCOUNTS_WAY : $way); }
    $snapshot = $_SESSION['user_editor_snapshots'][$userid] ?? null;
    if (!is_array($snapshot)) resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    // Looked at before it is spent: a refused value keeps it.
    $held = $_SESSION;
    try { \Resurrection\Security\ActionToken::consume($held, 'user-edit-' . $userid, resurrection_user_editor_context($snapshot), $_POST['action_token'] ?? null); }
    catch (DomainException) { resurrection_refuse_action(409, 'Expired or repeated action.', $way); }
    $values = $wrong = $typed = [];
    $shown = resurrection_user_editor_displayed($schema, $snapshot);
    foreach ($schema as $key => $field) {
        if (!array_key_exists($key, $_POST)) continue;
        $value = $_POST[$key];
        // What the form showed is no new number: a player who has more already keeps it.
        $most = $value === (string)($shown[$key] ?? '') ? null : (RESURRECTION_USER_EDITOR_MOST[$key] ?? null);
        if ($field['type'] !== 'password' && is_string($value)) $typed[$key] = str_replace("\0", '', mb_scrub($value, 'UTF-8'));
        try {
            $values[$key] = $field['type'] === 'bitfield' ? resurrection_user_editor_bits($value)
                : resurrection_user_editor_value($field, $columns[$key] ?? null, $value, $most);
            if ($field['type'] === 'bitfield') $typed[$key] = resurrection_user_editor_superuser(resurrection_user_editor_keep_hidden((int)$values[$key], (int)$snapshot[$key]), (int)$snapshot[$key], (int)$session['user']['superuser']);
        } catch (InvalidArgumentException) { $wrong[$key] = resurrection_user_editor_wrong($field, $columns[$key] ?? null, $value, $most); }
    }
    $refused = static function (array $wrong) use ($typed, $snapshot): array {
        // A password is never put back on the page, so one that was typed has to be typed again.
        if (is_string($_POST['newpassword'] ?? null) && $_POST['newpassword'] !== '') $wrong += ['newpassword' => translate_inline('Type it again. A password is never put back on a page.')];
        http_response_code(400);
        header('Cache-Control: no-store');
        return ['said' => '', 'wrong' => $wrong, 'typed' => $typed, 'snapshot' => $snapshot];
    };
    if ($wrong !== []) return $refused($wrong);
    resurrection_user_editor_spend('user-edit-' . $userid, resurrection_user_editor_context($snapshot), $way);
    unset($_SESSION['user_editor_snapshots'][$userid]);
    $said = [];
    try {
        $updates = resurrection_admin_mutation(function () use ($userid, $snapshot, $shown, $values, $columns, $schema, $userinfo, &$said) {
            global $session;
            $rows = db_query('SELECT * FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$userid]);
            if (count($rows) !== 1) throw new DomainException('Account removed.');
            $oldvalues = $rows[0];
            $sql = ''; $parameters = []; $updates = 0;
            // A field the editor changed must still hold what the form showed.
            $changed = static function (string $key) use ($oldvalues, $snapshot) {
                $current = $oldvalues[$key] === null ? null : (string)$oldvalues[$key];
                if ($current !== ($snapshot[$key] ?? null)) throw new ResurrectionFieldChanged($key);
            };
            foreach ($values as $key => $val) {
                if ($key == "newpassword") {
                    if ($val > "") {
                        $sql .= 'password=?,authversion=authversion+1,';
                        $parameters[] = \Resurrection\Security\Passwords::hash($val);
                        $updates++;
                        $said[] = translate_inline('The password is new. They are signed out everywhere.');
                        debuglog("Administrator changed account password", $userid);
                    }
                } elseif ($key == "superuser") {
                    if (resurrection_user_editor_superuser(resurrection_user_editor_keep_hidden($val, (int)$snapshot['superuser']), (int)$snapshot['superuser'], (int)$session['user']['superuser']) === (int)$snapshot['superuser']) continue;
                    $changed($key);
                    $value = resurrection_user_editor_superuser(resurrection_user_editor_keep_hidden($val, (int)$oldvalues['superuser']), (int)$oldvalues['superuser'], (int)$session['user']['superuser']);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $value;
                    $updates++;
                    $said[] = translate_inline('Their staff powers are changed.');
                    if ($session['user']['acctid'] == $userid) {
                        $session['user']['superuser'] = $value;
                    }
                    debuglog($session['user']['name'] . "`0 changed superuser to " . show_bitfield($value), $userid);
                    debug("superuser has changed to $value");
                } elseif ((string)$val === (string)$shown[$key]) {
                    // Unchanged from what the form showed: the stored value stays, even if it changed since.
                } elseif ($key == "name") {
                    $changed($key);
                    $updates++;
                    $tmp = sanitize_colorname(getsetting("spaceinname", 0), $val, true);
                    $tmp = preg_replace("/[`][cHw]/", "", $tmp);
                    $tmp = sanitize_html($tmp);
                    if ($tmp != $val) $said[] = translate_inline("Letters a name can't have were taken out of the name.");
                    if (soap($tmp) != ($tmp)) $said[] = translate_inline("The new name doesn't pass the word filter.");
                    $newname = change_player_name($tmp, $oldvalues);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $newname;
                    $said[] = sprintf_translate('The name is now %s.', full_sanitize((string)$newname));
                    debuglog($session['user']['name'] . "`0 changed player name to $newname`0", $userid);
                    $oldvalues['name'] = $newname;
                    if ($session['user']['acctid'] == $userid) {
                        $session['user']['name'] = $newname;
                    }
                } elseif ($key == "title" || $key == "ctitle") {
                    $changed($key);
                    $updates++;
                    $tmp = sanitize_colorname(true, $val, true);
                    $tmp = preg_replace("/[`][cHw]/", "", $tmp);
                    $tmp = sanitize_html($tmp);
                    if ($tmp != $val) $said[] = translate_inline($key == "title" ? "Letters a title can't have were taken out of the dragon kill title." : "Letters a title can't have were taken out of the custom title.");
                    if (soap($tmp) != ($tmp)) $said[] = translate_inline($key == "title" ? "The new dragon kill title doesn't pass the word filter." : "The new custom title doesn't pass the word filter.");
                    $newname = $key == "title" ? change_player_title($tmp, $oldvalues) : change_player_ctitle($tmp, $oldvalues);
                    // As it is used, without what was taken out of it (maintenance task 89; until then as it was typed).
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $tmp;
                    $words = static fn (mixed $title): string => trim((string)full_sanitize((string)$title)) === '' ? translate_inline('none') : trim((string)full_sanitize((string)$title));
                    $said[] = sprintf_translate($key == "title" ? 'The dragon kill title was %s and is now %s.' : 'The custom title was %s and is now %s.', $words($oldvalues[$key]), $words($tmp));
                    $oldvalues[$key] = $tmp;
                    if ($newname != $oldvalues['name']) {
                        $sql .= 'name=?,'; $parameters[] = $newname;
                        $said[] = sprintf_translate('With it the name is now %s.', full_sanitize((string)$newname));
                        debuglog($session['user']['name'] . "`0 changed player name to $newname`0 due to " . ($key == "title" ? "changed dragonkill title" : "changed custom title"), $userid);
                        $oldvalues['name'] = $newname;
                        if ($session['user']['acctid'] == $userid) {
                            $session['user']['name'] = $newname;
                        }
                    }
                    if ($session['user']['acctid'] == $userid) {
                        $session['user'][$key] = $tmp;
                    }
                } elseif (array_key_exists($key, $oldvalues)) {
                    $changed($key);
                    $sql .= db_identifier($key) . '=?,'; $parameters[] = $val;
                    $updates++;
                    $said[] = sprintf_translate('%s: %s.', resurrection_user_editor_name($userinfo[$key]), full_sanitize(resurrection_user_editor_saved($userinfo[$key], $schema[$key], $val)));
                    debuglog($session['user']['name'] . "`0 changed $key to $val", $userid);
                    if ($session['user']['acctid'] == $userid) {
                        $session['user'][$key] = $val;
                    }
                    // A kill that waits to be recorded knows the number it follows, and takes the new one with it (maintenance task 91).
                    $waiting = $key === 'dragonkills' ? \Resurrection\Game\DragonCombatState::recount($oldvalues['badguy'], (int)$val) : null;
                    if ($waiting !== null) {
                        $sql .= 'badguy=?,'; $parameters[] = $waiting;
                        if ($session['user']['acctid'] == $userid) $session['user']['badguy'] = $waiting;
                    }
                }
            }
            $name = $oldvalues['name'];
            if (mb_strlen((string)$name, 'UTF-8') > (int)($columns['name']['length'] ?? 0)) throw new ResurrectionNameTooLong('Name too long.');
            if ($updates > 0) {
                $parameters[] = $userid;
                db_query('UPDATE ' . db_prefix('accounts') . ' SET ' . substr($sql, 0, -1) . ' WHERE acctid=?', true, $parameters);
            }
            return $updates;
        }, $userid);
    } catch (ResurrectionNameTooLong) {
        // Which of the three made it so: the ones changed here.
        $changed = array_filter(['name', 'title', 'ctitle'], static fn (string $key): bool => isset($values[$key]) && (string)$values[$key] !== (string)$shown[$key]);
        return $refused(array_fill_keys($changed, sprintf_translate('Too long. The title and the name hold %s letters together.', (int)($columns['name']['length'] ?? 0))));
    } catch (ResurrectionFieldChanged $error) {
        $label = resurrection_user_editor_name($userinfo[$error->field] ?? $error->field);
        resurrection_refuse_page(409, 'This changed. Reload the user editor before acting.', 'Not Now', sprintf_translate('%s changed since you opened the page, and you changed it too. Nothing was saved.', $label), $way);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $way); }
    if ($updates > 0 && (int)$session['user']['acctid'] === $userid) {
        $rows = db_query('SELECT authversion FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$userid]);
        $_SESSION['auth_version'] = (int)db_fetch_assoc($rows)['authversion'];
        resurrection_rotate_session();
    }
    return ['said' => $updates > 0 ? translate_inline('Saved.') . ' ' . implode(' ', $said) : translate_inline('Nothing had changed, so nothing was saved.'), 'wrong' => [], 'typed' => [], 'snapshot' => null];
}

/**
 * The list's Del form is bound to the account it was shown for.
 * @param array<string, mixed> $row
 */
function resurrection_user_delete_context(array $row): string {
    return hash('sha256', json_encode(['del', (string)$row['acctid'], (string)$row['login']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** @param array<string, mixed> $row */
function resurrection_user_special_context(array $row): string {
    return hash('sha256', json_encode(['special', (string)$row['acctid'], (string)$row['login'], $row['lasthit'], (string)$row['emailvalidation']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Grant New Day, Fix Broken Navs or Allow sign-in without confirmation (1.1.2's Mark Email As Valid): the 1.1.2
 * writes, bound to the account state the buttons were shown with, in one locked transaction. What was done comes back in a
 * line of words (maintenance task 75); the question is its page's own.
 */
function resurrection_user_special(int $userid, string $returnpetition = ''): string {
    global $session;
    $way = resurrection_user_editor_way($userid, $returnpetition);
    try {
        $actions = array_values(array_intersect(array_keys($_POST), ['newday', 'fixnavs', 'clearvalidation']));
        if (count($actions) !== 1 || !is_string($_POST[$actions[0]]) || $_POST[$actions[0]] === '') throw new InvalidArgumentException('Choose one action.');
        resurrection_admin_fields([...$actions, 'confirmed']);
        $row = resurrection_admin_account($userid, 'acctid,login,name,lasthit,emailvalidation');
        if ($row === null) throw new OutOfBoundsException('Account not found.');
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $error instanceof OutOfBoundsException ? RESURRECTION_ACCOUNTS_WAY : $way); }
    resurrection_user_editor_spend('user-special-' . $userid, resurrection_user_special_context($row), $way);
    // Maintenance task 20: each of the three asks on a page from the server first (1.1.2 acted on the press; task 15
    // asked for the third only in the browser). The question carries the same intent, issued again.
    require_once __DIR__ . '/admin_table.php';
    $questions = [
        'newday' => [translate_inline('Grant This Account a New Day?'), [translate_inline('Its next page starts a new game day: its turns, its daily events and its buffs reset, as at any new day.'),
            translate_inline('It cannot be taken back: the day it had left is gone.')], translate_inline('Grant New Day')],
        'fixnavs' => [translate_inline("Fix This Account's Navigation?"), [translate_inline('Its saved navigation, the page it was on and any special event it was in are cleared. An event in progress is lost.'),
            translate_inline('It cannot be taken back.')], translate_inline('Fix Broken Navs')],
        'clearvalidation' => [translate_inline('Let This Account Sign In Without Confirming Its Email Address?'), [translate_inline('It can sign in without following its confirmation mail.'),
            translate_inline('The address is not marked confirmed, so notices are still not sent to it. The user editor cannot make the account wait for its confirmation again.')], translate_inline('Allow sign-in without confirmation')],
    ];
    [$question, $lines, $button] = $questions[$actions[0]];
    resurrection_staff_question("user.php?op=special&userid=$userid$returnpetition", 'Accounts', $question,
        sprintf_translate('%s (login %s)', full_sanitize((string)$row['name']), (string)$row['login']), $lines, $button,
        "user.php?op=edit&userid=$userid$returnpetition", ['user-special-' . $userid, resurrection_user_special_context($row)], [$actions[0] => (string)$_POST[$actions[0]]]);
    try {
        resurrection_admin_mutation(function () use ($userid, $row, $actions) {
            global $session;
            $locked = db_query('SELECT acctid,login,lasthit,emailvalidation FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, [$userid]);
            if (count($locked) !== 1 || resurrection_user_special_context($locked[0]) !== resurrection_user_special_context($row)) throw new DomainException('Account changed.');
            $self = (int)$session['user']['acctid'] === $userid;
            if ($actions[0] === 'newday') {
                // 1.1.2 wrote the zero date, which strict SQL refuses; NULL is the accepted "no last hit".
                db_query('UPDATE ' . db_prefix('accounts') . ' SET lasthit=NULL WHERE acctid=?', true, [$userid]);
                if ($self) $session['user']['lasthit'] = null;
            } elseif ($actions[0] === 'fixnavs') {
                db_query("UPDATE " . db_prefix('accounts') . " SET allowednavs='', restorepage='', specialinc='' WHERE acctid=?", true, [$userid]);
                db_query('DELETE FROM ' . db_prefix('accounts_output') . ' WHERE acctid=?', true, [$userid]);
                if ($self) { $session['user']['restorepage'] = ''; $session['user']['specialinc'] = ''; }
            } else {
                db_query("UPDATE " . db_prefix('accounts') . " SET emailvalidation='' WHERE acctid=?", true, [$userid]);
                if ($self) $session['user']['emailvalidation'] = '';
            }
        }, $userid);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $way); }
    return match ($actions[0]) {
        'newday' => translate_inline('Done. A new day starts on their next page.'),
        'fixnavs' => translate_inline('Done. What held them where they were is cleared.'),
        default => translate_inline('Done. They can sign in without confirming their email.'),
    };
}

/**
 * A module's declared user preferences. Undeclared preferences cannot be written; a declaration without
 * a typed parser fails closed.
 * @return array{schema: array<string, array<string, mixed>>, values: array<string, string>}
 */
function resurrection_user_module_state(string $module, int $userid, bool $lock = false): array {
    require_once __DIR__ . '/typed_editor.php';
    if ($lock && !db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, [$module])) throw new DomainException('Module removed.');
    $info = resurrection_editor_module($module);
    $schema = \Resurrection\Http\SettingDescriptor::declare($info['prefs'] ?? []);
    if (!$schema) throw new DomainException('Undeclared user preferences.');
    $values = [];
    foreach (db_query('SELECT setting,value FROM ' . db_prefix('module_userprefs') . ' WHERE modulename=? AND userid=? ORDER BY setting' . ($lock ? ' FOR UPDATE' : ''), true, [$module, $userid]) as $row) $values[$row['setting']] = $row['value'];
    return ['schema' => $schema, 'values' => $values];
}

/** @param array{schema: array<string, array<string, mixed>>, values: array<string, string>} $state */
function resurrection_user_module_context(int $userid, array $state): string {
    return hash('sha256', $userid . ':' . resurrection_editor_context($state['schema'], $state['values']));
}

/** The module preference form's intent, bound to the account and the module's stored preferences. */
function resurrection_user_module_fields(string $module, int $userid): string {
    try { $state = resurrection_user_module_state($module, $userid); }
    catch (DomainException $error) { return resurrection_csrf_field(); }
    return resurrection_action_fields('user-module-' . $userid . '-' . $module, resurrection_user_module_context($userid, $state));
}

/**
 * Save a module's user preferences: installed modules and declared, typed preferences only. The
 * `validateprefs` hook still sees the posted preferences and can refuse them. What was done comes back in a line of words,
 * or why nothing was (maintenance task 75).
 *
 * Since maintenance task 94 a refused save answers 400 with what was typed ('typed'), for the page to show again, and, for
 * a value its declaration doesn't take, why, by setting ('wrong'), beside each box. A form that is too old is still refused
 * as before, and nothing is saved.
 * @return array{said: string, refused: string, wrong: array<string, string>, typed: array<string, string>}
 */
function resurrection_user_module_save(string $module, int $userid, string $returnpetition = ''): array {
    $way = ['Back to the Module', "user.php?op=edit&subop=module&userid=$userid$returnpetition&module=$module"];
    try {
        if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $module)) throw new InvalidArgumentException('Invalid module.');
        if (resurrection_admin_account($userid, 'acctid') === null) throw new OutOfBoundsException('Account not found.');
        $state = resurrection_user_module_state($module, $userid);
        $post = $_POST;
        unset($post['showFormTabIndex'], $post['csrf_token'], $post['action_token']);
        [$typed, $wrong] = resurrection_user_module_typed($state['schema'], $post);
        $patch = $wrong === [] ? \Resurrection\Http\SettingDescriptor::patch($state['schema'], $post) : [];
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $error instanceof OutOfBoundsException ? RESURRECTION_ACCOUNTS_WAY : $way); }
    $scope = 'user-module-' . $userid . '-' . $module;
    $kept = $_SESSION['actions'][$scope] ?? null;
    resurrection_user_editor_spend($scope, resurrection_user_module_context($userid, $state), $way);
    $refused = static function (string $said) use ($typed, &$wrong): array {
        http_response_code(400);
        header('Cache-Control: no-store');
        return ['said' => '', 'refused' => $said, 'wrong' => $wrong, 'typed' => $typed];
    };
    if ($wrong !== []) {
        // Nothing was saved, so the form stays good.
        if ($kept !== null) $_SESSION['actions'][$scope] = $kept;
        return $refused(translate_inline('Nothing was saved. Look at:'));
    }
    $post = modulehook("validateprefs", $patch, true, $module);
    if (isset($post['validation_error']) && $post['validation_error']) {
        tlschema("module-$module");
        $post['validation_error'] = translate_inline($post['validation_error']);
        tlschema();
        return $refused(sprintf_translate('Nothing was saved. %s', full_sanitize((string)$post['validation_error'])));
    }
    try {
        // The hook may adjust declared values; it cannot add an undeclared or untyped one.
        $post = \Resurrection\Http\SettingDescriptor::patch($state['schema'], $post);
        resurrection_admin_mutation(function () use ($module, $userid, $state, $post) {
            $locked = resurrection_user_module_state($module, $userid, true);
            if (resurrection_user_module_context($userid, $locked) !== resurrection_user_module_context($userid, $state)) throw new DomainException('Preferences changed.');
            foreach ($post as $key => $val) {
                db_query('REPLACE INTO ' . db_prefix('module_userprefs') . ' (modulename,userid,setting,value) VALUES (?,?,?,?)', true, [$module, $userid, $key, $val]);
            }
        }, $userid);
    } catch (Throwable $error) { resurrection_admin_failure($error, 'the user editor', $way); }
    unset($GLOBALS['module_prefs'][$userid][$module]);
    $set = array_map(static fn (string $key, mixed $val): string => $key . ' ' . ((string)$val === '' ? translate_inline('empty') : (string)$val), array_map('strval', array_keys($post)), array_values($post));
    return ['said' => $set === [] ? translate_inline('Saved.') : sprintf_translate('Saved: %s.', implode(', ', $set)), 'refused' => '', 'wrong' => [], 'typed' => []];
}

/**
 * What was typed in a module's preferences form, and why each value its declaration doesn't take is refused (maintenance
 * task 94), in the words a module's own settings page uses (resurrection_game_settings_why()).
 * @param array<string, array<string, mixed>> $schema
 * @param array<array-key, mixed> $post the form's fields, without its tokens
 * @return array{0: array<string, string>, 1: array<string, string>} [what was typed, why by setting]
 * @throws InvalidArgumentException a field the module doesn't declare, one that isn't text, or none at all
 */
function resurrection_user_module_typed(array $schema, array $post): array {
    require_once __DIR__ . '/game_settings.php';
    if ($post === []) throw new InvalidArgumentException('Empty mutation.');
    $typed = $wrong = [];
    foreach ($post as $key => $value) {
        if (!isset($schema[$key]) || !is_string($value)) throw new InvalidArgumentException('Invalid preference.');
        $typed[(string)$key] = $value;
        try { \Resurrection\Http\SettingDescriptor::value($schema[$key], $value); }
        catch (InvalidArgumentException) {
            $wrong[(string)$key] = resurrection_game_settings_why('', $schema[$key], $value) ?? (string)translate_inline('Choose from what stands here.');
        }
    }
    return [$typed, $wrong];
}
