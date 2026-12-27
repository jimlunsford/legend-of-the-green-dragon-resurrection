<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/nltoappon.php';
require_once __DIR__ . '/datetime.php';
require_once __DIR__ . '/commentary.php';
require_once __DIR__ . '/player_row.php';
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/graveyard_view.php';
require_once __DIR__ . '/clan_authority.php';
/**
 * The clans' pages (Maintenance task 68, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The clan halls" and the
 * pages after it): the lobby, starting a clan, the hall, the members, the clan's words, the clans and one of them. The
 * pages have no menu of the game's own: the way out stands beside the title and everything else is in the page, as links
 * and buttons. The routes in lib/clan/ decide what happens and call these to show it. The game's words come from the code
 * and are translated as they were; the markup is this file's, not the template's, so that a host's own copy of an older
 * template has it too.
 */

/** The reason's id on a refused form, which that form's address ends in: only a refused page has it, so it opens there. */
const RESURRECTION_CLAN_WHY = 'rz-clan-why';

/** The words kept of a clan's two texts, in characters. */
const RESURRECTION_CLAN_TEXT_LIMIT = 4096;

/**
 * The page's way out, beside its title: the village (villagenav()) without $link, else $label (in the clans' namespace) to
 * $link. It is the one nav of the game's on the page, so no menu column shows but for a module's own links. The village's
 * hook runs as it did when the village was a nav on every page here, and what it blocks stays blocked. Where a module
 * blocks the address, the way out is the village. The dead keep the links they had: the Shades, the clans and the page's
 * way back, in a menu.
 */
function resurrection_clan_way(?string $link = null, string $label = ''): void {
    global $session;
    require_once __DIR__ . '/villagenav.php';
    addnav('Village');
    if (empty($session['user']['alive'])) {
        villagenav();
        addnav('Clan Options');
        addnav('C?List Clans', 'clan.php?op=list');
        if ($link !== null && $link !== 'clan.php?op=list') addnav($label, $link);
        return;
    }
    if ($link === null) villagenav();
    else {
        $args = modulehook('villagenav');
        if (!is_blocked($link)) {
            addnav($label, $link);
            resurrection_way_out($link, $label);
        } elseif (empty($args['handled'])) {
            tlschema('nav');
            addnav(['V?Return to %s', $session['user']['location']], 'village.php');
            tlschema();
        }
    }
    addnav('Clan Options');
}

/**
 * A mark the stylesheet knows a clan's page by (its shorter picture), and the hall's by $page "hall" (no picture over the
 * talk in a low window); it shows nothing.
 */
function resurrection_clan_mark(string $page = ''): void {
    rawoutput('<span class="rz-clan-mark' . ($page === '' ? '' : ' rz-clan-' . $page) . '" hidden></span>');
}

/**
 * What an officer wrote, with its own colors, bold, italics, center and floats, every one it opens closed again inside it
 * (1.1.2 let an open one run on over the talk and the list), and properly nested, which 1.1.2's codes need not be: a color
 * changed inside a centered line closed its span inside the centering. A closing code with nothing to close is dropped.
 */
function resurrection_clan_written(string $text): string {
    global $nestedtags;
    $saved = $nestedtags;
    $nestedtags = [];
    $html = appoencode(nltoappon($text), false);
    $nestedtags = $saved;
    // What is open now, each its tag's name and the opening tag as it was written.
    $open = [];
    $html = (string)preg_replace_callback('/<(\/?)(span|div|b|i|em)\b[^>]*>/', static function (array $tag) use (&$open): string {
        [$whole, $closing, $name] = $tag;
        $close = static fn (array $entries): string => implode('', array_map(static fn (array $entry): string => '</' . $entry[0] . '>', array_reverse($entries)));
        $again = static fn (array $entries): string => implode('', array_column($entries, 1));
        if ($closing === '') {
            if ($name !== 'div') {
                $open[] = [$name, $whole];
                return $whole;
            }
            // A block is never inside a color or a bold: those close before it and open again inside it.
            $from = count($open);
            while ($from > 0 && $open[$from - 1][0] !== 'div') $from--;
            $inside = array_splice($open, $from);
            array_push($open, [$name, $whole], ...$inside);
            return $close($inside) . $whole . $again($inside);
        }
        for ($at = count($open) - 1; $at >= 0 && $open[$at][0] !== $name; $at--);
        if ($at < 0) return '';
        $after = array_slice($open, $at + 1);
        array_splice($open, $at, 1);
        return $close($after) . '</' . $name . '>' . $again($after);
    }, $html);
    foreach (array_reverse($open) as [$name]) $html .= '</' . $name . '>';
    return $html;
}

