<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/typed_editor.php';
require_once __DIR__ . '/configuration_descriptors.php';

/*
 * What Settings is made of (and, since maintenance task 78b, what a module's own settings page shares with it): the core settings in ten groups, each with a label and a help line from what the code does, the setup
 * checklist, what a save takes and why it refuses, what a change will do, and the save. Its pages are lib/settings_pages.php's since
 * maintenance task 78; until then this file drew them as one form (docs/history/maintenance/MAINT11-20261202.md).
 *
 * Maintenance task 12 (docs/history/maintenance/MAINT12-20261202.md): a form shows the value the game uses (the stored value, or the
 * default the game's code reads when no row is stored), and a save stores and logs only the settings the operator changed from what the
 * form showed. What a form showed is kept in the session with the form's one-use token, as the user editor keeps its snapshot
 * (lib/user_editor.php), so a value nobody touched is never written: not one another staff member changed since the page was drawn,
 * and not a text box a browser sends back with other line ends. A stored value a form could not save (a choice that is not offered, a
 * number outside its range) is shown as it is, marked, and kept unless the operator changes it. Since task 78 each group is a form of
 * its own, and a refused save says why beside every setting it is refused for.
 *
 * The checklist reads what the game already stores: no page here opens a connection or runs maintenance.
 */

/** The settings a save asks about first: each change is shown, from old to new, with what it will do. */
const RESURRECTION_CONFIRM_SETTINGS = ['csp_mode', 'villagename', 'daysperday', 'gameoffsetseconds', 'oldmail', 'expirecontent',
    'expiretrashacct', 'expirenewacct', 'expireoldacct'];

/**
 * Daily maintenance counts as late once its last attempt is older than a game day plus this margin (maintenance task 14 on
 * Staff home; on the checklist too since task 74, where it was a day). The game day (24 hours / daysperday, 6 hours by
 * default) is how often maintenance has new work, and it records every attempt. The host guide asks for cron.php every 15
 * minutes, but some hosting panels allow a schedule no more often than hourly, and web maintenance runs as often as the
 * host's outside scheduler asks; an hour covers an hourly schedule and a run that starts late.
 */
const RESURRECTION_GAME_SETTINGS_MAINTENANCE_MARGIN = 3600;

/**
 * The most characters a stored location holds (Maintenance task 12): accounts.location, companions.companionlocation and
 * mounts.mountlocation, every column that stores where something is, are varchar(25) (lib/all_tables.php). A new name for
 * the main village or the inn is stored in them, so neither may be longer.
 */
const RESURRECTION_LOCATION_LENGTH = 25;

/**
 * The most characters the sender name for game mail (mailfromname, Maintenance task 19) holds. A mail program shows it
 * beside the From address, so it is a short name on one line: a save refuses a longer one, and a line break, a NUL or any
 * other control character. Each character takes up to four bytes, so the setting takes up to 256 bytes.
 */
const RESURRECTION_MAIL_FROM_NAME_LENGTH = 64;

/**
 * The most characters a setting holds whose description gives no length of its own. One that gives one, "About the operator" with 4096
 * bytes, holds that: settings.value is a text since maintenance task 89 (lib/all_tables.php; until then a varchar(255), which held no more
 * than this of any setting).
 */
const RESURRECTION_SETTING_LENGTH = \Resurrection\Http\SettingDescriptor::LETTERS;

/** The names of settings that hold a comma, by their key: a declaration ends its name at the first one. */
const RESURRECTION_GAME_SETTINGS_NAMES = ['expirecontent' => "Delete closed rooms' talk, and news, older than this many days"];

/** The seconds between two choices of "Start each day later by" (lib/configuration_descriptors.php declares the same step). */
const RESURRECTION_GAME_SETTINGS_LATER_STEP = 300;

/**
 * The ten groups: the word in each one's address, and its name, which is the title the layout declares.
 * @return array<string, string>
 */
function resurrection_game_settings_groups(): array {
    return ['server' => 'Server and Mail', 'security' => 'Sign-In and Security', 'accounts' => 'Sign-Ups and Accounts', 'chat' => 'Talk and Player Mail', 'names' => 'Home Page and Names',
        'day' => 'Game Day', 'play' => 'Gameplay', 'economy' => 'Economy', 'housekeeping' => 'Housekeeping', 'languages' => 'Languages'];
}

/** Where a setting is: its group's page, with its line open, and the page at it. */
function resurrection_game_settings_address(string $group, string $key): string {
    return 'configuration.php?group=' . $group . '&set=' . $key . '#rz-row-' . $key;
}

/**
 * What the layout declares, group by group and in its order: a heading, a note, a setting, and a line that is only read.
 * @param array<int|string, mixed> $layout
 * @return array<string, list<array{kind: string, key: string, text: string}>>
 */
function resurrection_game_settings_items(array $layout): array {
    $names = array_flip(resurrection_game_settings_groups());
    $groups = [];
    $group = '';
    foreach ($layout as $key => $declaration) {
        $declaration = (string)(is_array($declaration) ? $declaration[0] ?? '' : $declaration);
        $parts = array_map('trim', explode(',', explode('|', $declaration, 2)[0]));
        if (is_string($key)) {
            $groups[$group][] = ['kind' => ($parts[1] ?? '') === 'viewonly' ? 'read' : 'set', 'key' => $key, 'text' => RESURRECTION_GAME_SETTINGS_NAMES[$key] ?? $parts[0]];
        } elseif (($parts[1] ?? '') === 'title') {
            $group = $names[$parts[0]] ?? throw new DomainException('A group Settings does not have.');
            $groups[$group] = [];
        } elseif (($parts[1] ?? '') === 'subtitle') {
            $groups[$group][] = ['kind' => 'heading', 'key' => '', 'text' => $parts[0]];
        } elseif (str_ends_with($declaration, ',note')) {
            $groups[$group][] = ['kind' => 'note', 'key' => '', 'text' => substr($declaration, 0, -5)];
        }
    }
    return $groups;
}

/**
 * The settings a group holds, in their order, the locked ones too.
 * @param array<int|string, mixed> $layout
 * @return list<string>
 */
function resurrection_game_settings_keys(array $layout, string $group): array {
    return array_values(array_column(array_filter(resurrection_game_settings_items($layout)[$group] ?? [], static fn (array $item): bool => $item['kind'] === 'set'), 'key'));
}

/**
 * Every setting's help line, from the code that reads it: what it does, its unit, range and default, when a change
 * takes effect and what else it affects. A bounded setting's range and why follow from resurrection_editor_bounds_note().
 * @return array<string, string>
 */
function resurrection_game_settings_help(): array {
    return [
        // Server and Mail
        'serverurl' => 'The address players use to reach the game, such as https://game.example.org/. It is the only source of the links in the mail the game sends (account mail, new-mail notices, petition mail and the expiry warning): the address a browser sends is never used for them. Referral links use it too. Account mail needs it to start with https://. A save refuses an address the game cannot build links from. A fresh install stores the address it was installed from.',
        'gameadminemail' => 'The From address of every mail the game sends: account mail, new-mail notices, the expiry warning and petition mail, which also goes to this address. Use an address on your own domain that your mail service may send from. Account mail refuses the shipped default, postmaster@localhost.com.',
        'mailfromname' => 'The name mail clients show beside the From address, in every mail the game sends. Blank sends the address alone, as before. At most 64 characters on one line: a save refuses a line break or any other control character. Default: Legend of the Green Dragon.',
        'emailpetitions' => 'Yes: each new petition is also mailed to the sender address above. Staff see every petition under Petitions either way. Default: No.',
        'sourceurl' => 'The View PHP Source link at the foot of every page opens this address. Only http:// and https:// addresses are accepted. Point this at your own complete modified source if you change the game; LICENSE.txt has the terms for a changed game\'s source. Default: the project\'s own repository.',
        'impressum' => 'Shown on the About page under the game\'s own text: who runs this server and how to reach them, such as a name and an address. Color codes and new lines work. Up to 4096 bytes; empty shows nothing.',
        'update_check' => 'Daily maintenance asks the project\'s releases on GitHub for the latest version, at most once a day, and sends only this game\'s version. Nothing is downloaded or installed. When a newer release is out, staff who can open this page see a notice here and on Staff home. Default: Yes.',
        'account_mail_hourly' => 'Counts every account mail: recovery, confirmation and test mail.',
        'account_mail_staff' => 'While account mail is on, Yes lets accounts with staff flags reset a forgotten password by mail as players can; No refuses it for them, so a stolen mailbox cannot take over a staff account. Default: Yes.',
        // Sign-In and Security
        'csp_mode' => 'Enforce (the default): browsers run only the game\'s own script and style files. Report only: nothing is blocked, and browsers list in their console what Enforce would block. Off: no policy is sent. Takes effect on the next page.',
        'signin_fail_pair' => 'Past this many failures, sign-ins for that name from that address are refused until the 15 minutes pass.',
        'signin_fail_address' => 'Past this many failures, sign-ins from that address are refused until the 15 minutes pass.',
        'signin_fail_account' => 'Past this many failures, sign-ins for that name are refused from every address until the hour passes.',
        'LOGINTIMEOUT' => 'It also decides who counts as online: the home page\'s count, the player lists and who can be attacked. Default: 900 (15 minutes).',
        'maxonline' => 'When this many players are online, the home page shows that the server is full in place of its sign-in form; players already signed in are not affected. The count behind it is refreshed at most once a minute. 0 means no limit (the default).',
        // Sign-Ups and Accounts
        'allowcreation' => 'No: the home page offers no new character and the sign-up page refuses new accounts. Players who already have one are not affected. Default: Yes.',
        'signup_hourly' => 'Past this many, the sign-up page refuses that address until the hour passes.',
        'requireemail' => 'Yes: a sign-up must give an email address; No: it may leave it empty. Default: No.',
        'requirevalidemail' => 'Yes: a sign-up must give an address that passes the mail rules, and the account can sign in only once its owner opens the link mailed to it. Available only while account mail is on. Default: No.',
        'blockdupeemail' => 'Yes: sign-up and an address change in Preferences refuse an address another account already uses. Default: No.',
        'selfdelete' => 'Yes: Preferences offers Delete Character while the character is alive. The character is deleted at once and cannot be restored. Default: No.',
        'edittitles' => 'Yes: the user editor shows the Dragonkill Title field, the title put before a name when no custom title is set. Default: Yes.',
        'spaceinname' => 'When staff change a character\'s name in the user editor, spaces, underscores and hyphens are kept. Names chosen at sign-up are always letters and digits only, whatever this says. Default: No.',
        'allowoddadminrenames' => 'Yes: the user editor saves a name as typed, without the character check (letters, color codes and the setting above). Codes that center or break text, and HTML, are still taken out. Default: No.',
        // Talk and Player Mail
        'soap' => 'Yes: words on the Rude Words list (World, Rude Words) are masked in comments, bios and player mail, and a sign-up name that holds one is refused. A player may choose in Preferences to read their mail unfiltered. Words of 45 or more letters are broken up in comments whatever this says. Default: Yes.',
        'maxcolors' => 'When a comment reaches this many color codes, that code and the rest of the comment lose their colors; the text stays. From 5 to 40 (the default is 10).',
        'comment_post_limit' => 'Past this many, a comment is refused until the time below has passed.',
        'comment_post_window' => '',
        'linklevel' => 'A player below it has no boxes for links in Edit Your Page, and links they have from before don\'t show. A player with a dragon kill always may.',
        'officermoderate' => 'Yes: a staff member who may moderate comments, and is an officer of a clan, may moderate that clan\'s hall even without the right to moderate every clan hall. Default: No.',
        'mailsizelimit' => 'A longer message is cut to this many bytes (an accented letter takes two).',
        'inboxlimit' => 'A player stops receiving mail from other players while their inbox holds this many messages.',
        'onlyunreadmails' => 'Yes: read messages do not count toward that limit. Default: Yes.',
        'mail_send_limit' => 'Past this many, a message is refused until the time below has passed.',
        'mail_send_window' => '',
        'superuseryommessage' => 'Shown on the mail form, under Before sending, when a player writes to staff who may edit comments, users, settings or the MoTD, unless the user editor\'s "Do NOT display YOM warning" flag is set for them. Up to 255 bytes.',
        // Home Page and Names
        'loginbanner' => 'Shown on the home page under the sign-in form. Color codes work. Up to 255 bytes.',
        'homecurtime' => 'Yes: the home page shows the time in the village. Default: Yes.',
        'homenewdaytime' => 'Yes: the home page shows how long until the next new day. Default: Yes.',
        'homenewestplayer' => 'Yes: the home page names the newest player. Default: Yes.',
        'motditems' => 'How many items the Message of the Day window lists. Default: 5.',
        'maxlistsize' => 'A Warrior List search that matches more names shows only this many. Default: 100.',
        'villagename' => 'Shown wherever the game names its village. Saving a new name moves every account, companion and mount at the old name to it, and tells modules (the changesetting hook) so that they can move theirs. At most 25 characters, all a stored location holds: a save refuses a longer name. Default: Degolburg.',
        'innname' => 'Shown wherever the game names its inn. Saving a new name moves every account at the old name (players who left the game from the inn) to it. At most 25 characters, all a stored location holds: a save refuses a longer name. Default: The Boar\'s Head Inn.',
        'barkeep' => 'Color codes work. Default: Cedrik.',
        'barmaid' => 'Color codes work. Default: Violet.',
        'bard' => 'Color codes work. Default: Seth.',
        'clanregistrar' => 'Color codes work. Default: Karissa.',
        'deathoverlord' => 'Color codes work. Default: Ramius.',
        // Game Day
        'daysperday' => 'From 1 to 6. With 4, a game day lasts 6 hours.',
        'gameoffsetseconds' => '',
        // Gameplay
        'turns' => 'Given at each new day. From 5 to 30 (the default is 10).',
        'dropmingold' => 'Yes: a beaten creature drops a quarter to three quarters of its gold; No: anything from none to all of it. Default: No.',
        'suicide' => 'Yes: players with enough dragon kills (next setting) may seek the strongest foes in the forest. Default: No.',
        'suicidedk' => 'Default: 10.',
        'forestgemchance' => 'For players below level 15. Modules may change the chance. From 10 to 100 (the default is 25).',
        'disablebonuses' => 'Yes: a creature made stronger for a player with dragon kills gives more gold and experience to match. Despite the setting\'s key, Yes turns the bonus on. Default: Yes.',
        'forestexploss' => 'The share of their experience a player loses when a forest creature kills them. From 10 to 100 (the default is 10).',
        'autofight' => 'Yes: fights offer buttons that fight 5 or 10 rounds at once. Default: No.',
        'autofightfull' => 'Adds a button that fights until the end: never, always, or only in fights the player cannot run from. Needs the setting above. Default: Never.',
        'multifightdk' => 'Players with at least this many dragon kills may meet several foes at once in the forest. From 8 to 50 (the default is 10).',
        'multichance' => 'For each forest fight of a player who qualifies. From 0 to 100 (the default is 25).',
        'addexp' => 'In a group fight the extra experience grows by this much for each foe after the first. From 0 to 15 (the default is 5).',
        'instantexp' => 'Yes: in a group fight each foe\'s experience is given as it is beaten; No: all of it at the end. Default: No.',
        'maxattacks' => 'From 1 to 10 (the default is 4).',
        'allowpackofmonsters' => 'Yes: one group in six is a pack of one kind of creature. Default: Yes.',
        'multibasemin' => 'From 1 to 100 (the default is 2). A save with the smallest above the largest is refused.',
        'multibasemax' => 'From 1 to 100 (the default is 3).',
        'multislummin' => 'From 0 to 100 (the default is 0). A save with at least above at most is refused, here and in the four below.',
        'multislummax' => 'From 0 to 100 (the default is 1).',
        'multithrillmin' => 'From 0 to 100 (the default is 1).',
        'multithrillmax' => 'From 0 to 100 (the default is 2).',
        'multisuimin' => 'From 0 to 100 (the default is 2).',
        'multisuimax' => 'From 0 to 100 (the default is 4).',
        'automaster' => 'Yes: a player with enough experience for the next level who has not trained is hunted down by their master on entering the village. Default: Yes.',
        'multimaster' => 'Yes: a player may beat their next master on the same game day. Default: Yes.',
        'displaymasternews' => 'Default: Yes.',
        'specialtybonus' => 'Added at each new day by the bundled specialty modules. From 0 to 5 (the default is 1).',
        'resurrectionturns' => 'Changes the forest fights a player gets when the lord of the dead resurrects them: a number such as -6 adds or takes away that many, and a number followed by %, such as -50%, changes them by that share. Default: -6.',
        'gravefightsperday' => 'The torments a dead player can use in the graveyard, given at each new day; a resurrection does not refill them.',
        'forestchance' => 'From 0 to 100 (the default is 15).',
        'villagechance' => 'From 0 to 100 (the default is 0).',
        'gravechance' => 'From 0 to 100 (the default is 0).',
        'gardenchance' => 'From 0 to 100 (the default is 0).',
        'innchance' => 'From 0 to 100 (the default is 0).',
        'innfee' => 'A room paid from the bank costs this much more: a number of gold, or a percentage of the room\'s price followed by %. Default: 5%.',
        'allowspecialswitch' => 'Yes: the barkeep offers to change a player\'s specialty. Default: Yes.',
        'pvp' => 'Yes: players can attack each other. Default: Yes.',
        'pvpday' => 'Given at each new day. From 1 to 10 (the default is 3).',
        'pvpimmunity' => 'A player with no dragon kills who has never attacked anyone is safe while they are this young and below the experience in the next setting. From 1 to 5 (the default is 5).',
        'pvpminexp' => 'Default: 1500.',
        'pvpattgain' => 'From 0.25 to 20 (the default is 10).',
        'pvpattlose' => 'From 0.25 to 20 (the default is 10).',
        'pvpdefgain' => 'From 0.25 to 20 (the default is 10).',
        'pvpdeflose' => 'From 0.25 to 20 (the default is 5).',
        'pvptimeout' => 'Nobody else can attack a player for this long after an attack on them begins.',
        'enablecompanions' => 'No: no companions join or fight. Default: Yes.',
        'companionsallowed' => 'Default: 1.',
        'companionslevelup' => 'Default: Yes.',
        'allowfeed' => 'Yes: the stables sell feed for a player\'s mount. Default: No.',
        'allowclans' => 'No: the village shows no clan hall and nobody can found or join a clan. Default: Yes.',
        // Economy
        'newplayerstartgold' => 'It also counts toward the gold a player starts again with after a dragon kill. Default: 50.',
        'maxrestartgold' => 'After a dragon kill a player starts again with the starting gold, and as much again for each dragon kill, up to this much; past it they get gems instead (next setting). Default: 300.',
        'maxrestartgems' => 'Default: 10.',
        'fightsforinterest' => 'The bank pays interest at a new day only to a player with this many forest fights left or fewer. From 0 to 10 (the default is 4).',
        'maxinterest' => 'Each new day\'s rate is between the lowest and the highest. From 5 to 10 (the default is 10).',
        'mininterest' => 'From 0 to 5 (the default is 1). A save with the lowest above the highest is refused.',
        'maxgoldforinterest' => '0 means no limit. Default: 100000.',
        'borrowperlevel' => 'A player may borrow up to this times their level. From 5 to 200 (the default is 20).',
        'allowgoldtransfer' => 'Yes: the bank lets players send gold to each other. Default: No.',
        'transferperlevel' => 'From 5 to 100 (the default is 25).',
        'mintransferlev' => 'Players with a dragon kill may always send gold. From 1 to 5 (the default is 3).',
        'transferreceive' => 'From 0 to 5 (the default is 3).',
        'maxtransferout' => 'From 5 to 100 (the default is 25).',
        'goldtostartclan' => 'Default: 10000.',
        'gemstostartclan' => 'Default: 15.',
        'refereraward' => 'The points, spent at the Hunter\'s Lodge, a player earns when someone they referred reaches the level below (or makes a dragon kill). Default: 25.',
        'referminlevel' => 'Default: 4.',
        // Housekeeping
        'expirecontent' => 'Daily maintenance deletes news, the record of what staff took down and what was said at closed places (the clan halls, the Rock, the Hunter\'s Lodge, the Shades, Staff Chat and the notes on petitions) when they are older than this. What is said at the other places stays until its author or staff take it down. While it is above 0 it also deletes debug log lines older than a tenth of it, game log lines older than a month, and stored module settings and preferences that their modules no longer declare. 0 keeps all of these. Referrer records go when not seen for this long or for a month, whichever is shorter, whatever this says. Default: 180.',
        'oldmail' => 'Daily maintenance deletes player mail, read or unread, older than this. Players see this number in their inbox.',
        'expiretrashacct' => 'Account expiry deletes an account made this many days ago that has never signed in. The sign-up page tells new players this number. 0 keeps them. Default: 1.',
        'expirenewacct' => 'Account expiry deletes an account still at level 1 with no dragon kills that has not signed in for this many days. 0 keeps them. Default: 10.',
        'expireoldacct' => 'Account expiry deletes any account that has not signed in for this many days. Five days before, it is warned by mail if it has an address. 0 keeps them. Default: 45.',
        // Languages
        'serverlanguages' => 'The languages Preferences offers, as code and name pairs (see above). Default: en,English.',
        'defaultlanguage' => 'Its choices are the list above as saved: save a new list first to choose from it. Default: English.',
        'enabletranslation' => 'No: every text is shown as written, and the translator tool and the settings below do nothing. Default: Yes.',
        'cachetranslations' => 'Yes: translations are kept in the data cache, which must be on in the configuration file. Default: No.',
        // Maintenance task 12: permacollect and tl_maxallowed are off the form (lib/configuration_descriptors.php).
    ];
}