/** "1 member", "4 members". */
function resurrection_clan_members(int $count): string {
    return $count === 1 ? translate_inline('1 member') : resurrection_shop_format('%s members', [number_format($count)]);
}

/** "no dragon kills", "1 dragon kill", "7 dragon kills". */
function resurrection_clan_kills(int $count): string {
    if ($count <= 0) return translate_inline('no dragon kills');
    return $count === 1 ? translate_inline('1 dragon kill') : resurrection_shop_format('%s dragon kills', [number_format($count)]);
}

/**
 * A rank's name, a host's own from clanranks among them, with its codes; a rank with no name shows its number.
 *
 * @param array<int|string, mixed> $ranks
 */
function resurrection_clan_rank(array $ranks, int $rank): string {
    return (string)($ranks[$rank] ?? $rank);
}

/** The words about where a member is, as the warriors' list says them: online now, or when they were last on. */
function resurrection_clan_seen(mixed $laston, mixed $loggedin): string {
    tlschema('list');
    $there = date('U') - strtotime((string)$laston) < getsetting('LOGINTIMEOUT', 900) && $loggedin;
    $words = $there ? (string)translate_inline('online now') : (string)sprintf_translate('last on: %s', relativedate($laston));
    tlschema();
    return $words;
}

/** "joined 2026-11-01", or "asked 2026-11-01" for one who only asked; nothing where no day is stored. */
function resurrection_clan_since(mixed $day, bool $asked = false): string {
    $day = substr((string)$day, 0, 10);
    if (preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $day) !== 1) return '';
    return resurrection_shop_format($asked ? 'asked %s' : 'joined %s', [$day]);
}

/**
 * A player's row in a clan's list: resurrection_player_row(), the name a link to their page, which leads back here.
 *
 * @param array<string, mixed> $account the account's acctid, name and race
 * @param list<string> $line
 */
function resurrection_clan_person(array $account, array $line, string $rank = '', string $do = ''): string {
    return resurrection_player_row(['acctid' => $account['acctid'], 'name' => $account['name'], 'race' => $account['race'] ?? '',
        'line' => $line, 'rankname' => $rank, 'do' => $do,
        'link' => 'bio.php?char=' . (int)$account['acctid'] . '&ret=' . urlencode($_SERVER['REQUEST_URI'])]);
}

/** One button of the clans' forms: what it does ($face is HTML), sent once, and what it says to a screen reader. */
function resurrection_clan_press(string $face, string $label, string $name = '', string $value = '', string $class = ''): string {
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<button type="submit" class="' . trim(resurrection_button_class() . ' ' . $class) . '"' . resurrection_button_once()
        . ($name === '' ? '' : ' name="' . $escape($name) . '" value="' . $escape($value) . '"')
        // In one piece: the button lays out its contents, and a space between a word and a rank's color would be lost.
        . ' aria-label="' . $escape(trim(full_sanitize($label))) . '"><span>' . $face . '</span></button>';
}

/** A form of these pages, which the page allows. $fields is HTML, the tokens among them; $inner its buttons. */
function resurrection_clan_post(string $url, string $fields, string $inner, string $class = ''): string {
    addnav('', $url);
    return '<form method="POST" action="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
        . ($class === '' ? '' : ' class="' . $class . '"') . '>' . $fields . $inner . '</form>';
}

/**
 * The quiet links of a page, in their order: each an address, which this allows, and its words; a third part is a place on
 * that page. An address a module blocks is not shown.
 *
 * @param list<array{0: string, 1: string, 2?: string}> $links words are plain text, already translated
 * @param string $press a button among them that is a press, or ''
 */
function resurrection_clan_links(array $links, string $class = 'rz-also rz-clanlinks', string $press = ''): string {
    $html = '';
    foreach ($links as $link) {
        if (is_blocked($link[0])) continue;
        addnav('', $link[0]);
        $html .= '<li><a href="' . htmlspecialchars($link[0] . ($link[2] ?? ''), ENT_QUOTES, 'UTF-8') . '">'
            . resurrection_plain_text($link[1]) . '</a></li>';
    }
    if ($press !== '') $html .= '<li class="rz-clanpress">' . $press . '</li>';
    return $html === '' ? '' : '<ul class="' . $class . '">' . $html . '</ul>';
}

// ---------------------------------------------------------------------------------------------------------------------
// Clans in a list.
// ---------------------------------------------------------------------------------------------------------------------