/** A setting's help line: a bounded setting's range and why, its help, and that it asks first where it does. */
function resurrection_game_settings_help_line(string $key, array $descriptor): string {
    $help = resurrection_game_settings_help()[$key] ?? '';
    if (!empty($descriptor['bounded'])) $help = trim(resurrection_editor_bounds_note($key, $descriptor) . ' ' . $help);
    if (in_array($key, RESURRECTION_CONFIRM_SETTINGS, true)) $help = ltrim($help . ' Asks you first, and shows what changes.');
    return $help;
}

/** The stored settings as the table holds them, read without writing a default (getsetting() would). */
function resurrection_game_settings_stored(): array {
    global $settings;
    if (!is_array($settings)) loadsettings();
    return $settings;
}

/**
 * A length of time in words: "2 hours 14 minutes", "45 seconds".
 */
function resurrection_game_settings_duration(int $seconds): string {
    $seconds = max(0, $seconds);
    if ($seconds < 60) return $seconds . ' second' . ($seconds === 1 ? '' : 's');
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($days > 0) $parts[] = $days . ' day' . ($days === 1 ? '' : 's');
    if ($hours > 0) $parts[] = $hours . ' hour' . ($hours === 1 ? '' : 's');
    if ($minutes > 0 && $days === 0) $parts[] = $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    return $parts === [] ? '0 minutes' : implode(' ', $parts);
}

/**
 * The game day at a moment, for a number of game days per real day and an offset, against the stored epoch: the game
 * time, the game date (gmdate('Y-m-d') of the game time, as is_new_day() compares it), when that game day began and when
 * the next one begins (real UNIX times), and a game day's real length in seconds. lib/datetime.php's convertgametime(),
 * without its getsetting() reads, so a value not yet saved can be tried.
 * @return array{time: int, date: string, began: int, next: int, length: int}
 */
function resurrection_game_settings_day(int $days, int $offset, int $now): array {
    $stored = resurrection_game_settings_stored();
    $epoch = strtotime((string)($stored['game_epoch'] ?? gmdate('Y-m-d 00:00:00 O', strtotime('-30 days', $now))));
    $days = max(1, $days);
    $game = ($now - $offset - (int)$epoch) * $days;
    $start = (int)(floor($game / 86400) * 86400);
    return ['time' => $game, 'date' => gmdate('Y-m-d', $game), 'began' => $now - (int)floor(($game - $start) / $days),
        'next' => $now + (int)ceil(($start + 86400 - $game) / $days), 'length' => intdiv(86400, $days)];
}

/** A read-only line the layout declares ("viewonly"): the game day's times. */
function resurrection_game_settings_viewonly(string $key): string {
    $stored = resurrection_game_settings_stored();
    $now = time();
    $days = filter_var($stored['daysperday'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 6]]) ?: 4;
    $day = resurrection_game_settings_day($days, (int)($stored['gameoffsetseconds'] ?? 0), $now);
    return match ($key) {
        'dayduration' => resurrection_game_settings_duration($day['length']),
        'curgametime' => gmdate('g:i a', $day['time']) . ' on game day ' . $day['date'],
        'curservertime' => gmdate('Y-m-d H:i:s', $now) . ' UTC',
        'lastnewday' => gmdate('Y-m-d H:i', $day['began']) . ' UTC, ' . resurrection_game_settings_duration($now - $day['began']) . ' ago',
        'nextnewday' => gmdate('Y-m-d H:i', $day['next']) . ' UTC, in ' . resurrection_game_settings_duration($day['next'] - $now),
        default => '',
    };
}

/**
 * The setup checklist (Maintenance task 11): each line read only from what the game already stores, with no outgoing
 * connection and no secret shown. Each says passing or needs attention, why in one line, and links its setting or page.
 * Staff home asks it too (maintenance task 74): 'need' is what a line that needs attention is called there and why, 'works'
 * what one that passes says there ('' for one that says nothing); both are plain English, [format, values], to translate. 'set' is
 * the setting a line names, '' for none: the row of its group on Settings counts it, and the setting says so on its page (maintenance
 * task 78).
 * @return list<array{title: string, ok: bool, reason: string, label: string, href: string, set: string, need: array{0: string, 1: list<string>}, works: list<string>}>
 */