/** One clan as a row: its short name in a frame, its name, which leads to its page, one line and what can be done. */
function resurrection_clan_row(int $id, string $name, string $short, string $line, string $do = ''): string {
    $link = 'clan.php?detail=' . $id;
    $text = '<span class="rz-who-name"><b>' . resurrection_plain_text($name) . '</b></span> <small>' . resurrection_plain_text($line) . '</small>';
    if (is_blocked($link)) $text = '<span class="rz-who-text">' . $text . '</span>';
    else {
        addnav('', $link);
        $text = '<a class="rz-who-text" href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">' . $text . '</a>';
    }
    $short = trim(full_sanitize($short));
    return '<li class="rz-who rz-clanrow">' . ($short === '' ? '' : '<span class="rz-banner">' . resurrection_plain_text($short) . '</span>')
        . $text . $do . '</li>';
}

/**
 * Each clan's short name and its members' dragon kills, without those who only asked.
 *
 * @return array{short: array<int, string>, kills: array<int, int>}
 */
function resurrection_clan_figures(): array {
    $short = $kills = [];
    foreach (db_query('SELECT clanid,clanshort FROM ' . db_prefix('clans'), true, []) as $row) $short[(int)$row['clanid']] = (string)$row['clanshort'];
    foreach (db_query('SELECT clanid,SUM(dragonkills) AS kills FROM ' . db_prefix('accounts') . ' WHERE clanrank>? GROUP BY clanid', true, [CLAN_APPLICANT]) as $row) {
        $kills[(int)$row['clanid']] = (int)$row['kills'];
    }
    return ['short' => $short, 'kills' => $kills];
}

/**
 * "4 members, 7 dragon kills", and "Your clan." on the viewer's own.
 */
function resurrection_clan_row_line(int $members, int $kills, bool $own = false): string {
    $line = resurrection_shop_format('%s, %s', [resurrection_clan_members($members), resurrection_clan_kills($kills)]);
    return $own ? resurrection_shop_format('%s. %s', [$line, translate_inline('Your clan.')]) : $line;
}

/**
 * Ask a clan's applications hook about it, as the application form did, and keep what a module prints meanwhile.
 *
 * @param array<string, mixed> $row the clan's clanid, clanname and c
 * @return array{0: array<string, mixed>, 1: string}
 */
function resurrection_clan_asked_hook(array $row): array {
    $heard = resurrection_village_heard(static function () use (&$row): void { $row = modulehook('clan-applymember', $row); });
    return [$row, $heard];
}

/**
 * The page's one token for "Ask to Join": the player as they are and the clans the page offered.
 *
 * @param array<int|string, mixed> $ranks
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 * @param list<int> $offered
 */
function resurrection_clan_apply_context(array $ranks, array $actor, array $offered): string {
    sort($offered);
    return json_encode(['clan-apply', resurrection_clan_context($ranks, $actor), $offered], JSON_THROW_ON_ERROR);
}

/**
 * The clans the page this session's token was drawn on offered. The token and the player are checked with them when it is
 * spent.
 *
 * @return list<int>
 */
function resurrection_clan_apply_listed(): array {
    $context = $_SESSION['actions']['clan-apply']['context'] ?? null;
    $read = is_string($context) ? json_decode($context, true) : null;
    return is_array($read) && is_array($read[2] ?? null) ? array_values(array_map('intval', $read[2])) : [];
}

/**
 * The fields of a page's "Ask to Join" buttons, made once the page knows which clans it offers; '' with none.
 *
 * @param array<int|string, mixed> $ranks
 * @param list<int> $offered
 */
function resurrection_clan_apply_fields(array $ranks, array $offered): string {
    global $session;
    if ($offered === []) return '';
    $actor = resurrection_clan_account((int)$session['user']['acctid']);
    return $actor === null ? '' : resurrection_action_fields('clan-apply', resurrection_clan_apply_context($ranks, $actor, $offered));
}

/** "Ask to Join" for one clan, the press itself; an address a module blocks has none. */
function resurrection_clan_ask(int $id, string $name, string $fields): string {
    $url = 'clan.php?op=apply&to=' . $id;
    if ($fields === '' || is_blocked($url)) return '';
    $verb = translate_inline('Ask to Join');
    return resurrection_clan_post($url, $fields, resurrection_clan_press(resurrection_plain_text($verb), resurrection_shop_format('%s, %s', [$verb, $name])), 'rz-clanask');
}

/**
 * The clans, most members first: each with a member above applicant, as the application form listed them, with "Ask to
 * Join" where $ask, unless a module hides it from the applications (clan-applymember), whose row stays without the button.
 * Returns '' when there is no clan.
 *
 * @param array<int|string, mixed> $ranks
 */