function resurrection_game_settings_checklist(?int $now = null): array {
    require_once __DIR__ . '/server_url.php';
    require_once __DIR__ . '/source_link.php';
    require_once __DIR__ . '/account_mail.php';
    require_once __DIR__ . '/update_check.php';
    require_once __DIR__ . '/../src/Http/SecurityHeaders.php';
    $now ??= time();
    $stored = resurrection_game_settings_stored();
    $lines = [];

    $raw = (string)($stored['serverurl'] ?? '');
    $url = resurrection_valid_server_url($raw);
    $lines[] = ['title' => 'The game address is https', 'ok' => $url !== null && strncasecmp($url, 'https://', 8) === 0,
        'reason' => match (true) {
            !isset($stored['serverurl']) || $raw === '' => 'No game address is set, so mail can hold no link to the game.',
            $url === null => 'The game address is not a valid address, so mail can hold no link to the game.',
            strncasecmp($url, 'https://', 8) !== 0 => 'It is ' . $url . ': account mail needs an https:// address, and every link in mail would use this one.',
            default => 'It is ' . $url . ', and every link in mail uses it.',
        }, 'label' => 'Set the game address', 'href' => resurrection_game_settings_address('server', 'serverurl'), 'set' => 'serverurl',
        'need' => [match (true) {
            $raw === '' => "The game address isn't set",
            $url === null => "The game address isn't valid",
            default => "The game address isn't https",
        }, ['Links in mail are built from it.']],
        'works' => ['the game address is https']];

    $sender = (string)($stored['gameadminemail'] ?? '');
    $default = in_array(strtolower($sender), RESURRECTION_ACCOUNT_MAIL_DEFAULT_SENDERS, true);
    $valid = resurrection_mail_address_valid($sender);
    $lines[] = ['title' => 'The sender address is your own', 'ok' => $valid && !$default,
        'reason' => match (true) {
            $sender === '' => 'No sender address is set, so mail from the game has no valid From address.',
            $default => 'It is still the shipped default, ' . $sender . ': account mail refuses it, and mail from it is likely refused or lost.',
            !$valid => 'It is not a valid address, so account mail refuses it.',
            default => 'Mail from the game is sent from ' . $sender . '.',
        }, 'label' => 'Set the sender address', 'href' => resurrection_game_settings_address('server', 'gameadminemail'), 'set' => 'gameadminemail',
        'need' => match (true) {
            $sender === '' => ["The sender address isn't set", ['Mail from the game comes from nowhere.']],
            $default => ["The sender address isn't yours", ['Mail from the default one is refused or lost.']],
            default => ["The sender address isn't valid", ['Mail from it is refused or lost.']],
        }, 'works' => ['mail comes from your own address']];

    // From the stored row: reading it writes nothing, and this page includes nothing that runs maintenance or the update check.
    $words = ['complete' => 'complete', 'already-complete' => 'already done for that game day', 'locked' => 'skipped, because another run or an upgrade held the lock', 'failed' => 'failed (see the PHP error log)'];
    ['state' => $state, 'run' => $run, 'when' => $when, 'day' => $length] = resurrection_game_settings_maintenance($now);
    $day = resurrection_game_settings_duration($length);
    $ago = resurrection_game_settings_duration($now - $when);
    $lines[] = ['title' => 'Daily maintenance ran recently', 'ok' => $state === 'fine',
        'reason' => match (true) {
            $run === null => 'Daily maintenance has not run yet: run cron.php on a schedule, or turn on web maintenance.',
            $state === 'failed' => 'The last run, at ' . $run['time'] . ' UTC, failed (see the PHP error log).',
            $state === 'late' => 'The last run was at ' . $run['time'] . ' UTC, more than a game day (' . $day . ') and an hour ago: check its schedule.',
            default => 'The last run, at ' . $run['time'] . ' UTC, was ' . $words[$run['result']] . '.',
        }, 'label' => 'Open Web Maintenance', 'href' => 'configuration.php?op=webcron', 'set' => '',
        'need' => match (true) {
            $run === null => ['Daily maintenance has never run', ['Run cron.php on a schedule, or turn on web maintenance.']],
            $state === 'failed' => ['Daily maintenance failed', ['The last run was %s ago. The PHP error log says why.', $ago]],
            default => ['Daily maintenance is late', ['The last run was %s ago, and a game day is %s. Check its schedule.', $ago, $day]],
        }, 'works' => ['daily maintenance ran %s ago', $ago]];

    $mode = \Resurrection\Http\SecurityHeaders::mode($stored['csp_mode'] ?? \Resurrection\Http\SecurityHeaders::DEFAULT_MODE);
    $lines[] = ['title' => 'The Content Security Policy is enforced', 'ok' => $mode === 'enforce',
        'reason' => match ($mode) {
            'enforce' => 'Browsers run only the game\'s own script and style files.',
            'report-only' => 'It is Report only: browsers block nothing and only report what Enforce would block.',
            default => 'It is Off: pages send no policy.',
        }, 'label' => 'Change the policy', 'href' => resurrection_game_settings_address('security', 'csp_mode'), 'set' => 'csp_mode',
        'need' => $mode === 'report-only' ? ['The Content Security Policy only reports', ["Browsers run files that aren't the game's, and only say so."]]
            : ['The Content Security Policy is off', ["Browsers run files that aren't the game's."]],
        'works' => ["browsers run only the game's own files"]];

    $source = isset($stored['sourceurl']) ? resurrection_valid_source_url((string)$stored['sourceurl']) : null;
    $lines[] = ['title' => 'The source code address is set', 'ok' => $source !== null,
        'reason' => match (true) {
            $source === null => 'It is not set, or not an http or https address, so View PHP Source opens the project\'s own source.',
            $source === RESURRECTION_SOURCE_URL => 'View PHP Source opens the project\'s own source: right while you run the game unchanged.',
            default => 'View PHP Source opens ' . $source . '.',
        }, 'label' => 'Set the source code address', 'href' => resurrection_game_settings_address('server', 'sourceurl'), 'set' => 'sourceurl',
        'need' => ["The source code address isn't set", ["View PHP Source opens the project's own source."]],
        'works' => ['the source code address is set']];

    $switch = resurrection_account_mail_switch();
    $blockers = $switch ? resurrection_account_mail_blockers() : [];
    $why = ['serverurl' => 'the game address is not https', 'sender' => 'the sender address is the default or not valid',
        'no-proof' => 'no test mail has been confirmed', 'stale-proof' => 'the test mail was confirmed for another game or sender address'];
    $proof = $switch ? resurrection_account_mail_proof() : null;
    $stopped = implode('; ', array_map(static fn (string $b): string => $why[$b] ?? $b, $blockers));
    $lines[] = ['title' => 'Account mail is off, or on with a confirmed test mail', 'ok' => $blockers === [],
        'reason' => match (true) {
            !$switch => 'Off: password recovery and address checks by mail are not offered.',
            $blockers !== [] => 'Switched on but stopped: ' . $stopped . '.',
            default => 'On, with a test mail confirmed' . ($proof !== null ? ' on ' . $proof['time'] . ' UTC' : '') . '.',
        }, 'label' => 'Open Account Mail', 'href' => 'configuration.php?op=accountmail', 'set' => '',
        'need' => ['Account mail is on, but sends nothing', ['What stops it: %s.', $stopped]],
        'works' => $switch ? ['account mail is on'] : []];

    // Maintenance task 74: a newer release needs attention too, as Staff home's tile said until then; its line leads to the
    // Updates section beside the checklist, which says how to upgrade.
    $enabled = resurrection_update_check_enabled();
    $last = resurrection_update_check_last();
    $newer = $enabled && $last !== null && $last['result'] === 'ok' && $last['latest'] !== null && \Resurrection\Version::compare((string)$last['latest'], \Resurrection\Version::CURRENT) > 0;
    $lines[] = ['title' => $newer ? 'This server runs the latest release' : 'The update check is on', 'ok' => $enabled && !$newer && ($last === null || $last['result'] === 'ok'),
        'reason' => match (true) {
            !$enabled => 'It is off: this server does not ask for new releases, so a fix can go unnoticed.',
            $last === null => 'No check has run yet: the first comes with daily maintenance.',
            $last['result'] !== 'ok' => 'The last check, at ' . $last['time'] . ' UTC, failed: ' . $last['reason'] . '.',
            $newer => 'The last check, at ' . $last['time'] . ' UTC, found Resurrection ' . $last['latest'] . ', newer than this server (see Updates).',
            default => 'The last check, at ' . $last['time'] . ' UTC, found this server up to date.',
        }, 'label' => $newer ? 'See Updates' : 'Change the update check', 'href' => $newer ? '#rz-update-title' : resurrection_game_settings_address('server', 'update_check'), 'set' => $newer ? '' : 'update_check',
        'need' => match (true) {
            !$enabled => ['The update check is off', ['A fix can go unnoticed.']],
            $newer => ['A newer release is out', ['Resurrection %s. This server runs %s.', (string)$last['latest'], \Resurrection\Version::CURRENT]],
            default => ['The last update check failed', ['It said: %s.', (string)($last['reason'] ?? '')]],
        }, 'works' => ['the update check is on']];
    return $lines;
}

/**
 * How daily maintenance stands, by the last attempt as it records it (time in UTC, path, result; checked as resurrection_maintenance_last_run()
 * checks it, from the stored row): 'never', 'failed', 'late' or 'fine', the attempt, when it was, and a game day's length in seconds. The
 * setup checklist, Staff Home and Web Maintenance ask it, so that the three never disagree. Reading it writes nothing.
 * @return array{state: string, run: array{time: string, path: string, result: string}|null, when: int, day: int, late: bool}
 */
function resurrection_game_settings_maintenance(int $now): array {
    $stored = resurrection_game_settings_stored();
    $perday = filter_var($stored['daysperday'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 6]]) ?: 4;
    $day = intdiv(86400, $perday);
    $run = json_decode((string)($stored['maintenance_last_run'] ?? ''), true);
    $when = is_array($run) && is_string($run['time'] ?? null) && in_array($run['path'] ?? null, ['cli', 'web'], true)
        && in_array($run['result'] ?? null, ['complete', 'already-complete', 'locked', 'failed'], true) ? strtotime($run['time'] . ' UTC') : false;
    if ($when === false) return ['state' => 'never', 'run' => null, 'when' => 0, 'day' => $day, 'late' => false];
    $late = $now - $when > $day + RESURRECTION_GAME_SETTINGS_MAINTENANCE_MARGIN;
    return ['state' => $run['result'] === 'failed' ? 'failed' : ($late ? 'late' : 'fine'), 'run' => ['time' => $run['time'], 'path' => $run['path'], 'result' => $run['result']], 'when' => $when, 'day' => $day, 'late' => $late];
}

/** "Start each day later by" in words: "No later", "5 minutes", "1 hour 30 minutes", and to the second for a value between two steps. */
function resurrection_game_settings_later(int $seconds): string {
    if ($seconds === 0) return 'No later';
    $parts = [];
    foreach ([[3600, 'hour'], [60, 'minute'], [1, 'second']] as [$length, $unit]) {
        $count = intdiv(abs($seconds), $length) % ($length === 3600 ? PHP_INT_MAX : 60);
        if ($count > 0) $parts[] = $count . ' ' . $unit . ($count === 1 ? '' : 's');
    }
    return ($seconds < 0 ? '-' : '') . implode(' ', $parts);
}

/**
 * The choices a setting's box offers, each value and its words: a yes or no, a list the layout declares, or a number shown as a
 * choice ('choices', resurrection_game_settings_schema()). Null for a box to type in.
 * @param array<string, mixed> $descriptor
 * @return array<array-key, string>|null
 */
function resurrection_game_settings_choices(array $descriptor): ?array {
    if ($descriptor['type'] === 'bool') return ['0' => 'No', '1' => 'Yes'];
    return $descriptor['type'] === 'enum' ? $descriptor['options'] : $descriptor['choices'] ?? null;
}

/** A value in the words the page uses for it: a choice's words, "(empty)" for nothing. */
function resurrection_game_settings_display(array $descriptor, string $value): string {
    $choices = resurrection_game_settings_choices($descriptor);
    if ($choices !== null) return $choices[$value] ?? (!empty($descriptor['later']) && preg_match('/\A-?[0-9]{1,9}\z/', $value) === 1 ? resurrection_game_settings_later((int)$value) : ($value === '' ? '(empty)' : $value));
    return $value === '' ? '(empty)' : $value;
}

/** Whether a setting's control is a text box of several lines (a text longer than a line takes). */
function resurrection_game_settings_textbox(array $descriptor): bool {
    return $descriptor['type'] === 'string' && !isset($descriptor['chars']) && ($descriptor['length'] ?? 0) > RESURRECTION_SETTING_LENGTH;
}

/**
 * Why the value the form shows for a setting is not one a save could store (Maintenance task 12), or null: a choice
 * that is not one of the options, a number outside its range or not a number, a name longer than a stored location
 * holds, or text longer than the setting takes. The form shows such a value as it is, marked beside the label with a line
 * after the help, and a save keeps it unless the operator changes it.
 * @return array{0: string, 1: string}|null [the mark, the line]
 */
function resurrection_game_settings_problem(array $descriptor, string $value): ?array {
    if (!empty($descriptor['oneline']) && preg_match('/\p{Cc}/u', $value) !== 0) {
        return ['Not a valid value', 'The stored name holds a line break or another control character. It is kept until you save another.'];
    }
    if (isset($descriptor['chars']) && mb_strlen($value, 'UTF-8') > $descriptor['chars']) {
        return ['Too long', 'The stored name is longer than the ' . $descriptor['chars'] . ' characters ' . (!empty($descriptor['oneline']) ? 'this setting takes' : 'a stored location holds') . '. It is kept until you save another.'];
    }
    try {
        \Resurrection\Http\SettingDescriptor::value($descriptor, $value);
        return null;
    } catch (InvalidArgumentException) {
    }
    return match (true) {
        $descriptor['type'] === 'enum' => ['Not a valid choice', 'The stored value is not one of the choices. It is kept until you pick one.'],
        in_array($descriptor['type'], ['int', 'range', 'floatrange'], true) && preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $value) === 1
            => ['Outside the range', 'The stored value is outside the range. It is kept until you save another.'],
        $descriptor['type'] === 'string' && \Resurrection\Http\SettingDescriptor::tooLong($descriptor, $value) => ['Too long', 'The stored text is longer than this setting takes. It is kept until you save another.'],
        default => ['Not a valid value', 'The stored value is not one this setting takes. It is kept until you save another.'],
    };
}

/**
 * The control for a setting, its value escaped. $attributes is what stands in its tag beside its name and its id
 * (resurrection_staff_told()). $shown is the value the game uses when the page shows another one (a refused save's, or one that is
 * asked about): the script counts it as a change. A value shown, or stored, that is not one of the choices is one of its own, so
 * that it is kept as it is. A number goes in a plain box, which a browser sends back whatever was typed (a number box would drop it).
 * @param array<string, mixed> $descriptor
 */
function resurrection_game_settings_control(string $key, array $descriptor, string $value, string $attributes = '', ?string $shown = null): string {
    $h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $common = ' name="' . $h($key) . '" id="rz-set-' . $h($key) . '"' . $attributes
        . ($shown !== null && $shown !== $value ? ' data-rz-stored="' . str_replace(["\r", "\n"], ['&#13;', '&#10;'], $h($shown)) . '"' : '');
    $choices = resurrection_game_settings_choices($descriptor);
    if ($choices !== null) {
        // A value of its own stands first, or where it comes among the numbers: 7 minutes 30 seconds after 5 minutes.
        $own = [];
        foreach ([$shown ?? $value, $value] as $kept) {
            if (array_key_exists($kept, $choices)) continue;
            $words = resurrection_game_settings_display($descriptor, $kept);
            $own[$kept] = resurrection_game_settings_problem($descriptor, $kept) === null ? $words : $words . ' (not a valid choice)';
        }
        if ($own !== []) {
            $choices = $own + $choices;
            if (!empty($descriptor['later']) && array_filter(array_keys($own), static fn ($kept): bool => preg_match('/\A-?[0-9]{1,9}\z/', (string)$kept) !== 1) === []) ksort($choices, SORT_NUMERIC);
        }
        $html = '';
        foreach ($choices as $choice => $words) $html .= '<option value="' . $h($choice) . '"' . ((string)$choice === $value ? ' selected' : '') . '>' . $h($words) . '</option>';
        return '<select' . $common . '>' . $html . '</select>';
    }
    if (resurrection_game_settings_textbox($descriptor)) {
        // A long text keeps its new lines; the first one after the tag would be dropped by the parser, so one is added.
        return '<textarea' . $common . ' rows="4">' . "\n" . $h($value) . '</textarea>';
    }
    $more = match ($descriptor['type']) {
        'int', 'range' => ' inputmode="numeric" autocomplete="off"',
        'floatrange' => ' inputmode="decimal" autocomplete="off"',
        default => '',
    };
    if (isset($descriptor['chars'])) $more .= ' maxlength="' . (int)$descriptor['chars'] . '"';
    return '<input type="text"' . $common . ' value="' . $h($value) . '"' . $more . '>';
}

/**
 * Game Settings' settings as the layout declares them (Maintenance task 12), each with the default the game's own code
 * reads it with (resurrection_core_defaults()), so that a setting with no stored row shows the value the game uses; the
 * village's and the inn's names hold at most RESURRECTION_LOCATION_LENGTH characters, and the sender name for game mail
 * (Maintenance task 19) at most RESURRECTION_MAIL_FROM_NAME_LENGTH, on one line. The day's two numbers are chosen from their steps
 * (maintenance task 78); what a save takes for them is what their declarations say, as before.
 * @param array<int|string, mixed> $layout
 * @return array<string, array<string, mixed>>
 */