function resurrection_clan_offers(array $ranks, bool $ask): string {
    $sql = "SELECT MAX(" . db_prefix("clans") . ".clanid) AS clanid,MAX(clanname) AS clanname,count(" . db_prefix("accounts") . ".acctid) AS c FROM " . db_prefix("clans") . " INNER JOIN " . db_prefix("accounts") . " ON " . db_prefix("clans") . ".clanid=" . db_prefix("accounts") . ".clanid WHERE " . db_prefix("accounts") . ".clanrank > " . CLAN_APPLICANT . " GROUP BY " . db_prefix("clans") . ".clanid ORDER BY c DESC";
    $result = db_query($sql);
    $rows = [];
    while ($row = db_fetch_assoc($result)) $rows[] = $row;
    if ($rows === []) return '';
    $figures = resurrection_clan_figures();
    $found = [];
    $offered = [];
    foreach ($rows as $row) {
        $heard = '';
        $handled = false;
        if ($ask) {
            [$asked, $heard] = resurrection_clan_asked_hook($row);
            $handled = !empty($asked['handled']);
            if (!$handled) $row = $asked;
        }
        $id = (int)$row['clanid'];
        $offer = $ask && !$handled;
        if ($offer) $offered[] = $id;
        $found[] = [$id, $row, $heard, $offer];
    }
    $fields = resurrection_clan_apply_fields($ranks, $offered);
    $html = '';
    foreach ($found as [$id, $row, $heard, $offer]) {
        if ($heard !== '') $html .= '<li class="rz-clanheard">' . $heard . '</li>';
        $html .= resurrection_clan_row($id, (string)$row['clanname'], $figures['short'][$id] ?? '',
            resurrection_clan_row_line((int)$row['c'], $figures['kills'][$id] ?? 0),
            $offer ? resurrection_clan_ask($id, (string)$row['clanname'], $fields) : '');
    }
    return '<ul class="rz-people rz-clans">' . $html . '</ul>';
}

// ---------------------------------------------------------------------------------------------------------------------
// The lobby.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The lobby of a player in no clan, and of one who has asked: whoever has asked hears of it first, with "Take It Back" and
 * no other clan's button; else the clans with "Ask to Join", then "Start a Clan" and the waiting area. Then the lobby's
 * story, whole, what the clan-enter hook prints, and, for a player in no clan, 1.1.2's line that they are in none.
 *
 * @param array<int|string, mixed> $ranks
 * @param array<string, mixed> $claninfo
 */
function resurrection_clan_lobby(array $ranks, array $claninfo): void {
    global $session;
    $registrar = getsetting('clanregistrar', '`%Karissa');
    $pending = isset($claninfo['clanid']) && $claninfo['clanid'] > 0;
    if ($pending) {
        rawoutput(resurrection_dead_story([
            resurrection_dead_line("`7You approach `%%s`7 who smiles at you, but lets you know that your application to %s hasn't yet been accepted.", [$registrar, $claninfo['clanname']]),
            resurrection_dead_line("Perhaps you'd like to take a seat in the waiting area, she suggests."),
        ], 'rz-clansaid'));
        $actor = resurrection_clan_account((int)$session['user']['acctid']);
        $back = $actor === null ? '' : resurrection_clan_take_back($ranks, $actor);
        rawoutput(resurrection_clan_links([['clan.php?op=waiting', translate_inline('The Waiting Area')]], 'rz-also rz-clanlinks', $back));
        rawoutput(resurrection_clan_offers($ranks, false));
    } else {
        rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline("You're not in a clan. Ask to join one, or start your own.")) . '</p>');
        $offers = resurrection_clan_offers($ranks, true);
        rawoutput($offers);
        if ($offers === '') {
            rawoutput(resurrection_dead_story([
                resurrection_dead_line('`7You ask %s`7 for a clan membership application form.', [$registrar]),
                resurrection_dead_line("She stares at you blankly for a few moments, then says, \"`5Sorry pal, no one has had enough gumption to start up a clan yet.  Maybe that should be you, eh?`7\""),
            ], 'rz-clansaid'));
            rawoutput(resurrection_clan_start_link(true));
        }
        $links = $offers === '' ? [] : [['clan.php?op=new', translate_inline('Start a Clan')]];
        $links[] = ['clan.php?op=waiting', translate_inline('The Waiting Area')];
        rawoutput(resurrection_clan_links($links));
    }
    rawoutput(resurrection_dead_story([
        resurrection_dead_line("`7You stand in the center of a great marble lobby filled with pillars."),
        resurrection_dead_line("All around the walls of the lobby are various doors which lead to various clan halls."),
        resurrection_dead_line("The doors each possess a variety of intricate mechanisms which are obviously elaborate locks designed to be opened only by those who have been educated on how to operate them."),
        resurrection_dead_line("Nearby, you watch another warrior glance about nervously to make sure no one is watching before touching various levers and knobs on the door."),
        resurrection_dead_line("With a large metallic \"Chunk\" the lock on the door disengages, and the door swings silently open, admitting the warrior before slamming shut.`n`n"),
        resurrection_dead_line("In the center of the lobby sits a highly polished desk, behind which sits `%%s`7, the clan registrar.", [$registrar]),
        resurrection_dead_line("She can take your filing for a new clan, or accept your application to an existing clan.`n`n"),
    ], 'rz-shop-story'));
    modulehook('clan-enter');
    if (!$pending) rawoutput(resurrection_dead_story([resurrection_dead_line('You are not a member of any clan.')], 'rz-shop-story rz-clanafter'));
}