function resurrection_game_settings_schema(array $layout): array {
    $schema = \Resurrection\Http\SettingDescriptor::declare($layout);
    foreach (resurrection_core_defaults() as $key => $default) {
        if (isset($schema[$key])) $schema[$key]['default'] = $default;
    }
    foreach (RESURRECTION_GAME_SETTINGS_NAMES as $key => $name) {
        if (isset($schema[$key])) $schema[$key]['label'] = $name;
    }
    foreach (['villagename', 'innname'] as $key) {
        if (isset($schema[$key])) $schema[$key]['chars'] = RESURRECTION_LOCATION_LENGTH;
    }
    // Maintenance task 19: the sender name, one line of at most RESURRECTION_MAIL_FROM_NAME_LENGTH characters.
    if (isset($schema['mailfromname'])) {
        $schema['mailfromname'] = ['chars' => RESURRECTION_MAIL_FROM_NAME_LENGTH, 'oneline' => true, 'length' => 4 * RESURRECTION_MAIL_FROM_NAME_LENGTH] + $schema['mailfromname'];
    }
    if (isset($schema['daysperday'])) {
        $days = range((int)$schema['daysperday']['min'], (int)$schema['daysperday']['max']);
        $schema['daysperday']['choices'] = array_combine($days, array_map('strval', $days));
    }
    if (isset($schema['gameoffsetseconds'])) {
        $steps = range(0, (int)$schema['gameoffsetseconds']['max'], RESURRECTION_GAME_SETTINGS_LATER_STEP);
        $schema['gameoffsetseconds'] = ['later' => true, 'choices' => array_combine($steps, array_map('resurrection_game_settings_later', $steps))] + $schema['gameoffsetseconds'];
    }
    return $schema;
}

/**
 * A setting's value as the form shows it and the game acts on it: the stored value, or the default the game reads when
 * none is stored; a yes or no setting is Yes for any value the game reads as true ("1"), and No for the rest ("0").
 */
function resurrection_game_settings_effective(array $descriptor, ?string $stored): string {
    $value = $stored ?? (string)$descriptor['default'];
    if ($descriptor['type'] === 'bool') return $value === '' || $value === '0' ? '0' : '1';
    return $value;
}

/**
 * The value the form shows for each setting, from the stored rows (resurrection_settings_values()).
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $stored
 * @return array<string, string>
 */
function resurrection_game_settings_shown(array $schema, array $stored): array {
    $shown = [];
    foreach ($schema as $key => $descriptor) {
        $shown[$key] = resurrection_game_settings_effective($descriptor, isset($stored[$key]) ? (string)$stored[$key] : null);
    }
    return $shown;
}

/** A group's form's intent: the settings it declares and the values it shows. */
function resurrection_game_settings_context(string $group, array $schema, array $shown): string {
    $contract = [];
    foreach ($schema as $key => $descriptor) {
        unset($descriptor['label'], $descriptor['choices'], $descriptor['later']);
        if (isset($descriptor['options'])) $descriptor['options'] = array_keys($descriptor['options']);
        $contract[$key] = $descriptor;
    }
    ksort($contract);
    ksort($shown);
    return hash('sha256', json_encode(['game-settings', $group, $contract, $shown], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Keeps what a group's form about to be drawn shows, for its save (Maintenance task 12): the values go in the session, each group's by
 * themselves since maintenance task 78, and the form's one-use token is bound to them. Drawing the same group again replaces both, so
 * only its newest form can be saved; another group's stays as it is.
 */
function resurrection_game_settings_remember(string $group, array $schema, array $shown): string {
    $_SESSION['game_settings_shown'][$group] = $shown;
    return resurrection_game_settings_context($group, $schema, $shown);
}

/** What the group's form last drawn in this session showed, or [] when none was. */
function resurrection_game_settings_snapshot(string $group): array {
    $shown = $_SESSION['game_settings_shown'][$group] ?? null;
    return is_array($shown) ? $shown : [];
}

/**
 * Whether a value sent is the one the form showed (Maintenance task 12): exactly, or as a browser sends that value
 * back: a text box sends its lines with CR LF whatever they were, and a one-line field drops line breaks.
 */
function resurrection_game_settings_same(array $descriptor, string $sent, string $shown): bool {
    if ($sent === $shown) return true;
    if (resurrection_game_settings_textbox($descriptor)) {
        $lines = static fn (string $text): string => str_replace(["\r\n", "\r"], "\n", $text);
        return $lines($sent) === $lines($shown);
    }
    if (in_array($descriptor['type'], ['bool', 'enum'], true)) return false;
    return $sent === str_replace(["\r", "\n"], '', $shown);
}

/**
 * The settings a submission changes from what the form showed: key => the value sent, in the form's order. A value sent
 * as the form showed it is no change, whatever is stored now, so a save never writes a value nobody touched. $schema holds the
 * group's own settings alone, so another group's is refused with the rest of the form.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $shown
 * @param array<array-key, mixed> $input
 * @return array<string, string>
 * @throws InvalidArgumentException a field that is not one of the form's settings, or none at all (as 1.1.2's form)
 */
function resurrection_game_settings_submitted(array $schema, array $shown, array $input): array {
    unset($input['csrf_token'], $input['action_token']);
    if ($input === []) throw new InvalidArgumentException('Empty mutation.');
    $sent = [];
    foreach ($input as $key => $value) {
        if (!is_string($key) || !isset($schema[$key]) || !array_key_exists($key, $shown)) throw new InvalidArgumentException('Undeclared setting.');
        if (!is_string($value)) throw new InvalidArgumentException('Invalid setting value.');
        $sent[$key] = $value;
    }
    $changes = [];
    foreach ($schema as $key => $descriptor) {
        if (isset($sent[$key]) && !resurrection_game_settings_same($descriptor, $sent[$key], (string)$shown[$key])) $changes[$key] = $sent[$key];
    }
    return $changes;
}

/**
 * Why a value sent for a setting cannot be saved, in one line to stand beside its box, or null: every kind of value it can be (until
 * maintenance task 78 some of these were a bare page). A sender name for game mail with a control character comes first, whatever else is
 * wrong with it.
 * @param array<string, mixed> $descriptor
 */
function resurrection_game_settings_why(string $key, array $descriptor, string $value): ?string {
    if (preg_match('//u', $value) !== 1) return (string)translate_inline("That couldn't be read. Type it again.");
    if (!empty($descriptor['oneline']) && preg_match('/\p{Cc}/u', $value) !== 0) return (string)translate_inline('Use one line of text, with no line break or other control character.');
    if (str_contains($value, "\0")) return (string)translate_inline("That couldn't be read. Type it again.");
    $long = static fn (int $most): string => (string)sprintf_translate('Too long. It holds %s characters, and this has %s.', number_format($most), number_format(mb_strlen($value, 'UTF-8')));
    if (isset($descriptor['chars']) && mb_strlen($value, 'UTF-8') > $descriptor['chars']) return $long($descriptor['chars']);
    try {
        \Resurrection\Http\SettingDescriptor::value($descriptor, $value);
    } catch (InvalidArgumentException) {
        if (resurrection_game_settings_choices($descriptor) !== null) return (string)translate_inline('Choose from what stands here.');
        return match ($descriptor['type']) {
            'string' => isset($descriptor['length']) ? (string)sprintf_translate('Too long. It holds %s bytes, and this has %s.', number_format($descriptor['length']), number_format(strlen($value))) : $long(RESURRECTION_SETTING_LENGTH),
            'amount' => (string)translate_inline('Use a whole number, or one with a percent sign after it, with no commas: -6 or 5%.'),
            'floatrange' => (string)sprintf_translate('Use a number from %s to %s, with no commas.', (string)$descriptor['min'], (string)$descriptor['max']),
            default => (int)$descriptor['min'] === -2147483647 && preg_match('/\A-?(?:0|[1-9][0-9]*)\z/', $value) !== 1 ? (string)translate_inline('Use a whole number, with no commas.')
                // A top that is PHP's own is no rule of the setting's, as its help says (maintenance task 91), unless a number past it is what was
                // typed: that is told both ends, as resurrection_editor_whole() has it. With neither end its own both are named.
                : ((int)$descriptor['max'] === 2147483647 && (int)$descriptor['min'] !== -2147483647 && !(preg_match('/\A[1-9][0-9]*\z/', $value) === 1 && (float)$value > 2147483647) ? (string)sprintf_translate('Use a whole number, %s or more, with no commas.', (string)(int)$descriptor['min'])
                    : (string)sprintf_translate('Use a whole number from %s to %s, with no commas.', (string)(int)$descriptor['min'], (string)(int)$descriptor['max'])),
        };
    }
    if (!isset($descriptor['length']) && mb_strlen($value, 'UTF-8') > RESURRECTION_SETTING_LENGTH) return $long(RESURRECTION_SETTING_LENGTH);
    if ($key === 'serverurl') {
        require_once __DIR__ . '/server_url.php';
        if (resurrection_valid_server_url($value) === null) return (string)translate_inline('Use the full address players use, starting with https:// or http://, such as https://game.example.org/.');
    }
    if ($key === 'sourceurl') {
        require_once __DIR__ . '/source_link.php';
        if (resurrection_valid_source_url($value) === null) return (string)translate_inline('Use a full address that starts with https:// or http://.');
    }
    return null;
}

/**
 * Everything a save is refused for, all of it at once: setting => why, in the settings' order. Each change by itself
 * (resurrection_game_settings_why()); then the rules between settings, each only when one of its settings changes, so that a pair nobody
 * touched never stops a save: a lowest above a highest, beside both, and a day that starts later than a game day lasts. $namespace is the
 * module whose settings they are (maintenance task 78b), with rules of its own.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $values what the changes are made against: every setting as it is stored now
 * @param array<string, string> $changes
 * @return array<string, string>
 */
function resurrection_game_settings_wrong(array $schema, array $values, array $changes, string $namespace = 'core'): array {
    $wrong = [];
    foreach ($changes as $key => $value) {
        // A module's setting has nothing to do with the core's of the same name.
        $why = resurrection_game_settings_why($namespace === 'core' ? $key : '', $schema[$key], $value);
        if ($why !== null) $wrong[$key] = $why;
    }
    $state = array_replace($values, $changes);
    foreach (resurrection_settings_pairs($namespace) as [$low, $high]) {
        if (!isset($schema[$low], $schema[$high], $state[$low], $state[$high]) || isset($wrong[$low]) || isset($wrong[$high])) continue;
        if (!array_key_exists($low, $changes) && !array_key_exists($high, $changes)) continue;
        if ((float)$state[$low] <= (float)$state[$high]) continue;
        $wrong[$low] = (string)sprintf_translate('This can\'t be above "%s", which is %s.', $schema[$high]['label'], $state[$high]);
        $wrong[$high] = (string)sprintf_translate('This can\'t be below "%s", which is %s.', $schema[$low]['label'], $state[$low]);
    }
    if ($namespace === 'cedrikspotions') $wrong += resurrection_game_settings_wrong_potions($schema, $state, $changes, $wrong);
    if ($namespace === 'core' && isset($schema['daysperday'], $schema['gameoffsetseconds']) && !isset($wrong['daysperday']) && !isset($wrong['gameoffsetseconds'])
        && (array_key_exists('daysperday', $changes) || array_key_exists('gameoffsetseconds', $changes))) {
        $length = intdiv(86400, max(1, (int)$state['daysperday']));
        if ((int)$state['gameoffsetseconds'] > $length) $wrong['gameoffsetseconds'] = (string)sprintf_translate("A game day lasts %s then, and this can't be longer.", resurrection_game_settings_later($length));
    }
    return array_intersect_key(array_replace($schema, $wrong), $wrong);
}

/**
 * Cedrik's own rules (resurrection_settings_rules()), in words: no potion gives less than nothing, and while the cost is random the one it has
 * now is from the lowest to the highest. That one is said beside the cost, beside the end it is past, and beside "random" where that is what was
 * changed.
 * @param array<string, array<string, mixed>> $schema
 * @param array<string, string> $state
 * @param array<string, string> $changes
 * @param array<string, string> $wrong what is wrong already
 * @return array<string, string>
 */
function resurrection_game_settings_wrong_potions(array $schema, array $state, array $changes, array $wrong): array {
    $found = [];
    foreach (RESURRECTION_CEDRIK_GAINS as $key) {
        if (isset($changes[$key]) && !isset($wrong[$key]) && (int)$state[$key] < 0) $found[$key] = (string)translate_inline("This can't be below 0.");
    }
    $of = ['random', 'minrand', 'maxrand', 'randcost'];
    if (array_intersect($of, array_keys($changes)) === [] || array_intersect($of, array_keys($wrong)) !== [] || $state['random'] !== '1') return $found;
    $cost = (int)$state['randcost'];
    if ($cost >= (int)$state['minrand'] && $cost <= (int)$state['maxrand']) return $found;
    [$end, $itsown, $theother] = $cost < (int)$state['minrand'] ? ['minrand', 'This can\'t be below "%s", which is %s.', 'This can\'t be above "%s", which is %s.'] : ['maxrand', 'This can\'t be above "%s", which is %s.', 'This can\'t be below "%s", which is %s.'];
    $found['randcost'] = (string)sprintf_translate($itsown, $schema[$end]['label'], $state[$end]);
    $found[$end] = (string)sprintf_translate($theother, $schema['randcost']['label'], $state['randcost']);
    if (isset($changes['random'])) $found['random'] = (string)sprintf_translate('With this on, "%s" has to be from the lowest to the highest.', $schema['randcost']['label']);
    return $found;
}

/**
 * The settings that ask first that a save changes, in RESURRECTION_CONFIRM_SETTINGS' order.
 * @param array<string, string> $changes
 * @return list<string>
 */
function resurrection_game_settings_asks(array $changes): array {
    return array_values(array_filter(RESURRECTION_CONFIRM_SETTINGS, static fn (string $key): bool => array_key_exists($key, $changes)));
}

/** The intent a confirmation is bound to: the form the save was made from, and exactly the changes it makes. */
function resurrection_game_settings_confirm_context(string $context, array $changes): string {
    ksort($changes, SORT_STRING);
    return hash('sha256', json_encode(['game-settings-confirm', $context, $changes], JSON_THROW_ON_ERROR));
}

/** A count from the database (read only). */
function resurrection_game_settings_count(string $sql, array $parameters = []): int {
    $rows = db_query($sql, true, $parameters);
    return (int)($rows[0]['n'] ?? 0);
}

/**
 * What each dangerous change will do, in plain words, with counts where they are cheap and read only.
 * @param array<string, string> $before the values the form showed
 * @param array<string, string> $after those values with the save's changes
 * @param list<string> $asks the dangerous settings that change
 * @return array<string, list<string>> key => its lines
 */
function resurrection_game_settings_effects(array $schema, array $before, array $after, array $asks, ?int $now = null): array {
    $now ??= time();
    $value = static fn (array $state, string $key): string => (string)($state[$key] ?? $schema[$key]['default'] ?? '');
    $plural = static fn (int $n, string $one, string $many): string => number_format($n) . ' ' . ($n === 1 ? $one : $many);
    $effects = [];
    foreach ($asks as $key) {
        $old = $value($before, $key); $new = $value($after, $key);
        $lines = [];
        switch ($key) {
            case 'csp_mode':
                $lines[] = match (\Resurrection\Http\SecurityHeaders::mode($new)) {
                    'enforce' => 'Every page will send the Content Security Policy: browsers run only the game\'s own script and style files. A third-party module that prints inline script or inline style stops working on its pages.',
                    'report-only' => 'Every page will send the policy as Content-Security-Policy-Report-Only: browsers block nothing and only report in their console what Enforce would block. Script slipped into a page is no longer stopped.',
                    default => 'Pages will send no Content Security Policy, so nothing stops script slipped into a page. The frame and content-type protection and the Referrer-Policy are still sent.',
                };
                $lines[] = 'It takes effect on the next page anyone loads.';
                break;
            case 'villagename':
                $accounts = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE location=?', [$old]);
                $companions = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('companions') . ' WHERE companionlocation=?', [$old]);
                $mounts = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mounts') . ' WHERE mountlocation=?', [$old]);
                $lines[] = 'The main village will be called ' . $new . ' everywhere the game names it.';
                $lines[] = 'Everything stored at ' . $old . ' moves to the new name: ' . $plural($accounts, 'account', 'accounts') . ', '
                    . $plural($companions, 'companion', 'companions') . ' and ' . $plural($mounts, 'mount', 'mounts') . '.';
                $lines[] = 'Modules are told through the changesetting hook, so that they can move what they store. The bundled modules store no name of the main village.';
                break;
            case 'daysperday':
            case 'gameoffsetseconds':
                if ($key === 'gameoffsetseconds' && in_array('daysperday', $asks, true)) {
                    $lines[] = 'What this does together with the change to New days in a real day is described there.';
                    break;
                }
                $was = resurrection_game_settings_day((int)$value($before, 'daysperday'), (int)$value($before, 'gameoffsetseconds'), $now);
                $will = resurrection_game_settings_day((int)$value($after, 'daysperday'), (int)$value($after, 'gameoffsetseconds'), $now);
                if ($was['date'] !== $will['date']) {
                    $lines[] = 'The game\'s date changes from ' . $was['date'] . ' to ' . $will['date'] . ' as soon as this is saved: every player gets a new day at their next page, and daily maintenance can run again at once.';
                } else {
                    $lines[] = 'The game\'s date stays ' . $was['date'] . '.';
                }
                $lines[] = 'A game day will last ' . resurrection_game_settings_duration($will['length']) . ' (now ' . resurrection_game_settings_duration($was['length']) . ').';
                $lines[] = 'The next new day will begin at ' . gmdate('Y-m-d H:i', $will['next']) . ' UTC, in ' . resurrection_game_settings_duration($will['next'] - $now)
                    . ' (now ' . gmdate('Y-m-d H:i', $was['next']) . ' UTC, in ' . resurrection_game_settings_duration($was['next'] - $now) . ').';
                break;
            case 'oldmail':
                // Maintenance task 12: from 1 to 3650 days; a stored value outside the range is used as its nearest end, as
                // daily maintenance reads it (getsetting()).
                $days = static fn (string $value): int => (int)resurrection_bounded_setting('oldmail', $value);
                $cutoff = static fn (string $value): string => date('Y-m-d H:i:s', (int)strtotime('-' . $days($value) . ' days', $now));
                $total = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail'));
                $count = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail') . ' WHERE sent<?', [$cutoff($new)]);
                $current = resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('mail') . ' WHERE sent<?', [$cutoff($old)]);
                $lines[] = 'Daily maintenance will delete player mail, read or unread, older than ' . $days($new) . ' days.';
                // Maintenance task 14: the sentence read "that is 0 messages of the 0 players have now".
                $lines[] = 'At its next run that is ' . number_format($count) . ' of the ' . $plural($total, 'message', 'messages') . ' players have now (' . number_format($current) . ' at the current setting).';
                break;
            case 'expirecontent':
                $days = (int)$new;
                $older = static function (int $days) use ($now): array {
                    if ($days <= 0) return [0, 0];
                    $cutoff = date('Y-m-d H:i:s', (int)strtotime('-' . $days . ' days', $now));
                    require_once __DIR__ . '/posts.php';
                    [$old, $values] = resurrection_old_talk($cutoff);
                    return [resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('commentary') . ' WHERE ' . $old, $values),
                        resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('news') . ' WHERE newsdate<?', [$cutoff])];
                };
                if ($days <= 0) {
                    $lines[] = 'Daily maintenance will stop deleting news, the record of what staff took down, what was said at closed places and logs by age: they are kept for good. What is said at the other places stays either way, until its author or staff take it down. Referrer records still go when not seen for a month.';
                } else {
                    [$comments, $news] = $older($days);
                    [$commentsNow, $newsNow] = $older((int)$old);
                    $lines[] = 'Daily maintenance will delete news, the record of what staff took down and what was said at closed places (the clan halls, the Rock, the Hunter\'s Lodge, the Shades, Staff Chat and the notes on petitions) older than ' . $days . ' days, debug log lines older than '
                        . (int)round($days / 10) . ' days, game log lines older than a month, and referrer records not seen for ' . $days . ' days or a month, whichever is shorter. What is said at the other places stays until its author or staff take it down.';
                    $lines[] = 'At its next run that is ' . $plural($comments, 'comment', 'comments') . ' said at closed places' . ' and ' . $plural($news, 'news line', 'news lines')
                        . ((int)$old > 0 ? ' (' . number_format($commentsNow) . ' and ' . number_format($newsNow) . ' at the current setting).' : ' (the current setting keeps them all).');
                }
                break;
            case 'expiretrashacct':
            case 'expirenewacct':
            case 'expireoldacct':
                // Each rule as lib/char_expiration.php's resurrection_expire_rules() writes it.
                $rule = static function (string $key, int $days) use ($now): int {
                    if ($days <= 0) return 0;
                    $parameters = [NO_ACCOUNT_EXPIRATION, date('Y-m-d H:i:s', (int)strtotime('-' . $days . ' days', $now))];
                    return match ($key) {
                        'expiretrashacct' => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND regdate<? AND laston<=regdate', $parameters),
                        'expirenewacct' => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND laston<? AND level=1 AND dragonkills=0', $parameters),
                        default => resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE (superuser&?)=0 AND laston<?', $parameters),
                    };
                };
                if ((int)$new <= 0) {
                    $lines[] = match ($key) {
                        'expiretrashacct' => 'Account expiry will no longer delete accounts that have never signed in.',
                        'expirenewacct' => 'Account expiry will no longer delete level 1 accounts for being idle.',
                        default => 'Account expiry will no longer delete accounts for being idle, and sends no warning mail.',
                    };
                } else {
                    $what = match ($key) {
                        'expiretrashacct' => 'accounts made more than %d days ago that have never signed in',
                        'expirenewacct' => 'level 1 accounts with no dragon kills that have not signed in for %d days',
                        default => 'accounts that have not signed in for %d days',
                    };
                    $lines[] = 'Account expiry will delete ' . sprintf($what, (int)$new) . ': ' . $plural($rule($key, (int)$new), 'account', 'accounts') . ' now ('
                        . number_format($rule($key, (int)$old)) . ' at the current setting).';
                }
                if ($key === 'expireoldacct' && (int)$new > 0 && ((int)$old <= 0 || (int)$new < (int)$old)) {
                    $lines[] = 'The warning mail goes out five days before this rule, so an account already past it at the next run is deleted then, warned or not.';
                }
                break;
        }
        $effects[$key] = $lines;
    }
    if (array_intersect($asks, ['expiretrashacct', 'expirenewacct', 'expireoldacct']) !== []) {
        require_once __DIR__ . '/char_expiration.php';
        $total = static function (array $state) use ($value, $now): int {
            [$rules, $parameters] = resurrection_expire_rules((int)$value($state, 'expireoldacct'), (int)$value($state, 'expirenewacct'), (int)$value($state, 'expiretrashacct'), $now);
            return resurrection_game_settings_count('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE ' . $rules, $parameters);
        };
        $effects['accounts'] = ['In all, the next account expiry (during daily maintenance, at most once every 23 hours) would delete '
            . $plural($total($after), 'account', 'accounts') . ' at these settings, ' . number_format($total($before)) . ' at the current ones. Accounts marked never to expire are kept.'];
    }
    return $effects;
}