/** "Start a Clan" as the one gold button, where there is no clan to ask. */
function resurrection_clan_start_link(bool $primary): string {
    if (is_blocked('clan.php?op=new')) return '';
    addnav('', 'clan.php?op=new');
    return '<p class="rz-clanstart"><a class="' . resurrection_button_class($primary) . ' rz-button-big" href="clan.php?op=new">'
        . resurrection_plain_text(translate_inline('Start a Clan')) . '</a></p>';
}

/**
 * "Take It Back", the press that withdraws an application.
 *
 * @param array<int|string, mixed> $ranks
 * @param array{acctid:int,clanid:int,clanrank:int} $actor
 */
function resurrection_clan_take_back(array $ranks, array $actor): string {
    $url = 'clan.php?op=withdraw';
    if (is_blocked($url)) return '';
    $verb = translate_inline('Take It Back');
    return resurrection_clan_post($url, resurrection_action_fields('clan-unapply', resurrection_clan_context($ranks, $actor)),
        resurrection_clan_press(resurrection_plain_text($verb), resurrection_shop_format('%s, %s', [$verb, translate_inline('your application')])), 'rz-clanask');
}

// ---------------------------------------------------------------------------------------------------------------------
// Starting a clan.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * "Start a Clan": what it costs beside what the player has, then the form, then the registrar's story, whole. With too little
 * there is no form: her line for what is missing, or both lines. A refused name comes back as typed, her words under the box
 * they are about, at the reason's id, which the form's address always ends in and only a refused page has.
 *
 * @param array{clanname:string, clanshort:string} $typed
 * @param array<string, string> $why the reason under a box, by the box's name, plain text
 * @param string $said HTML over the form: a module's refusal of the names, or the registrar's about the fees
 */