/**
 * Saves a save's changes in one transaction (Maintenance task 12), against the stored rows, locked. The changes are
 * checked again against the other settings as they are now, as someone else may have changed one of them since the form
 * was drawn. Only the changed settings are stored, logged and told to modules (resurrection_settings_write()), each
 * logged from the value stored now; every other row stays as it is, whoever changed it. $namespace is the module whose
 * settings they are (maintenance task 78b), which has to be installed still: play itself changes some of them.
 *
 * $drawn is what the form showed: a setting saved here whose value was another by then, under the lock, had changed
 * meanwhile, by another's save or by play, and the save replaces it and says so (maintenance task 94).
 *
 * @param array<string, array<string, mixed>> $schema every setting's
 * @param array<string, string> $changes
 * @param array<string, string> $drawn
 * @return array{saved: list<string>, wrong: array<string, string>, replaced: array<string, string>} the settings whose stored value
 *   is another now, or, with nothing saved, why the save was refused (resurrection_game_settings_wrong()); and of the saved, those
 *   that had changed meanwhile, each with the value the save replaced
 */
function resurrection_game_settings_save(array $schema, array $changes, string $namespace = 'core', array $drawn = []): array {
    $wrong = [];
    $replaced = [];
    try {
        $saved = resurrection_player_mutation(function () use ($schema, $changes, $namespace, $drawn, &$wrong, &$replaced): array {
            check_su_access(SU_EDIT_CONFIG);
            if ($namespace !== 'core' && db_query('SELECT modulename FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, [$namespace]) === []) throw new DomainException('Module removed.');
            $stored = resurrection_settings_values($namespace, true);
            $current = resurrection_game_settings_shown($schema, $stored);
            $wrong = resurrection_game_settings_wrong($schema, $current, $changes, $namespace);
            if ($wrong !== []) throw new DomainException('Refused settings.');
            resurrection_settings_rules($namespace, $schema, array_replace($current, $changes), array_keys($changes));
            resurrection_settings_write($namespace, $stored, $changes);
            $saved = array_values(array_filter(array_keys($changes), static fn (string $key): bool => !array_key_exists($key, $stored) || (string)$stored[$key] !== $changes[$key]));
            foreach ($saved as $key) if (isset($drawn[$key]) && (string)$current[$key] !== (string)$drawn[$key]) $replaced[$key] = (string)$current[$key];
            return $saved;
        });
        return ['saved' => $saved, 'wrong' => [], 'replaced' => $replaced];
    } catch (Throwable $error) {
        $GLOBALS['settings'] = null;
        $GLOBALS['module_settings'] = [];
        invalidatedatacache('game-settings');
        if ($namespace !== 'core') invalidatedatacache('modulesettings-' . $namespace);
        // $wrong is filled inside the transaction.
        if ($wrong !== [] && $error instanceof DomainException) return ['saved' => [], 'wrong' => $wrong, 'replaced' => []];
        throw $error;
    }
}