function resurrection_clan_start_page(int $gold, int $gems, array $typed, array $why = [], string $said = ''): void {
    global $session;
    $registrar = getsetting('clanregistrar', '`%Karissa');
    resurrection_clan_mark();
    if ($said !== '') rawoutput($said);
    $needs = '';
    foreach (['gold' => $gold, 'gems' => $gems] as $currency => $fee) {
        if ($fee <= 0) continue;
        $have = (int)$session['user'][$currency];
        $short = $have < $fee;
        $needs .= '<li class="' . ($short ? 'rz-lacks' : 'rz-has') . '"><b>'
            . resurrection_plain_text($currency === 'gold' ? resurrection_shop_amounts($fee) : resurrection_shop_amounts(0, $fee))
            . '</b><span>' . resurrection_plain_text(resurrection_shop_format('You have %s', [number_format($have)])) . '</span>'
            . ($short ? '<span>' . resurrection_plain_text(resurrection_shop_missing($currency === 'gold' ? $fee - $have : 0, $currency === 'gems' ? $fee - $have : 0, false)) . '</span>' : '')
            . '</li>';
    }
    if ($needs !== '') rawoutput('<ul class="rz-needs">' . $needs . '</ul>');
    $goldshort = $session['user']['gold'] < $gold;
    $gemsshort = $session['user']['gems'] < $gems;
    $form = !$goldshort && !$gemsshort;
    $url = 'clan.php?op=new&apply=1';
    if ($form && !is_blocked($url)) {
        $escape = static fn (string $text): string => htmlspecialchars(mb_scrub($text, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fields = '';
        $first = true;
        foreach (['clanname' => ["The clan's name", 50, "5 to 50 letters, spaces, apostrophes or dashes. It's in the list of clans and on every member's page."],
                  'clanshort' => ['Its short name', 5, "2 to 5 letters. It stands beside every member's name in the talk."]] as $name => [$label, $length, $help]) {
            $reason = $why[$name] ?? '';
            $id = 'rz-' . $name;
            $at = '';
            if ($reason !== '') {
                $at = $first ? RESURRECTION_CLAN_WHY : RESURRECTION_CLAN_WHY . '-' . $name;
                $first = false;
            }
            $fields .= '<div class="rz-field"><label for="' . $id . '">' . resurrection_plain_text(translate_inline($label)) . '</label>'
                . '<input type="text" id="' . $id . '" name="' . $name . '" value="' . $escape($typed[$name]) . '" maxlength="' . $length . '" autocomplete="off"'
                . ($at === '' ? '' : ' aria-invalid="true"') . ' aria-describedby="' . trim($at . ' ' . $id . '-help') . '">'
                . ($at === '' ? '' : '<p class="rz-why" id="' . $at . '">' . resurrection_plain_text($reason) . '</p>')
                . '<p class="rz-help" id="' . $id . '-help">' . resurrection_plain_text(translate_inline($help)) . '</p></div>';
        }
        addnav('', $url);
        rawoutput('<form method="POST" class="rz-paperform rz-founding" action="' . htmlspecialchars($url . '#' . RESURRECTION_CLAN_WHY, ENT_QUOTES, 'UTF-8') . '">'
            . resurrection_action_fields('clan-new', resurrection_clan_new_context()) . $fields
            . '<p class="rz-help">' . resurrection_plain_text(translate_inline('No colors in either.')) . '</p>'
            . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>'
            . resurrection_plain_text(translate_inline('Start the Clan')) . '</button></div></form>');
    } else {
        // With no form there is no box to stand under.
        foreach ($why as $reason) rawoutput('<p class="rz-why">' . resurrection_plain_text($reason) . '</p>');
        $lines = [];
        if ($goldshort) $lines[] = resurrection_dead_line("`n`n\"`5Since you do not have enough gold with you, I cannot allow you to apply for a clan,`7\" she says.");
        if ($gemsshort) $lines[] = resurrection_dead_line("`n`n\"`5Since you do not have enough gems with you, I cannot allow you to apply for a clan,`7\" she says.");
        foreach ($lines as $line) rawoutput(resurrection_dead_story([$line], 'rz-clansaid'));
    }
    $story = [
        resurrection_dead_line("`7You approach %s`7 and inquire about starting a new clan.", [$registrar]),
        resurrection_dead_line("She tells you that there are three requirements to starting a clan."),
        resurrection_dead_line("First, you have to decide on a full name for your clan."),
        resurrection_dead_line("Second, you have to decide on an abbreviation for your clan."),
        resurrection_dead_line("Third you have to decide on whether or not you're willing to give up the fees that are required to start the clan."),
        resurrection_dead_line("This fee is used to tailor the locks on your clan door to you and your members.`n"),
        resurrection_dead_line("The fees are as follows:`nGold: `^%s`7`nGems: `%%s`7", [number_format($gold), number_format($gems)]),
    ];
    if ($form) $story[] = resurrection_dead_line("`n`n\"`5If you're ok with these three requirements, please fill out the following form,`7\" she says, handing you a sheet of paper.");
    rawoutput(resurrection_dead_story($story, 'rz-shop-story'));
}

// ---------------------------------------------------------------------------------------------------------------------
// The clan's words.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What the words' form is bound to: what it was bound to, the clan's stored words and the writer's standing
 * (resurrection_clan_text_context()), and beside it each of the two, so that a form overtaken by another officer's save can
 * be told from any other old one.
 *
 * @param array<string, mixed> $clan
 * @param array<string, mixed> $actor
 */
function resurrection_clan_motd_context(array $clan, array $actor): string {
    $words = [(int)$clan['clanid'], (string)$clan['clanname'], (string)$clan['clanshort'], $clan['clanmotd'], $clan['clandesc'],
        (int)$clan['motdauthor'], (int)$clan['descauthor'], (string)$clan['customsay']];
    $standing = [];
    foreach (['acctid','clanid','clanrank','superuser'] as $key) $standing[] = (int)($actor[$key] ?? 0);
    return implode('|', [resurrection_clan_text_context($clan, $actor), hash('sha256', json_encode($standing, JSON_THROW_ON_ERROR)),
        hash('sha256', json_encode($words, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))]);
}

/**
 * Whether the posted form is this session's words' form, from the same writer in the same standing, over words that have
 * changed since it was drawn.
 */
function resurrection_clan_motd_overtaken(string $now): bool {
    $entry = $_SESSION['actions']['clan-motd'] ?? null;
    $token = $_POST['action_token'] ?? null;
    if (!is_array($entry) || !is_string($token) || !is_string($entry['context'] ?? null) || !hash_equals((string)$entry['token'], $token)) return false;
    $drawn = explode('|', $entry['context']);
    $current = explode('|', $now);
    return count($drawn) === 3 && $drawn[1] === $current[1] && $drawn[2] !== $current[2];
}

/**
 * "The Clan's Words": today's word, about the clan and, for a leader, how members speak, each with who wrote it last, and
 * Save. A refused save keeps what was typed in its boxes; a text too long says so under its box, and the page opens there.
 *
 * @param array<string, mixed> $claninfo
 * @param array<string, string> $typed
 * @param array<string, string> $why the reason under a box, by the box's name, plain text
 */
function resurrection_clan_words_form(array $claninfo, bool $leader, array $typed, array $why): void {
    global $session;
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $first = true;
    $at = static function (string $name) use ($why, &$first): string {
        if (!isset($why[$name])) return '';
        $id = $first ? RESURRECTION_CLAN_WHY : RESURRECTION_CLAN_WHY . '-' . $name;
        $first = false;
        return $id;
    };
    $value = static fn (string $name): string => (string)($typed[$name] ?? $claninfo[$name] ?? '');
    $help = static fn (string $name, string $text): string => '<p class="rz-help" id="rz-' . $name . '-help">' . resurrection_plain_text(translate_inline($text)) . '</p>';
    $author = static function (string $column) use ($claninfo): string {
        $name = resurrection_clan_author($claninfo[$column]);
        return $name === '' ? '' : '<p class="rz-help">' . resurrection_dead_html('Last written by %s.', [resurrection_comment_markup($name)]) . '</p>';
    };
    $box = static function (string $name, string $label, int $rows, string $helped, string $who) use ($why, $at, $value, $help, $escape): string {
        $id = $at($name);
        $text = $value($name);
        // HTML drops a line break right after the tag: one is put there for a text that starts with one.
        $lead = str_starts_with($text, "\n") || str_starts_with($text, "\r") ? "\n" : '';
        return '<div class="rz-field"><label for="rz-' . $name . '">' . resurrection_plain_text(translate_inline($label)) . '</label>'
            . '<textarea id="rz-' . $name . '" name="' . $name . '" cols="50" rows="' . $rows . '" ' . resurrection_presentation('clan-textarea')
            . ($id === '' ? '' : ' aria-invalid="true"') . ' aria-describedby="' . trim($id . ' rz-' . $name . '-help') . '">' . $lead . $escape($text) . '</textarea>'
            . ($id === '' ? '' : '<p class="rz-why" id="' . $id . '">' . resurrection_plain_text($why[$name]) . '</p>')
            . $help($name, $helped) . $who . '</div>';
    };
    $fields = $box('clanmotd', "Today's Word", 4, 'Members see it first in the hall.', $author('motdauthor'));
    if ((int)$claninfo['descauthor'] === RESURRECTION_CLAN_DESC_BLOCKED) {
        $fields .= '<div class="rz-field"><p class="rz-blocked">' . resurrection_appoencode_closed(resurrection_shop_trim(resurrection_shop_words("Your clan has been blocked from posting a description.`n"))) . '</p></div>';
    } else {
        $fields .= $box('clandesc', 'About the Clan', 5, 'Anyone who looks at the clan sees it.', $author('descauthor'));
    }
    if ($leader) {
        $fields .= '<div class="rz-field"><label for="rz-customsay">' . resurrection_plain_text(translate_inline('How Members Speak')) . '</label>'
            . '<input type="text" id="rz-customsay" name="customsay" value="' . $escape($value('customsay')) . '" maxlength="15" autocomplete="off" aria-describedby="rz-customsay-help">'
            . $help('customsay', 'The word after a name in the hall, such as growls. Empty means says. 15 letters at most.') . '</div>';
    }
    $url = 'clan.php?op=motd';
    addnav('', $url);
    rawoutput('<form method="POST" class="rz-paperform rz-clanwords" action="' . $escape($url . '#' . RESURRECTION_CLAN_WHY) . '">'
        . resurrection_action_fields('clan-motd', resurrection_clan_motd_context($claninfo, $session['user'])) . $fields
        . '<div class="rz-daybar"><button type="submit" class="' . resurrection_button_class(true) . ' rz-button-big"' . resurrection_button_once() . '>'
        . resurrection_plain_text(translate_inline('Save')) . '</button></div></form>');
}

// ---------------------------------------------------------------------------------------------------------------------
// The hall.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A clan with no leader, whose leader's account has expired say: the highest ranking member, or the oldest of them, is made
 * leader, under a lock so that two viewers promote at most one. Returns 1.1.2's line about it as HTML, or ''.
 */
function resurrection_clan_fill_leader(): string {
    global $session;
    $leaders = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank>?', true,
        [(int)$session['user']['clanid'], CLAN_OFFICER])[0]['n'];
    if ($leaders > 0) return '';
    $promoted = null;
    try {
        resurrection_clan_mutation(function () use (&$promoted) {
            global $session;
            $clanid = (int)$session['user']['clanid'];
            $members = db_query("SELECT name,acctid,clanrank FROM " . db_prefix("accounts") . " WHERE clanid=? ORDER BY acctid FOR UPDATE", true, [$clanid]);
            foreach ($members as $member) if ($member['clanrank'] > CLAN_OFFICER) return;
            $rows = db_query("SELECT name,acctid,clanrank FROM " . db_prefix("accounts") . " WHERE clanid=? AND clanrank > ? ORDER BY clanrank DESC, clanjoindate, acctid LIMIT 1", true, [$clanid, CLAN_APPLICANT]);
            if ($rows) {
                $row = $rows[0];
                if ($row['acctid']==$session['user']['acctid']){
                    //if it's the current user, we'll need to update their
                    //session in order for the db write to take effect.
                    $session['user']['clanrank']=CLAN_LEADER;
                } else {
                    db_query("UPDATE " . db_prefix("accounts") . " SET clanrank=? WHERE acctid=? AND clanid=?", true, [CLAN_LEADER, (int)$row['acctid'], $clanid]);
                }
                $promoted = (string)$row['name'];
            }
            // Else there are no viable leaders, but the clan cannot be disbanded here.
        });
    } catch (DomainException $error) {
        // Another request changed this account first; the next view repeats the check.
        return '';
    }
    if ($promoted === null) return '';
    return resurrection_appoencode_closed(resurrection_shop_trim(resurrection_dead_line("`^There is currently no leader!  Promoting %s`^ to leader as they are the highest ranking member (or oldest member in the event of a tie).`n`n", [$promoted])));
}

/**
 * The hall: today's word, the talk, the links with their counts, about the clan, and the story of the levers.
 *
 * @param array<string, mixed> $claninfo
 */
function resurrection_clan_hall(array $claninfo): void {
    global $session;
    $clanid = (int)$claninfo['clanid'];
    $leader = resurrection_clan_fill_leader();
    if ($leader !== '') rawoutput('<p class="rz-clannews" role="status">' . $leader . '</p>');

    if ((string)$claninfo['clanmotd'] !== '') {
        $author = resurrection_clan_author($claninfo['motdauthor']);
        rawoutput('<section class="rz-clanword"><h2>' . resurrection_plain_text(translate_inline("Today's Word")) . '</h2>'
            . '<div class="rz-clanword-text">' . resurrection_clan_written((string)$claninfo['clanmotd']) . '</div>'
            . ($author === '' ? '' : '<p class="rz-clanword-by">' . resurrection_comment_markup($author) . '</p>') . '</section>');
    }

    resurrection_talk_place('Clan Mates', "clan-$clanid", 'Speak', 25, ($claninfo['customsay'] > '' ? $claninfo['customsay'] : 'says'));

    modulehook('clanhall');

    $members = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank>?', true, [$clanid, CLAN_APPLICANT])[0]['n'];
    $waiting = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank<=?', true, [$clanid, CLAN_APPLICANT])[0]['n'];
    // As the warriors' list counts My Clan (list.php).
    $online = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE locked=0 AND loggedin=1 AND laston>? AND clanid=?', true,
        [date('Y-m-d H:i:s', strtotime('-' . getsetting('LOGINTIMEOUT', 900) . ' seconds')), $clanid])[0]['n'];
    $links = [
        ['clan.php?op=membership', resurrection_shop_format('Members, %s', [number_format($members)])],
        ['list.php?op=clan', resurrection_shop_format('Online Now, %s', [number_format($online)])],
    ];
    if ($waiting > 0) $links[] = ['clan.php?op=membership', resurrection_shop_format('Waiting to Join, %s', [number_format($waiting)]), '#rz-waiting'];
    $links[] = ['clan.php?op=waiting', translate_inline('The Waiting Area')];
    if ($session['user']['clanrank'] >= CLAN_OFFICER) $links[] = ['clan.php?op=motd', translate_inline("Change the Clan's Words")];
    $links[] = ['clan.php?op=list', translate_inline('Other Clans')];
    $links[] = ['clan.php?op=withdrawconfirm', translate_inline('Leave the Clan')];
    rawoutput(resurrection_clan_links($links));

    if ((string)$claninfo['clandesc'] !== '') {
        $author = resurrection_clan_author($claninfo['descauthor']);
        modulehook('collapse{', ['name' => 'collapsedesc']);
        rawoutput('<section class="rz-clanabout"><h2>' . resurrection_plain_text(translate_inline('About the Clan')) . '</h2>'
            . '<div class="rz-clanword-text">' . resurrection_clan_written((string)$claninfo['clandesc']) . '</div>'
            . ($author === '' ? '' : '<p class="rz-clanword-by">' . resurrection_comment_markup($author) . '</p>') . '</section>');
        modulehook('}collapse');
    }

    modulehook('collapse{', ['name' => 'clanentry']);
    rawoutput(resurrection_dead_story([
        resurrection_dead_line('Having pressed the secret levers and turned the secret knobs on the lock of the door to your clan\'s hall, you gain entrance and chat with your clan mates.`n`n'),
    ], 'rz-shop-story'));
    modulehook('}collapse');
}
