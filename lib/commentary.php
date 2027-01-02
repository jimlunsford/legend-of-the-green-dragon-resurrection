<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/datetime.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");
require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/post_view.php';
require_once __DIR__ . '/post_names.php';

/**
 * Lines a page in the moderator's list (maintenance task 15; 1.1.2 showed 100; lib/moderation_list.php). Every place is in
 * one list, and each line carries its box and its Ban: 25 is a batch a moderator reads, ticks and takes down at once; "Older"
 * reaches the rest.
 */
const RESURRECTION_MODERATION_PAGE_SIZE = 25;

/** What a player types in a talk holds this many letters, colour codes counted; the place's verb stands round them (maintenance task 96; 1.1.2: 200 with it). */
const RESURRECTION_COMMENT_LENGTH = 280;

/** What the column holds of a line: the words and the place's verb round them (upgrades/0018-one-feed-ground.php). */
const RESURRECTION_COMMENT_STORED = 400;

/**
 * The commentary's time stamps for a player who never chose (maintenance task 36, Jim's decision of 2026-12-19):
 * Relative Time (2), as prefs.php's default shows it. 1.1.2's was None (0); a player who chose None keeps it.
 */
const RESURRECTION_COMMENT_TIMESTAMP_DEFAULT = 2;

/**
 * A part of a comment's row as markup (maintenance task 36): $text (a player's name, clan tag, comment or verb, with its
 * colour codes) escaped as 1.1.2 escaped a name (HTMLEntities on the text, then appoencode() for the colour codes), the
 * colours and the bold and italics it opens closed again inside the part, and any backtick left in the markup (a
 * literal one, "``") written as its entity, so the row's printing through output_notl() reads no part of it as a code.
 */
function resurrection_comment_markup(string $text): string {
	global $nestedtags;
	// A backtick at the very end opens no code: it is a literal one (appoencode() would read past the end).
	if (preg_match('/(?<!`)(?:``)*`\z/', $text) === 1) $text .= '`';
	$saved = $nestedtags;
	$nestedtags = array();
	$html = appoencode($text, false);
	foreach (array('font' => '</span>', 'b' => '</b>', 'i' => '</i>', 'h' => '</em>') as $key => $close) {
		if (!empty($nestedtags[$key])) $html .= $close;
	}
	$nestedtags = $saved;
	return str_replace('`', '&#96;', $html);
}

/** A value in a comment's row taken as plain text (an attribute, the time, a label): escaped, its backticks as entities. */
function resurrection_comment_attribute(string $text): string {
	return str_replace('`', '&#96;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * A comment author's portrait (maintenance task 36): the one the playerportrait hook chooses for the author (the hook's
 * acctid), else their race's, resolved by resurrection_portrait_chosen(); null for an author whose race has no portrait
 * of its own and whom no module gave one, who gets the empty frame. The hook is asked once per author on the page.
 *
 * @return array{src: string, alt: string, width: int, height: int}|null
 */
function resurrection_comment_portrait(int $author, string $race): ?array {
	static $answers = array();
	require_once __DIR__ . '/../src/Ui/Art.php';
	list($race, $racename) = resurrection_charpanel_race($race);
	if (!array_key_exists($author, $answers)) {
		$answers[$author] = modulehook("playerportrait", array("kind"=>"race", "id"=>$race, "acctid"=>$author));
	}
	// An unknown race has no race portrait here: with no name the race fallback is null (Art::portrait()).
	$racename = \Resurrection\Ui\Art::portraitName($race) === \Resurrection\Ui\Art::UNKNOWN ? '' : trim(full_sanitize($racename));
	return resurrection_portrait_chosen($answers[$author], $race, $racename);
}

/**
 * One comment's row (maintenance task 36; one function since maintenance task 37; as maintenance task 55 drew it): its
 * inner markup (the portrait, then the head line and the words under it), its classes, its author's bio link and its ban
 * reason (the comment as plain text with its colour codes, before full_sanitize(); null for a game master's line). The
 * moderator's pages (lib/moderation_list.php) and the Crier's Board build every row here; what stands in one is
 * resurrection_comment_parts()', of which a post is drawn too (maintenance task 96, lib/post_view.php: until then the page and the
 * chat feed had this row). $row is one commentary row joined with its author's name, acctid, clanrank and race and their
 * clan's clanshort; $linkbios links the name to the player's page, else it is the unlinked span; $moderation, true, adds the section's
 * name in brackets to the head line (a module's own list with the message "X").
 *
 * For the moderator's pages (maintenance task 76) $moderation is what they have of their own: 'picture', the author's portrait as markup, looked up with the whole page's in
 * one query; 'place', the place's name as plain text, after the time, '' where the page is that place's own; and 'said',
 * markup in place of the time and the place (the record's "Deleted by").
 *
 * $board, null for the chat, makes it a row of the Crier's Board (maintenance task 39, modules/criersboard.php): its
 * text is always a plain comment, as typed (never an emote, an area's verb or a game master's line), and $board, the
 * board's own markup (its replies and its buttons), ends its body. With null the row is the chat's, byte for byte. A board
 * row's answer also holds its name (the head line's first part), its time and its words, each its own markup (maintenance
 * task 69: a reply shows these and no portrait).
 *
 * @param array<string, mixed> $row
 * @param bool|array{picture: string, place?: string, said?: string} $moderation
 * @return array{html: string, class: string, link: string, ban: ?string, name?: string, time?: string, words?: string}
 */
function resurrection_comment_row(array $row, bool $linkbios, bool|array $moderation, ?string $board = null): array {
	$parts = resurrection_comment_parts($row, $linkbios ? '' : false, $moderation, $board !== null);
	$body = $parts['head'] === array() ? '' : "<div class='rz-comment-head'>" . implode(' ', $parts['head']) . "</div>";
	$body .= $parts['text'];
	if ($board !== null) $body .= $board;
	$out = array('html' => $parts['portrait'] . "<div class='rz-comment-body'>" . $body . "</div>", 'class' => $parts['class'], 'link' => $parts['link'], 'ban' => $parts['ban']);
	// The board's row has its parts too, for a reply and the report page (maintenance task 69): the name as the head line
	// has it, the time and the words.
	if ($board !== null) $out += array('name' => $parts['head'][0] ?? '', 'time' => $parts['meta'][0] ?? '', 'words' => $parts['words']);
	return $out;
}

/** A clan's tag after a player's name: its letters with their own codes, in a border of the rank's colour (maintenance task 55); '' for one who is in none. */
function resurrection_comment_clan(int $clanrank, string $clanshort): string {
	$classes = array("colLtBlue", "colLtCyan", "colLtYellow", "colLtWhite", "colLtRed");
	return $clanrank === 0 || $clanshort === '' ? '' : "<span class='" . trim('rz-comment-clan ' . ($classes[(int)ceil($clanrank / 10)] ?? '')) . "'><span class='rz-comment-tag'>"
		. resurrection_comment_markup(comment_sanitize($clanshort)) . "</span></span>";
}

/** The mark a line begins with, its color codes left out: "::", ":" or "/me" of an emote; else its first letters, "/game" among them. The line is one comment_sanitize() had. */
function resurrection_comment_mark(string $comment): string {
	$ft = "";
	for ($x=0;strlen($ft)<5 && $x<strlen($comment);$x++){
		if (substr($comment,$x,1)=="`" && strlen($ft)==0) {
			$x++;
		}else{
			$ft.=substr($comment,$x,1);
		}
	}
	if (substr($ft,0,2)=="::") return "::";
	if (substr($ft,0,1)==":") return ":";
	return substr($ft,0,3)=="/me" ? "/me" : $ft;
}

/**
 * A line's kind (maintenance task 36; docs/UI-DESIGN-SPEC.md, "Commentary"), its words and its verb, with where the mark stands, false for none, and where the
 * words begin. 'game' is a game master's /game line ($nameless: author 0, no name); 'verb' a comment in an area with its own talk line, stored by
 * resurrection_comment_treated() as :`3<verb>, "`#<text>`3"; 'emote' any other emote (:, ::, /me); else it is 'plain', and with $plain it always is (the Crier's Board).
 *
 * @return array{kind: string, text: string, verb: string, at: int|false, from: int}
 */
function resurrection_comment_kind(string $comment, string $mark, bool $nameless, bool $plain = false): array {
	$line = array('kind' => 'plain', 'text' => $comment, 'verb' => '', 'at' => false, 'from' => 0);
	$x = ($mark=="::" || $mark=="/me" || $mark==":" || $mark=="/game") ? strpos($comment,$mark) : false;
	if ($plain || $x === false) return $line;
	// The colour codes before the marker (1.1.2 printed them ahead of the name, then reset them) colour the action.
	$rest = array('text' => substr($comment,0,$x).substr($comment,$x+strlen($mark)), 'at' => $x, 'from' => $x+strlen($mark));
	if ($mark=="/game") return $nameless ? array('kind' => 'game') + $rest + $line : $line;
	if (preg_match('/\A:`3((?:(?!, "`#).)+), "`#(.*)`3"\z/s', $comment, $said, PREG_OFFSET_CAPTURE) === 1) {
		return array('kind' => 'verb', 'text' => (string)$said[2][0], 'verb' => (string)$said[1][0], 'at' => $x, 'from' => (int)$said[2][1]);
	}
	return array('kind' => 'emote') + $rest + $line;
}

/** A player's line's words alone, as it is kept: without an emote's mark and a place's verb (maintenance task 100: where the names in it are looked for). */
function resurrection_comment_words(string $line): string {
	$line = (string)comment_sanitize($line);
	return substr($line, resurrection_comment_kind($line, resurrection_comment_mark($line), false)['from']);
}

/**
 * What stands in a line's row, each part its own markup (resurrection_comment_row(), and resurrection_post_built() in lib/post_view.php): the
 * portrait, the head line's parts (the name, the clan's tag, the verb, then $meta: the time and the place), the words in their element and the
 * words alone, as markup and as they were said, with the row's classes, the author's bio link and the ban reason. $plain reads the words as they stand: no emote, no verb and no
 * game master's line (the Crier's Board). $linkbios links the name to the player's page, a paper, whose link no page has to allow (maintenance task 98): it is the
 * end of its address, which says where its way back leads (resurrection_page_address()), and false is no link. One from the feed sends no referrer.
 *
 * With $row['calls'] the names in the words that call somebody are links (maintenance task 100, lib/post_names.php): 'to', each such player's number by the name in
 * small letters, and 'links', as $linkbios. Only a post and a reply have it: everywhere else the words are as they were said. A holiday gets the line without these names.
 *
 * @param array<string, mixed> $row
 * @param bool|array{picture: string, place?: string, said?: string} $moderation
 * @return array{portrait: string, head: list<string>, meta: list<string>, text: string, words: string, said: string, class: string, link: string, ban: ?string, game: bool}
 */
function resurrection_comment_parts(array $row, string|false $linkbios, bool|array $moderation, bool $plain = false): array {
	global $session;
	$clanrankcolors=array("`!","`#","`^","`&","`\$");
	$ban = null;
	$row['comment'] = comment_sanitize($row['comment']);
	$ft = resurrection_comment_mark($row['comment']);

	$link = resurrection_page_address((int)$row['acctid'], (string)$linkbios);

	// The names that call somebody are kept from the holiday, each by a mark in its place.
	$calls = $row['calls'] ?? null;
	$called = array();
	if ($calls !== null && $calls['to'] !== array()) {
		$row['comment'] = str_replace(RESURRECTION_NAME_HELD, '', $row['comment']);
		[$held, $called] = resurrection_names_held($row['comment'], resurrection_comment_kind($row['comment'], $ft, ($row['name'] ?? '') === '', $plain)['from'], $calls['to']);
	}
	if ($called === array()) {
		$row['comment'] = holidayize($row['comment'],'comment');
	} else {
		$merry = holidayize($held,'comment');
		// One that loses a mark doesn't get the line.
		$row['comment'] = is_string($merry) && substr_count($merry, RESURRECTION_NAME_HELD) === count($called) ? $merry : $held;
	}
	$row['name'] = holidayize($row['name'] ?? '', 'comment');
	// The author's name for the ban reason (made plain below). On the page each part of the row is its own markup
	// (resurrection_comment_markup()): the name with its own colour codes, its HTML escaped, as every other page shows a
	// name (Phase 6 task 28; 1.1.2 printed its markup as HTML). The stylesheet gives what has no code its colour, the
	// player's own name gold (maintenance task 55; 1.1.2's white until then).
	$rawname = $row['name'];
	$name = $row['name'] !== '' ? resurrection_comment_markup($row['name']) : '';
	$clan = '';
	if ($row['clanrank']) {
		$rank = (int)ceil($row['clanrank']/10);
		$rankcolor = $clanrankcolors[$rank] ?? '';
		// The ban reason is plain text, and so are the two signs of the tag (1.1.2 had them as &lt; and &gt;, for its page): the
		// form and the ban's own page escape the whole of it, and the player read "&lt;EMBER&gt;" (maintenance task 99).
		$prefix = ($row['clanshort']>""?"{$rankcolor}<`2{$row['clanshort']}{$rankcolor}> `&":"");
		$rawname = $prefix.$rawname;
		// The clan tag after the name: its letters with their own codes, and round them a border in the rank's colour, which
		// 1.1.2's brackets had (maintenance task 55).
		$clan = resurrection_comment_clan((int)$row['clanrank'], (string)$row['clanshort']);
	}
	// The comment's kind (resurrection_comment_kind()): one with a verb is shown as a plain comment with it, and an emote's action stands where the
	// words do, in italics (maintenance task 55; beside the name until then). The ban reason ($ban) keeps 1.1.2's sentence.
	['kind' => $kind, 'text' => $text, 'verb' => $verb, 'at' => $x] = resurrection_comment_kind($row['comment'], $ft, $row['name'] === '', $plain);
	if (($kind === 'verb' || $kind === 'emote') && $x !== false) $ban = substr($row['comment'],0,$x)."`0`&{$rawname}`0`& ".substr($row['comment'],$x+strlen($ft))."`0`n";
	if ($kind === 'plain') $ban = "`&{$rawname}`3 says, \"`#".$row['comment']."`3\"`0`n";

	if (!array_key_exists('timestamp', $session['user']['prefs']))
		$session['user']['prefs']['timestamp'] = RESURRECTION_COMMENT_TIMESTAMP_DEFAULT;

	$session['user']['prefs']['timeoffset'] = round((float)($session['user']['prefs']['timeoffset'] ?? 0),1);

	// The head line's time and, on the moderation pages, the section (maintenance task 36): the time in a <time> element
	// with the comment's postdate, Real Time in the player's own format as 1.1.2 printed it, Relative Time as one number
	// (maintenance task 55, resurrection_ago(); 1.1.2's was reltime()'s, "1h35m").
	$meta = array();
	$stamp = strtotime($row['postdate']);
	if ($session['user']['prefs']['timestamp']==1) {
		if (!isset($session['user']['prefs']['timeformat'])) $session['user']['prefs']['timeformat'] = "[m/d h:ia]";
		$time = $stamp + ($session['user']['prefs']['timeoffset'] * 60 * 60);
		$meta[] = "<time class='rz-comment-time' datetime='" . date('c', $stamp) . "'>" . resurrection_comment_attribute(date($session['user']['prefs']['timeformat'], (int)$time)) . "</time>";
	}elseif ($session['user']['prefs']['timestamp']==2) {
		$meta[] = "<time class='rz-comment-time' datetime='" . date('c', $stamp) . "'>" . resurrection_comment_attribute(resurrection_ago((int)$stamp)) . "</time>";
	}
	if (is_array($moderation)) {
		if (isset($moderation['said'])) $meta = array($moderation['said']);
		elseif (($moderation['place'] ?? '') !== '') {
			$meta = array(implode(', ', array(...$meta, "<span class='rz-comment-section'>" . resurrection_comment_attribute($moderation['place']) . "</span>")));
		}
	} elseif ($moderation) {
		// Maintenance task 16: the comment's section by its name (commentarylocs(): the game's own sections, and each
		// active module's through its moderate hook, such as the Dark Horse tavern's name), or its key where nothing
		// names it (a module that is off); 1.1.2 printed every key ("(darkhorse)"). A clan hall is named by its clan
		// since maintenance task 20 (resurrection_comment_section_name()).
		$sectionnames = commentarylocs();
		$meta[] = "<span class='rz-comment-section'>" . resurrection_comment_markup("(" . resurrection_comment_section_name((string)$row['section'], $sectionnames) . "`0)") . "</span>";
	}

	// The row (maintenance task 36): the portrait, then the head line (the name linked to the bio, the clan tag, the
	// verb, the time), then the words in the page's text colour, an emote's action in italics (maintenance task 55). A game
	// master's line has no portrait and no name.
	$head = array();
	if ($kind !== 'game') {
		if ($name !== '') {
			$head[] = $linkbios !== false ? "<a href='$link' class='rz-plain-link rz-comment-name'" . resurrection_page_quiet($linkbios) . ">$name</a>" : "<span class='rz-comment-name'>$name</span>";
		}
		if ($clan !== '') $head[] = $clan;
		if ($kind === 'verb') $head[] = "<span class='rz-comment-verb'>" . resurrection_comment_markup($verb) . "</span>";
	}
	$head = array_merge($head, $meta);
	$words = resurrection_comment_markup($text);
	if ($called !== array()) {
		$words = resurrection_names_back($words, $called, static fn (string $name): string => resurrection_name_link($name, $calls['to'][resurrection_name_small($name)], $calls['links']));
		[$text, $ban] = array_map(static fn (?string $said): ?string => $said === null ? null : resurrection_names_back($said, $called, static fn (string $name): string => '@' . $name), array($text, $ban));
	}
	$portrait = '';
	if ($kind !== 'game' && is_array($moderation)) $portrait = $moderation['picture'];
	elseif ($kind !== 'game') {
		$art = $row['acctid'] === null ? null : resurrection_comment_portrait((int)$row['acctid'], (string)($row['race'] ?? ''));
		$portrait = $art === null ? "<span class='rz-comment-portrait rz-comment-portrait-none' aria-hidden='true'></span>"
			: "<img class='rz-comment-portrait' src='" . resurrection_comment_attribute($art['src']) . "' alt='" . resurrection_comment_attribute($art['alt'])
				. "' width='" . (int)$art['width'] . "' height='" . (int)$art['height'] . "'>";
	}
	$class = 'rz-comment' . ($kind === 'game' ? ' rz-comment-game'
		: (!empty($session['user']['acctid']) && (int)$row['author'] === (int)$session['user']['acctid'] ? ' rz-comment-own' : ''));
	return array('portrait' => $portrait, 'head' => $head, 'meta' => $meta, 'text' => "<div class='rz-comment-text" . ($kind === 'emote' ? " rz-comment-action" : "") . "'>" . $words . "</div>",
		'words' => $words, 'said' => $text, 'class' => $class, 'link' => $link, 'ban' => $ban, 'game' => $kind === 'game');
}

/**
 * Where the line between new and old stands in one list of comments (maintenance task 55): the place of the first one that
 * came after the player's last page before this sign-in ($_SESSION['last_visit'], lib/sign_in.php, in the clock of a
 * comment's date) and after the player's own last one, so that nobody's own words have the line over them. Null with none,
 * and for a session without that time: a visitor's, or one from before an upgrade. Over that one the moderator's list says "New since you
 * were here"; under it, its newest first, a place's talk says "Before your last visit" (maintenance task 96).
 *
 * @param list<array<string, mixed>> $rows the list's comments as the page shows them, the newest last
 */
function resurrection_comment_since(array $rows): ?int {
	global $session;
	$since = $_SESSION['last_visit'] ?? null;
	if (!is_string($since) || empty($session['loggedin'])) return null;
	$first = null;
	foreach ($rows as $place => $row) {
		if ((int)$row['author'] === (int)$session['user']['acctid']) $first = null;
		elseif ($first === null && (string)$row['postdate'] > $since) $first = $place;
	}
	return $first;
}

/**
 * The game's own places to talk, by their sections, for this staff member (maintenance task 76: one list, for the choice on
 * the moderator's page and for a comment's place). With the eight without a talk of their own (maintenance task 97, lib/posts.php), which $talks leaves out.
 *
 * @return array<string, string>
 */
function resurrection_comment_places(bool $talks = false): array {
	global $session;
	$vname = getsetting("villagename", LOCATION_FIELDS);
	$iname = getsetting("innname", LOCATION_INN);
	tlschema("commentary");
	$places = array('village' => sprintf_translate("%s Square", $vname));
	if ($session['user']['superuser'] & ~SU_DOESNT_GIVE_GROTTO) {
		// The staff's own section, on the Staff Chat page since maintenance task 14 (1.1.2: "Grotto").
		$places['superuser']=translate_inline("Staff Chat");
	}
	$places['shade']=translate_inline("Land of the Shades");
	$places['grassyfield']=translate_inline("Grassy Field");
	$places['inn']="$iname";
	$places['motd']=translate_inline("MotD");
	$places['veterans']=translate_inline("Veterans Club");
	$places['hunterlodge']=translate_inline("Hunter's Lodge");
	$places['gardens']=translate_inline("Gardens");
	$places['waiting']=translate_inline("Clan Hall Waiting Area");
	if (!$talks) $places += resurrection_standing_places();
	if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
		$places['beta']=translate_inline("Pavilion");
	}
	tlschema();
	return $places;
}

$comsecs = array();
/**
 * The places with a talk, by their sections: the game's own and what the modules make of them through the moderate hook, which runs once a page.
 *
 * @return array<array-key, mixed>
 */
function resurrection_comment_places_heard(): array {
	global $comsecs;
	if (is_array($comsecs) && count($comsecs)) return $comsecs;

	// All of the ones after the game's own will be translated in the modules.
	$comsecs = modulehook("moderate", resurrection_comment_places(true));
	resurrection_translator_loose();
	return $comsecs;
}

/** Every place's name by its section. The eight without a talk are the game's own, and no module takes or names one (maintenance task 97). */
function commentarylocs() {
	return array_replace(resurrection_comment_places_heard(), resurrection_standing_places());
}

/**
 * A comment section's name on the moderation pages (maintenance task 20). The game's own sections and each active
 * module's are named by commentarylocs() ($names); a clan hall's key (clan-N) is "Clan hall: " and the clan's name, or
 * says that the clan no longer exists; a petition's (pet-N) is the notes on it (maintenance task 99); any other key (a module that is off) shows as it is. Plain text, colour codes
 * taken out of the clan's name: the caller escapes it. 1.1.2 showed a clan hall's key ("clan-3").
 * @param array<string, string> $names
 */
function resurrection_comment_section_name(string $key, array $names): string {
    if (isset($names[$key])) return (string)$names[$key];
    if (preg_match('/\Apet-([1-9][0-9]{0,9})\z/', $key, $match) === 1) return (string)sprintf_translate('The notes on petition %s', $match[1]);
    if (!preg_match('/\Aclan-([1-9][0-9]{0,9})\z/', $key, $match)) return $key;
    static $clans = [];
    $id = (int)$match[1];
    if (!array_key_exists($id, $clans)) {
        require_once __DIR__ . '/sanitize.php';
        $rows = db_query('SELECT clanname FROM ' . db_prefix('clans') . ' WHERE clanid=?', true, [$id]);
        $clans[$id] = count($rows) === 1 ? full_sanitize((string)$rows[0]['clanname']) : null;
    }
    return $clans[$id] === null ? sprintf_translate('Clan hall of a clan that no longer exists (clan %s)', $id) : sprintf_translate('Clan hall: %s', $clans[$id]);
}

/**
 * The page a commentary refusal goes back to (Phase 6 task 27, no dead ends): the page the comment form or moderation
 * link was on, its own address without the commentary's parameters (a GET of it only shows the page and its comments),
 * or null (the village; the Shades for the dead) when that address is not a page of the game.
 * @return array{0: string, 1: string}|null
 */
function resurrection_commentary_way(): ?array {
    global $REQUEST_URI;
    require_once 'lib/sanitize.php';
    $parts = parse_url(comscroll_sanitize((string)$REQUEST_URI));
    $page = basename((string)($parts['path'] ?? ''));
    if (!is_array($parts) || !preg_match('/\A[a-z][a-z0-9_]*\.php\z/', $page)) return null;
    parse_str((string)($parts['query'] ?? ''), $query);
    unset($query['removecomment'], $query['comment'], $query['refresh'], $query['c'], $query['comscroll'], $query['replies']);
    return ['Return to the page', $page . ($query !== [] ? '?' . http_build_query($query) : '')];
}

/** A commentary refusal in the game's frame (Phase 6 task 27): the same status and message, with the way back. */
function resurrection_commentary_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'Commentary', $message, resurrection_commentary_way());
}

/**
 * A commentary refusal wherever the talk stands: in the game's frame, on the Message of the day as a paper, and in a host's own
 * window in the window's frame, with what was typed ($kept) and the way back to the page, or $way.
 *
 * @param list<array{0: string, 1: string, 2?: bool}> $kept
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_commentary_refuse_anywhere(int $status, string $plain, string $title, string $message, array $kept = [], ?array $way = null): never {
    $way ??= resurrection_commentary_way();
    if (resurrection_refusal_framed()) resurrection_refuse_page($status, $plain, $title, $message, $way, $kept);
    // Outside forced navigation the comment came from the Message of the day, or from a window of a host's own.
    (resurrection_paper_address((string)$GLOBALS['REQUEST_URI']) ? 'resurrection_refuse_paper' : 'resurrection_refuse_popup')($status, $plain, $title, $message, $way ?? ['Return to the MoTD', 'motd.php'], $kept);
}

/**
 * The small page for a place this staff member doesn't moderate: "Del"'s and Moderation's.
 * @param array{0: string, 1: string}|null $way
 */
function resurrection_comment_refuse_place(?array $way = null): never {
    resurrection_commentary_refuse_anywhere(403, 'This place is not yours to moderate.', 'Not Now', "That isn't one of the places you moderate. Nothing was changed.", [], $way);
}

/**
 * The commentary limit (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php): a player who has posted
 * comment_post_limit comments in the last comment_post_window seconds, every section together, posts no more until the
 * oldest of them leaves the window. The comment is refused with 429 and Retry-After before anything else is done with it
 * (no module hook runs and nothing is stored), in the game's frame with the way back to the page, on the Message of the day
 * as a paper (resurrection_refuse_paper()) and in a host's own window in the window's frame; what the player typed is kept on the refusal, read-only. Moderators
 * (SU_EDIT_COMMENTS) are not limited, and a game master's /game post is the game's own comment (author 0), so it is
 * neither limited nor counted. $token is the feed's (resurrection_feed_token()): a refused line leaves it, so that the same page sends it once the wait is over.
 *
 * @param array<string, string>|null $token
 */
function resurrection_commentary_limit(string $comment, ?array $token = null): void {
    global $session;
    require_once __DIR__ . '/abuse_limits.php';
    $superuser = (int)$session['user']['superuser'];
    if (str_starts_with($comment, '/game') && ($superuser & SU_IS_GAMEMASTER) === SU_IS_GAMEMASTER) return;
    $wait = resurrection_comment_wait((int)$session['user']['acctid'], $superuser);
    if ($wait === 0) return;
    resurrection_limit_retry_after($wait);
    $message = resurrection_comment_limited_message($wait);
    if ($token !== null) resurrection_feed_token_back($token);
    resurrection_commentary_refuse_anywhere(429, $message, 'Commentary', $message, [['Your comment, not posted:', $comment]], resurrection_talk_on_feed() ? ['Return to the page', resurrection_talk_way()] : null);
}

// ---------------------------------------------------------------------------------------------------------------------
// The presses of a post's buttons (maintenance task 96). Each is a POST with the form token to the address the place's box posts to, so that
// addcommentary() takes it at every place, before anything of the place runs; each is done by lib/posts.php, and answered by a redirect to the page,
// whose reload sends nothing. Whom a player follows, blocks or reports stands in no address: the button's value is in the request's body, and
// what the press did is kept in the session for the page after it, a private part of that page.
// ---------------------------------------------------------------------------------------------------------------------

/** What a refused press says, by what it asked for and the kind of refusal lib/posts.php gives. */
const RESURRECTION_TALK_REFUSALS = [
    'like' => ['gone' => "That isn't here any more. Nothing was changed."],
    'reply' => [
        'empty' => 'Your reply was not posted: it is empty. Nothing was changed.',
        'unreadable' => "Your reply was not posted: it can't hold line breaks or control characters. Nothing was changed.",
        'gone' => "Your reply was not posted: that post isn't here any more. Nothing was changed.",
        'not-a-post' => 'Your reply was not posted: you can reply to a post, not to a reply. Nothing was changed.',
        'full' => 'Your reply was not posted: that post has no room for more replies. Nothing was changed.',
        'place' => 'Your reply was not posted: the page you wrote it on is out of date. Go back to it and send it again. Nothing was changed.',
    ],
    'takedown' => [
        'gone' => "That was not taken down: it isn't here any more. Nothing was changed.",
        'not-theirs' => "That was not taken down: it isn't yours. Nothing was changed.",
    ],
    'report' => [
        'gone' => "Your report was not sent: that isn't here any more. Nothing was changed.",
        'unreadable' => "Your report was not sent: the reason can't hold line breaks or control characters. Nothing was changed.",
        'long' => 'Your report was not sent: the reason is longer than 100 letters. Nothing was changed.',
        'own' => "You can't report your own post. Nothing was changed.",
        'game' => "That is the game's own line, so there is nobody to report. Nothing was changed.",
        'already' => 'You already reported that. Nothing was changed.',
        'full' => 'You already have 20 reports waiting for staff, the most you can. Staff read those first. Nothing was changed.',
    ],
    'follow' => [
        'gone' => 'There is no such player here. Nothing was changed.',
        'self' => "You can't follow yourself. Nothing was changed.",
        'full' => 'You already follow 500 players, the most you can. Unfollow someone first. Nothing was changed.',
    ],
    // A post of one's own, pinned to one's page (maintenance task 98).
    'pin' => [
        'gone' => "That isn't here any more. Nothing was changed.",
        'not-theirs' => "That was not pinned: it isn't yours. Nothing was changed.",
        'not-a-post' => 'That was not pinned: you can pin a post, not a reply. Nothing was changed.',
        'place' => 'That was not pinned: only what you said in the open can stand on your page. Nothing was changed.',
    ],
    // And a player's page, reported.
    'page' => [
        'gone' => "Your report was not sent: that page isn't here any more. Nothing was changed.",
        'unreadable' => "Your report was not sent: the reason can't hold line breaks or control characters. Nothing was changed.",
        'long' => 'Your report was not sent: the reason is longer than 100 letters. Nothing was changed.',
        'self' => "You can't report your own page. Nothing was changed.",
        'already' => 'You already reported this page. Nothing was changed.',
        'full' => 'You already have 20 reports waiting for staff, the most you can. Staff read those first. Nothing was changed.',
    ],
    // A moderator's "Take It Down" (maintenance task 99).
    'remove' => ['gone' => "That isn't here any more. Nothing was changed."],
    'block' => [
        'gone' => 'There is no such player here. Nothing was changed.',
        'self' => "You can't block yourself. Nothing was changed.",
        'full' => 'You already block 500 players, the most you can. Unblock someone first. Nothing was changed.',
    ],
];

/**
 * What a button asks for, or null for what none of them sends: what it does, and the line's number or, to follow or block, the player's.
 *
 * On the feed (maintenance task 97) there is "all" too, the replies to a post, and to follow or block names the line it was pressed at as well, so that the
 * feed opens there again; else the third is 0.
 *
 * @return array{0: string, 1: int, 2: int}|null
 */
function resurrection_talk_asked(mixed $press, bool $feed = false): ?array {
    if (!is_string($press) || preg_match('/\A(like|unlike|reply|takedown|report|pin|unpin|follow|unfollow|block|unblock' . ($feed ? '|all' : '') . '):([1-9][0-9]{0,9})' . ($feed ? '(?::([1-9][0-9]{0,9}))?' : '') . '\z/', $press, $asked) !== 1) return null;
    $at = (int)($asked[3] ?? 0);
    return (int)$asked[2] > 4294967295 || $at > 4294967295 ? null : [$asked[1], (int)$asked[2], $at];
}

/**
 * Whether this request is the feed's (maintenance task 97, feed.php), or a player's page's (maintenance task 98, bio.php), whose posts are the feed's: its page
 * mixes the places, so its form, its tokens, its way back and what a press did are its own (resurrection_feed_name(), lib/feed.php), and whatever stands in them
 * of whom a player follows is in no address.
 */
function resurrection_talk_on_feed(): bool {
    return !empty($GLOBALS['resurrection_feed_page']);
}

/** Where a talk's presses go: the address its box posts to, and on the feed and a player's page its own, which names no tab and nobody. */
function resurrection_talk_posts_to(): string {
    return resurrection_talk_on_feed() ? resurrection_feed_posts_to() : resurrection_talk_address('comment=1');
}

/** The page a press was made on: of the talk, or the feed's tab. */
function resurrection_talk_way(string $page = ''): string {
    return resurrection_talk_on_feed() ? resurrection_feed_url(resurrection_feed_pressed()) : resurrection_talk_address($page . 'refresh=1');
}

/**
 * What a page that asks first hands on, so that its answer comes back to the page the press was made on.
 *
 * @return array<string, string>
 */
function resurrection_talk_hands_on(string $section): array {
    return ['section' => $section] + (resurrection_talk_on_feed() ? resurrection_feed_fields(resurrection_feed_pressed()) : ['page' => (string)resurrection_talk_page_number()]);
}

/** A press, where the request is one: done and answered, and the request ends. */
function resurrection_talk_press(): void {
    global $session;
    if (!isset($_POST['press'])) return;
    require_once 'lib/web_security.php';
    resurrection_require_post();
    tlschema('commentary');
    resurrection_talk_staff();
    if (empty($session['loggedin'])) resurrection_commentary_refuse_anywhere(403, 'Sign in to comment.', 'Commentary', 'Sign in to comment.');
    $feed = resurrection_talk_on_feed();
    $asked = resurrection_talk_asked($_POST['press'], $feed);
    $section = $_POST['section'] ?? null;
    if ($asked === null || !is_string($section) || preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section) !== 1
        || ($feed ? $section !== resurrection_feed_name() : in_array($section, [RESURRECTION_FEED, RESURRECTION_PLAYER_PAGE], true))) {
        resurrection_talk_refused(400, 'That request cannot be read. Nothing was changed.');
    }
    [$what, $id, $at] = $asked;
    // On the feed a line of a closed place is one that isn't there, whatever this session was shown elsewhere.
    if ($feed && !str_ends_with($what, 'follow') && !str_ends_with($what, 'block')) resurrection_feed_public_line($what, $id);
    match ($what) {
        'all' => null,
        'like', 'unlike' => resurrection_talk_done('like', resurrection_post_like($id, $what === 'like')),
        'reply' => $id = resurrection_talk_reply($id, $section),
        'takedown' => resurrection_talk_take_down($id, $section),
        'report' => resurrection_talk_report($id, $section),
        'pin', 'unpin' => resurrection_talk_pin($id, $section, $what === 'pin'),
        default => resurrection_talk_relation($what, $id, $section, $at),
    };
    resurrection_talk_back($section, $id, $what === 'all');
}

/** A staff page's talk is answered in the staff's frame: its pages take their presses before they turn it on. */
function resurrection_talk_staff(): void {
    if (!in_array(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), ['superuser.php', 'viewpetition.php', 'moderate.php'], true)) return;
    require_once 'lib/superusernav.php';
    if (!resurrection_staff_shell_active()) superusernav();
}

/**
 * A press refused, in the frame the talk stands in, with the way back to the page and what was typed.
 *
 * @param list<array{0: string, 1: string, 2?: bool}> $kept
 */
function resurrection_talk_refused(int $status, string $message, array $kept = []): never {
    resurrection_commentary_refuse_anywhere($status, $message, 'Commentary', $message, $kept, ['Return to the page', resurrection_talk_way()]);
}

/**
 * What a module says to a player it mutes at a place, as the answer to a line and to a reply alike: both are asked the same questions, in the same
 * order (maintenance task 97).
 *
 * @param list<array{0: string, 1: string, 2?: bool}> $kept
 */
function resurrection_talk_refuse_muted(string $muted, array $kept): never {
    resurrection_talk_refused(403, resurrection_translator_together([trim((string)preg_replace('/(?:`n|\s)+\z/', '', $muted)) . '`0', 'Nothing was changed.']), $kept);
}

/**
 * What an action answered, once it did it; else the refusal it gave, in its words.
 *
 * @param array<string, mixed> $done
 * @param list<array{0: string, 1: string, 2?: bool}> $kept
 * @return array<string, mixed>
 */
function resurrection_talk_done(string $what, array $done, array $kept = []): array {
    if ($done['status'] === 200) return $done;
    if ($done['result'] === 'limited') {
        resurrection_limit_retry_after($done['wait']);
        resurrection_talk_refused($done['status'], resurrection_comment_limited_message($done['wait']), $kept);
    }
    resurrection_talk_refused($done['status'], RESURRECTION_TALK_REFUSALS[$what][$done['result']] ?? 'Sign in to comment.', $kept);
}

/** A reply, with a token that is used once. A refused one leaves it, so that the page it was written on still sends. The reply's number. */
function resurrection_talk_reply(int $post, string $section): int {
    global $session;
    $typed = $_POST['reply'] ?? '';
    $typed = is_string($typed) ? $typed : '';
    $kept = trim($typed) === '' ? [] : [['Your reply, not posted:', $typed]];
    $scope = 'talk-reply-' . $section;
    $token = $_SESSION['actions'][$scope] ?? null;
    try {
        require_once 'lib/player_mutation.php';
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, (string)(int)$session['user']['acctid'], $_POST['action_token'] ?? null);
    } catch (DomainException) {
        resurrection_talk_refused(409, RESURRECTION_TALK_REFUSALS['reply']['place'], $kept);
    }
    $line = resurrection_talk_pressed_line((string)$post);
    // On the feed the dead read and like; at a place that shows them its box they answer as before.
    if (resurrection_talk_on_feed() && empty($session['user']['alive'])) {
        $_SESSION['actions'][$scope] = $token;
        resurrection_talk_refused(409, RESURRECTION_FEED_DEAD['reply'], $kept);
    }
    $muted = $line['section'] === null ? null : resurrection_talk_muted($line['section']);
    $done = $muted === null ? resurrection_post_reply($post, $typed) : ['status' => 403, 'result' => 'muted'];
    if ($done['status'] !== 200) $_SESSION['actions'][$scope] = $token;
    if ($muted !== null) resurrection_talk_refuse_muted($muted, $kept);
    resurrection_talk_done('reply', $done, $kept);
    $session['user']['laston'] = date('Y-m-d H:i:s');
    // A note on a petition touches it, a reply as one that answers nothing (viewpetition.php).
    if (preg_match('/\Apet-([1-9][0-9]{0,9})\z/i', (string)$line['section'], $petition) === 1) {
        require_once 'lib/petition_admin.php';
        resurrection_petition_touch((int)$petition[1]);
    }
    return (int)$done['id'];
}

/** "Pin to Your Page" and "Unpin", and what the page after it says (maintenance task 98). */
function resurrection_talk_pin(int $id, string $section, bool $pin): void {
    $done = resurrection_talk_done('pin', resurrection_post_pin($id, $pin));
    resurrection_talk_say($section, (string)translate_inline(!$pin ? 'Unpinned.' : ($done['already'] ? "It's pinned already." : 'Pinned to your page.')));
}

/** Follow, Unfollow, Block and Unblock, and what the page after it says over its box. $at is the line it was pressed at, on the feed. */
function resurrection_talk_relation(string $what, int $player, string $section, int $at = 0): never {
    $follow = str_ends_with($what, 'follow');
    $done = resurrection_talk_done($follow ? 'follow' : 'block', $follow ? resurrection_follow($player, $what === 'follow') : resurrection_block($player, $what === 'block'));
    $name = resurrection_talk_called($player, (string)$done['name']);
    resurrection_talk_say($section, (string)match (true) {
        $what === 'follow' => sprintf_translate($done['already'] ? 'You already follow %s.' : 'You now follow %s.', $name),
        $what === 'unfollow' => sprintf_translate('You no longer follow %s.', $name),
        $what === 'block' => sprintf_translate("You blocked %s. Neither of you sees the other's posts.", $name),
        default => sprintf_translate('You unblocked %s.', $name),
    }, match (true) {
        // On that player's own page the button that takes it back stands there already.
        resurrection_talk_on_feed() && ($GLOBALS['resurrection_feed_page']['player'] ?? 0) === $player => null,
        $what === 'follow' => ['unfollow:' . $player . ($at > 0 ? ':' . $at : ''), (string)translate_inline('Unfollow')],
        $what === 'block' => ['unblock:' . $player . ($at > 0 ? ':' . $at : ''), (string)translate_inline('Unblock')],
        default => null,
    });
    if (resurrection_talk_on_feed()) resurrection_feed_back($at);
    resurrection_talk_back($section);
}

/** A player's name without its title, from their account. */
function resurrection_talk_called(int $player, string $name): string {
    return resurrection_post_name(db_query('SELECT name,title,ctitle FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [$player])[0] ?? ['name' => $name]);
}

/** Take Down: it asks on a page from the server, and its answer takes the line down. */
function resurrection_talk_take_down(int $id, string $section): never {
    if (!array_key_exists('confirmed', $_POST)) $asked = resurrection_talk_done('takedown', resurrection_post_takable($id))['line'];
    else $asked = null;
    $post = $asked === null || (int)$asked['parent'] === 0;
    $ask = static function (bool $outside) use ($id, $section, $asked, $post): void {
        require_once 'lib/admin_table.php';
        $going = $asked === null ? '' : resurrection_post_going($asked);
        resurrection_staff_question(resurrection_talk_posts_to(), $post ? 'Your Post' : 'Your Reply', (string)translate_inline($post ? 'Take Down Your Post?' : 'Take Down Your Reply?'),
            $asked === null ? '' : trim((string)full_sanitize(resurrection_comment_parts($asked + ['name' => '', 'acctid' => null, 'clanrank' => 0, 'clanshort' => '', 'race' => ''], false, false)['said'])),
            $going === '' ? [] : [$going], (string)translate_inline('Take It Down'), resurrection_talk_way(resurrection_talk_page_asked()),
            null, ['press' => 'takedown:' . $id] + resurrection_talk_hands_on($section), $outside, ['once' => true]);
    };
    if ($asked !== null) resurrection_talk_page($post ? 'Your Post' : 'Your Reply', $ask);
    // The answer: "1" goes on; anything else is refused there.
    $ask(!resurrection_refusal_framed());
    // A reply's post stays, and the feed opens at it.
    $at = resurrection_talk_pressed_line((string)$id)['parent'] ?: $id;
    $done = resurrection_talk_done('takedown', resurrection_post_take_down($id));
    resurrection_talk_say($section, (string)translate_inline($done['what'] === 'post' ? 'Your post is down.' : 'Your reply is down.'));
    if (resurrection_talk_on_feed()) resurrection_feed_back($at);
    resurrection_talk_back($section);
}

/**
 * "Take It Down", a moderator's press in a post's dots (maintenance task 99; until then "Delete", which took the line down at once, as a form from before still asks): a page
 * of its own has the line, who reported it, if anybody did, and the box that asks why, and its answer takes the line down. Every such request gets that page first: the
 * answer is the one that says why. The line's place has to be this staff member's (resurrection_comment_theirs()), for the page as for the answer.
 */
function resurrection_talk_remove(): never {
    global $session;
    require_once __DIR__ . '/moderation_list.php';
    // The request may not come from this session's page (its CSRF check), or from no moderator: the expired-action answer, which changes
    // nothing and goes back to the player's own last page (resurrection_refuse_action(), Phase 6 task 22).
    try {
        if (empty($session['loggedin']) || ((int)($session['user']['superuser'] ?? 0) & SU_EDIT_COMMENTS) === 0) throw new DomainException('Comment moderation is not authorized.');
        \Resurrection\Security\Csrf::requirePost($_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST['csrf_token'] ?? null);
        $id = \Resurrection\Http\Input::integer($_POST, 'removecomment', 0, 1);
        if ($id < 1 || $id > 4294967295) throw new InvalidArgumentException('Invalid comment ID.');
        $section = \Resurrection\Http\Input::string($_POST, 'section');
        $ask = resurrection_take_down_asked($_POST);
    } catch (DomainException|InvalidArgumentException) { resurrection_refuse_action(403, 'Invalid moderation request.'); }
    tlschema('commentary');
    resurrection_talk_staff();
    $line = resurrection_moderation_line($id);
    if ($line === null) resurrection_talk_refused(404, RESURRECTION_TALK_REFUSALS['remove']['gone']);
    if (!resurrection_comment_theirs($session['user'], (string)$line['section'])) resurrection_comment_refuse_place();
    // A form from before has no place of its own: the line's is the one its page shows.
    if (resurrection_talk_on_feed()) $section = resurrection_feed_name();
    elseif (preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section) !== 1) $section = (string)$line['section'];
    $ask['wrong'] = $ask['sent'] ? array_filter(['why' => resurrection_take_down_wrong($ask['why'])]) : [];
    if (!$ask['sent'] || $ask['wrong'] !== []) {
        if ($ask['sent']) http_response_code(400);
        resurrection_talk_page((int)$line['parent'] === 0 ? 'Take Down a Post' : 'Take Down a Reply', static fn () => resurrection_moderation_ask_page($line, $ask, resurrection_talk_hands_on($section)));
    }
    try { $done = resurrection_delete_comment($session, $_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST); }
    catch (ResurrectionCommentNotTheirs) { resurrection_comment_refuse_place(); }
    catch (DomainException|InvalidArgumentException) { resurrection_refuse_action(403, 'Invalid moderation request.'); }
    if ($done['deleted'] === 0) resurrection_talk_refused(404, RESURRECTION_TALK_REFUSALS['remove']['gone']);
    resurrection_talk_say($section, resurrection_moderation_taken($done, $ask['ban']));
    // A reply's post stays, and the page opens at it.
    if (resurrection_talk_on_feed()) resurrection_feed_back((int)$line['parent'] ?: $id);
    resurrection_talk_back($section, (int)$line['parent']);
}

/** Report This: a page of its own asks what is wrong, and its answer sends the report. Whom it is about is a private part of that page. */
function resurrection_talk_report(int $id, string $section): never {
    if (!isset($_POST['send'])) {
        resurrection_talk_done('report', resurrection_post_reportable($id));
        $row = resurrection_posts_read('c.commentid=?', [$id])[0] ?? null;
        if ($row === null) resurrection_talk_refused(404, RESURRECTION_TALK_REFUSALS['report']['gone']);
        $title = (int)$row['parent'] === 0 ? 'Report a Post' : 'Report a Reply';
        resurrection_talk_page($title, static fn () => resurrection_talk_ask_report($row, $section));
    }
    $reason = $_POST['reason'] ?? '';
    $reason = is_string($reason) ? $reason : '';
    resurrection_talk_done('report', resurrection_post_report($id, $reason), trim($reason) === '' ? [] : [['Your reason, not sent:', $reason, true]]);
    resurrection_talk_say($section, (string)translate_inline('Reported. Staff will look at it.'));
    if (resurrection_talk_on_feed()) resurrection_feed_back($id);
    resurrection_talk_back($section);
}

/**
 * The page that asks for a report's reason: the line, whom it is by, and a reason that can stay empty.
 *
 * @param array<string, mixed> $row
 */
function resurrection_talk_ask_report(array $row, string $section): void {
    $text = static fn (string $words): string => resurrection_comment_attribute((string)translate_inline($words));
    $parts = resurrection_comment_parts($row, false, false);
    $to = resurrection_talk_posts_to();
    $back = resurrection_talk_way(resurrection_talk_page_asked());
    addnav('', $to);
    addnav('', $back);
    output_notl('`0');
    rawoutput("<form action='" . resurrection_comment_attribute($to) . "' method='POST' class='rz-paperform rz-report'>" . resurrection_csrf_field() . resurrection_post_hidden(resurrection_talk_hands_on($section)) . "<input type='hidden' name='send' value='1'>");
    // The one part that tells whom the report is about. It goes by the rule for what is the player's alone: shown now, and never kept.
    resurrection_private_output("<input type='hidden' name='press' value='report:" . (int)$row['commentid'] . "'><blockquote class='rz-reported'><div class='rz-reported-name'>" . ($parts['head'][0] ?? '') . "</div><div class='rz-reported-words'>" . $parts['words'] . '</div></blockquote>');
    $rule = $text('Staff read every report, and see who sent it. The player is not told, and the post stays where it is until staff decide.');
    rawoutput("<div class='rz-field'><label for='rz-report-reason'>" . $text('What is wrong with it?') . "</label><input type='text' id='rz-report-reason' name='reason' maxlength='" . RESURRECTION_REPORT_REASON . "' autocomplete='off' aria-describedby='rz-report-help'>"
        . "<p class='rz-help' id='rz-report-help'>" . resurrection_comment_attribute((string)sprintf_translate('You can leave this empty. %s letters at most.', RESURRECTION_REPORT_REASON)) . '</p></div>'
        . "<p class='rz-hint'>" . $rule . '</p>'
        . "<div class='rz-daybar'><button type='submit' class='" . resurrection_button_class(true) . " rz-button-big'" . resurrection_button_once() . '>' . $text('Report It') . '</button>'
        . "<a class='rz-quietlink' href='" . resurrection_comment_attribute($back) . "'>" . $text('Never mind') . '</a></div></form>');
}

/**
 * A page of its own for a press, in the frame the talk stands in: the game's or the staff's, the paper of the Message of the Day, or a host's own
 * window. What the page had begun is dropped.
 *
 * @param callable(bool): void $draw it prints the page; it is told whether the page stands outside forced navigation
 */
function resurrection_talk_page(string $title, callable $draw): never {
    global $output, $navbysection, $navsection, $session;
    $outside = !resurrection_refusal_framed();
    $output = '';
    resurrection_translator_forget();
    $navbysection = [];
    $navsection = '';
    header('Cache-Control: no-store');
    if (!$outside) {
        $session['allowednavs'] = [];
        page_header($title);
        $draw(false);
        page_footer();
    }
    if (resurrection_paper_address((string)$GLOBALS['REQUEST_URI'])) {
        paper_header($title);
        $draw(true);
        paper_footer();
    }
    popup_header($title);
    $draw(true);
    popup_footer();
    exit;
}

/** The page of the talk a press was made on: its number, and what its address has for it. */
function resurrection_talk_page_number(): int {
    $page = $_POST['page'] ?? null;
    return is_string($page) && preg_match('/\A[1-9][0-9]{0,8}\z/', $page) === 1 ? (int)$page : 0;
}

function resurrection_talk_page_asked(): string {
    $page = resurrection_talk_page_number();
    return $page === 0 ? '' : 'comscroll=' . $page . '&';
}

/**
 * The line a press is about, as it stands before it: where it was said and the post it answers, or nothing of one that isn't there.
 *
 * @return array{section: ?string, parent: int}
 */
function resurrection_talk_pressed_line(mixed $id): array {
    $row = is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id) === 1 ? db_query('SELECT section,parent FROM ' . db_prefix('commentary') . ' WHERE commentid=?', true, [$id])[0] ?? null : null;
    return ['section' => $row === null ? null : (string)$row['section'], 'parent' => (int)($row['parent'] ?? 0)];
}

/**
 * The page again after a press, by a redirect, with what keeps a place's events off. With $line it opens at that line, on the page of the talk its post stands
 * on now, and all the replies with it where it wouldn't show without; else at the talk, on the page the press was made on. Its own address stays
 * allowed, so that the same form sent again is answered and not lost. The feed has a way of its own (resurrection_feed_back()); $open shows there every reply
 * to the post.
 */
function resurrection_talk_back(string $section, int $line = 0, bool $open = false): never {
    global $session;
    if (resurrection_talk_on_feed()) resurrection_feed_back($line, $open);
    [$page, $open, $at] = $line === 0 ? [resurrection_talk_page_asked(), '', 'rz-talk'] : resurrection_talk_where($section, $line);
    $to = resurrection_talk_address($page . $open . 'refresh=1');
    // Whatever page the player came from, this one is counted from the newest post.
    $session['lastcom'] = -1;
    if (!resurrection_refusal_framed()) {
        header('Location: ' . $to . '#' . $at, true, 303);
        exit;
    }
    addnav('', resurrection_talk_address('comment=1'));
    resurrection_done_go(appendcount($to) . '#' . $at);
}

/**
 * Where a line stands in its place's talk, as the player sees it: what the address has for the page of it, what it has where the post's replies are all to
 * be shown, and the place to open at. For one that isn't there, the page the press was made on.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function resurrection_talk_where(string $section, int $line): array {
    $row = resurrection_post_seen($line);
    $post = $row === null ? 0 : ((int)$row['parent'] ?: $line);
    if ($row === null || strcasecmp((string)$row['section'], $section) !== 0) return [resurrection_talk_page_asked(), '', 'rz-talk'];
    $newer = (int)db_query('SELECT COUNT(*) AS n FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . RESURRECTION_POSTS_ALONE . ' AND c.section=? AND c.commentid>?', true, [...resurrection_posts_reader(), $section, $post])[0]['n'];
    $page = intdiv($newer, max(1, (int)($_SESSION['commentary_shown'][$section]['limit'] ?? 10)));
    $open = ($_POST['all'] ?? '') === (string)$post;
    if (!$open && $post !== $line) {
        $hanging = resurrection_posts_hanging([$post]);
        $open = !in_array($line, array_map(static fn (array $reply): int => (int)$reply['commentid'], $hanging['replies'][$post] ?? []), true);
    }
    return [$page === 0 ? '' : 'comscroll=' . $page . '&', $open ? 'replies=' . $post . '&' : '', 'rz-line-' . $line];
}

/**
 * What a press did, in plain words, kept for the page right after it and no other (resurrection_talk_said()), with the button that takes it back.
 *
 * @param array{0: string, 1: string}|null $button what it asks for and its words
 */
function resurrection_talk_say(string $section, string $words, ?array $button = null): void {
    global $session;
    $_SESSION['talk_said'] = ['account' => (int)$session['user']['acctid'], 'section' => $section, 'request' => (int)($session['counter'] ?? 0), 'words' => $words, 'button' => $button];
}

/**
 * Prints what the last press here did, over the box: whom a player follows or blocks is theirs alone, so it is a private part of the page, and so
 * is what the other presses say, so that the kept page doesn't tell one from another. Nothing where there was no press.
 */
function resurrection_talk_said(string $section): void {
    $said = resurrection_talk_said_taken($section);
    if ($said === null) return;
    $button = $said['button'] === null ? '' : resurrection_post_button(['section' => $section], $said['button'][0], resurrection_comment_attribute($said['button'][1]), sprintf(" class='%s'", resurrection_button_class()));
    resurrection_private_output("<div class='rz-boardline' role='status'><span>" . resurrection_comment_attribute($said['words']) . '</span>' . $button . '</div>', true);
}

/**
 * What was kept for this page, forgotten as it is taken.
 *
 * @return array{words: string, button: array{0: string, 1: string}|null}|null
 */
function resurrection_talk_said_taken(string $section): ?array {
    global $session;
    $said = $_SESSION['talk_said'] ?? null;
    if (!is_array($said) || $said['section'] !== $section) return null;
    unset($_SESSION['talk_said']);
    return $said['account'] === (int)$session['user']['acctid'] && $said['request'] + 1 === (int)($session['counter'] ?? 0) ? ['words' => $said['words'], 'button' => $said['button']] : null;
}

/**
 * What a module says to a player it mutes at a place (the hook insertcomment), or null for one it doesn't and for a moderator. What is printed there, the
 * module's own lines and then what it says, comes back in $printed.
 */
function resurrection_talk_muted(string $section, ?string &$printed = null): ?string {
    global $session, $output;
    $before = $output;
    $output = '';
    try {
        $args = modulehook('insertcomment', ['section' => $section]);
        $muted = !empty($args['mute']) && !((int)$session['user']['superuser'] & SU_EDIT_COMMENTS) ? (string)($args['mutemsg'] ?? '') : null;
        if ($muted !== null) output_notl('%s', $muted);
        $printed = (string)$output;
    } finally {
        $output = $before;
    }
    return $muted;
}

function addcommentary() {
	global $session, $emptypost;
    require_once 'lib/web_security.php';
    require_once 'lib/commentary_security.php';
    if (isset($_GET['removecomment'])) resurrection_commentary_refuse(405, 'Use POST for moderation.');
    resurrection_talk_press();
    if (isset($_POST['removecomment'])) resurrection_talk_remove();
    if (!isset($_POST['insertcommentary'])) { return; }
    resurrection_require_post();
    if (!$session['loggedin']) resurrection_commentary_refuse(403, 'Sign in to comment.');
    $feed = resurrection_talk_on_feed();
    try {
        $section = \Resurrection\Http\Input::string($_POST, 'section');
        $comment = trim(\Resurrection\Http\Input::string($_POST, 'insertcommentary'));
        $counter = \Resurrection\Http\Input::integer($_POST, 'counter');
        // On the feed a place may not have shown its box here (maintenance task 97): then the line has no verb, as a reply there has none.
        $box = $_SESSION['commentary_sections'][$section] ?? ($feed ? ['talkline' => 'says', 'schema' => false] : null);
        if ($box === null || preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section) !== 1) { throw new DomainException('Section not available.'); }
        ['talkline' => $talkline, 'schema' => $schema] = $box;
    } catch (DomainException|InvalidArgumentException $error) {
        if ($feed) resurrection_talk_refused(400, 'Invalid comment.');
        resurrection_commentary_refuse(400, 'Invalid comment.');
    }
    $kept = $comment === '' ? [] : [['Your comment, not posted:', $comment]];
    // The feed's box has a token that is used once, in place of the counter of the place's: that is the one of the page the player left.
    $token = $feed ? resurrection_feed_token($kept) : null;
    // A line is asked what a reply is asked, in the same order (resurrection_talk_reply(), resurrection_post_reply()).
    $muted = resurrection_talk_muted($section);
    if ($muted !== null) {
        resurrection_talk_staff();
        if ($token !== null) resurrection_feed_token_back($token);
        resurrection_talk_refuse_muted($muted, $kept);
    }
    // A line goes only where its page still stands (maintenance task 95; lib/posts.php), and from the feed to any public place, by the living.
    if ($feed ? !resurrection_feed_may_post($section) : !resurrection_may_speak($section)) {
        $message = $feed && empty($session['user']['alive']) ? RESURRECTION_FEED_DEAD['post']
            : 'Your comment was not posted: the page you wrote it on is out of date. Go back to it and send it again. Nothing was changed.';
        if ($token !== null) resurrection_feed_token_back($token);
        resurrection_commentary_refuse_anywhere(409, $message, 'Commentary', $message, $kept, $feed ? ['Return to the page', resurrection_talk_way()] : null);
    }

	if ($feed || (array_key_exists('commentcounter',$session) &&
			$session['commentcounter']==$counter)) {
		if ($section || $talkline || $comment) {
			$tcom = color_sanitize($comment);
			if ($tcom == "" || $tcom == ":" || $tcom == "::" || $tcom == "/me")
				$emptypost = 1;
			else {
				resurrection_commentary_limit($comment, $token);
				injectcommentary($section, $talkline, $comment, $schema, true);
			}
		}
	}
	if ($feed) resurrection_feed_posted();
}

function injectsystemcomment($section,$comment) {
	//function lets gamemasters put in comments without a user association...be careful, it is not trackable who posted it
	if (strncmp($comment, "/game", 5) !== 0) {
		$comment = "/game" . $comment;
	}
	injectrawcomment($section,0,$comment);
}

/** $parent is the post the line answers, 0 for a post (maintenance task 95), whose author is kept with it (maintenance task 97). Gives the line's number. */
function injectrawcomment($section, $author, $comment, int $parent = 0): int
{
    if (!preg_match('/\\A[A-Za-z0-9_-]{1,20}\\z/', $section) || mb_strlen($comment, 'UTF-8') > RESURRECTION_COMMENT_STORED) {
        throw new InvalidArgumentException('Invalid commentary section or length.');
    }
    db_query('INSERT INTO ' . db_prefix('commentary') . ' (postdate,section,author,comment,parent,answered) VALUES (?,?,?,?,?,?)', true,
        [date('Y-m-d H:i:s'), $section, (int)$author, $comment, $parent, resurrection_comment_answered($parent)]);
    $id = (int)db_insert_id();
	invalidatedatacache("comments-{$section}");
	// invalidate moderation screen also.
	invalidatedatacache("comments-or11");
    return $id;
}

/**
 * A line's letters as a reader has them: an accent or an emoji of several parts is one, and a color mark is one with the letter
 * after it. A line that is no text has none.
 *
 * @return list<string>
 */
function resurrection_comment_letters(string $line): array {
	if ((int)preg_match_all(\Resurrection\Security\MailContent::LETTER, $line, $found) === 0) return array();
	$letters = array();
	$mark = false;
	foreach ($found[0] as $letter) {
		if ($mark) $letters[count($letters) - 1] .= $letter;
		else $letters[] = $letter;
		$mark = !$mark && $letter === "`";
	}
	return $letters;
}

/** The most letters in a row before a space is put between two of them, 1.1.2's; a color mark counts as one, and so does its letter. */
const RESURRECTION_COMMENT_RUN = 45;

/** A long run in the talk is broken between letters. */
function resurrection_comment_broken(string $line): string {
	$letters = resurrection_comment_letters($line);
	if ($letters === array()) return $line;
	$broken = "";
	$run = 0;
	foreach ($letters as $letter) {
		if (strpbrk($letter, " \t\n\v\f\r") !== false) { $broken .= $letter; $run = 0; continue; }
		$counts = strlen($letter) > 1 && $letter[0] === "`" ? 2 : 1;
		// As in 1.1.2, the one after the space isn't among the next run's.
		if ($run + $counts > RESURRECTION_COMMENT_RUN) { $broken .= " "; $run = -1; }
		$broken .= $letter;
		$run += $counts;
	}
	return $broken;
}

/** A line of talk is cut to the letters that are kept, $most of them (until maintenance task 96 200, with the place's verb). */
function resurrection_comment_kept(string $line, int $most = RESURRECTION_COMMENT_LENGTH): string {
	$letters = resurrection_comment_letters($line);
	if ($letters === array() || mb_strlen($line, "UTF-8") <= $most) return $line;
	$kept = "";
	$length = 0;
	foreach ($letters as $letter) {
		$length += mb_strlen($letter, "UTF-8");
		if ($length > $most) break;
		$kept .= $letter;
	}
	return $kept;
}

/**
 * What a line of talk gets before it is kept: the line breaks out, the word filter, the colors past maxcolors out, what a module makes of it
 * (the hook commentary), a long run broken, the cut to what is kept, and then the place's verb round it (maintenance task 96; until then the cut
 * was last, and took the closing quote). $talkline is the place's verb, looked up in $schema; with null there is none, and the line stands as it
 * was said: a reply (resurrection_post_reply(), lib/posts.php) at a place whose box this session was not shown. One function for both since
 * maintenance task 95; until then it was injectcommentary()'s.
 */
function resurrection_comment_treated($comment, $talkline = null, $schema = false): string {
	$colorcount = 0;
	$verb = $talkline !== null;
	tlschema("commentary");
	$commentary = str_replace("`n","",soap($comment));
	$y = strlen($commentary);
	for ($x=0;$x<$y;$x++){
		if (substr($commentary,$x,1)=="`"){
			$colorcount++;
			if ($colorcount>=getsetting("maxcolors",10)){
				$commentary = substr($commentary,0,$x).color_sanitize(substr($commentary,$x));
				$x=$y;
			}
			$x++;
		}
	}

	$args = array('commentline'=>$commentary, 'commenttalk'=>$talkline ?? "says");
	$args = modulehook("commentary", $args);
	$commentary = $args['commentline'];
	if ($verb) {
		tlschema($schema);
		$talkline = translate_inline($args['commenttalk']);
		tlschema();
	}

	$commentary = resurrection_comment_kept(resurrection_comment_broken((string)$commentary));
	// Bind the raw comment below.
	// do an emote if the area has a custom talkline and the user
	// isn't trying to emote already.
	if ($verb && $talkline!="says" && substr($commentary,0,1)!=":" &&
			substr($commentary,0,2)!="::" &&
			substr($commentary,0,3)!="/me" &&
			substr($commentary,0,5) != "/game") {
		// The verb has what is left of the column: a hundred letters and more.
		$talkline = resurrection_comment_kept((string)$talkline, RESURRECTION_COMMENT_STORED - RESURRECTION_COMMENT_LENGTH - 11);
		$commentary = ":`3$talkline, \"`#$commentary`3\"";
	}
	tlschema();
	return $commentary;
}

/**
 * A line for the signed-in player, treated and kept where it isn't the same as the place's last one. $typed is whether they typed it themselves, in the place's box or the feed's: then
 * it calls whom it names (maintenance task 100, lib/post_names.php). One that a module writes for them calls nobody.
 */
function injectcommentary($section, $talkline, $comment, $schema=false, bool $typed=false) {
	global $session,$doublepost, $translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	// Make the comment pristine so that we match on it correctly.
	// Already raw input, including literal backslashes.
	tlschema("commentary");
	$doublepost=0;
	$emptypost = 0;
	if ($comment !="") {
		$commentary = resurrection_comment_treated($comment, (string)$talkline, $schema);
		if (substr($commentary,0,5)=="/game" && ($session['user']['superuser']&SU_IS_GAMEMASTER)==SU_IS_GAMEMASTER) {
			//handle game master inserts now, allow double posts
			injectsystemcomment($section,$commentary);
		} else {
			// The place's posts, without the replies (maintenance task 96); the sum keeps the key on parent out of it, as RESURRECTION_POSTS_ALONE does.
			$sql = "SELECT comment,author FROM " . db_prefix("commentary") . " WHERE section=? AND parent+0=0 ORDER BY commentid DESC LIMIT 1";
			$result = db_query($sql, true, [$section]);
			$row = db_fetch_assoc($result);
			db_free_result($result);
			if (!$row || $row['comment']!=$commentary ||
					$row['author']!=$session['user']['acctid']){
				// Whom it calls is written down with it, or neither is kept (maintenance task 100).
				$author = $session['user']['acctid'];
				$called = $typed ? resurrection_names_called((string)$section, $commentary) : array();
				if ($called === array()) injectrawcomment($section, $author, $commentary);
				else resurrection_posts_transaction(static fn () => resurrection_names_keep(injectrawcomment($section, $author, $commentary), $called));
				$session['user']['laston']=date("Y-m-d H:i:s");
			} else {
				$doublepost = 1;
			}
		}
		tlschema();
	}
}

function commentdisplay($intro, $section, $message="Interject your own commentary?",$limit=10,$talkline="says",$schema=false) {
	// Let's add a hook for modules to block commentary sections
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes"))
		return;

	if ($intro) output($intro);
	viewcommentary($section, $message, $limit, $talkline, $schema);
}

/**
 * A place to talk (maintenance task 55, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "A place to talk"): its
 * heading, the talk, and a short line right under the box, over the pager. A page prints it first and its story after it,
 * as the gardens, the Veteran's Club and the inn's tables do. $heading and $hint are plain words, translated in the page's
 * own namespace; $message, $limit, $talkline and $schema are commentdisplay()'s, and so are the hooks, each as often.
 *
 * Whether the talk is there: where a module closes it (blockcommentarea) nothing of this shows, and a page leaves out what
 * it says of the talk.
 */
function resurrection_talk_place(string $heading, string $section, string $message, int $limit = 10, string $talkline = "says", string $hint = "", string|false $schema = false): bool {
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes")) return false;
	// A color left open before the talk ends there, and one left open in it does not reach the story.
	output_notl("`0");
	rawoutput("<section class='rz-talkplace'>");
	viewcommentary($section, $message, $limit, $talkline, $schema, $heading, $hint);
	output_notl("`0");
	rawoutput("</section>");
	return true;
}

/**
 * A place's talk, every place's (maintenance task 96): what the last press did, the box, the posts with their replies and their buttons, the
 * newest first (lib/post_view.php), and the foot. The hooks run in the order they always ran, so the posts are made first and the box is printed
 * over them. $heading and $hint are resurrection_talk_place()'s (maintenance task 55); a talk without them has neither.
 */
function viewcommentary($section,$message="Interject your own commentary?",$limit=10,$talkline="says",$schema=false,$heading="",$hint="") {
 	global $session,$REQUEST_URI,$doublepost, $translation_namespace;
	global $emptypost;
    if (!is_string($section) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section)) { throw new InvalidArgumentException('Invalid commentary section.'); }
    $limit = max(1, min(100, (int)$limit));

	rawoutput("<a name='$section'></a>");
	// Let's add a hook for modules to block commentary sections
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes"))
		return;
	// A press of the talk opens the page here (maintenance task 96).
	rawoutput(resurrection_talk_anchor());
	if ($heading != "") rawoutput("<h2 class='rz-talkplace-head'>" . resurrection_plain_text(translate_inline($heading)) . "</h2>");
	$hint = $hint != "" ? resurrection_plain_text(translate_inline($hint)) : "";

	if ($schema === false)
		$schema=$translation_namespace;
	tlschema("commentary");

	// A name and a portrait lead to that player's page, under the Message of the Day too (maintenance task 98; none there until then). A visitor has no
	// such page, as in the warriors' list.
	$linkbios = !empty($session['loggedin']) ? resurrection_page_from() : false;

	if ($doublepost) output("`\$`bDouble post?`b`0`n");
	if ($emptypost) output("`\$`bWell, they say silence is a virtue.`b`0`n");


	$signed = !empty($session['loggedin']);
	// Needs to be here because scrolling through the commentary pages, entering a bio, then scrolling again forward
	// then re-entering another bio will lead to $com being smaller than 0 and this will lead to an SQL error later on.
	$com=\Resurrection\Http\Input::integer($_GET, 'comscroll');
	if ($com < 0) $com = 0;
	if (httpget("comscroll") !==false && (int)($session['lastcom'] ?? -1)==$com+1)
		$cid = (int)$session['lastcommentid'];
	else
		$cid = 0;

	$session['lastcom'] = $com;

	// Whether the page just before the one the player left has a page of newer ones after it. Asked only there, and no further than that page:
	// until maintenance task 96 every older page counted all that is newer, the whole talk where nothing was known, and a public talk stays now.
	$newadded = 0;
	if ($cid > 0) {
		$sql = "SELECT COUNT(*) AS newadded FROM (SELECT c.commentid FROM " . resurrection_posts_from() .
			" WHERE " . resurrection_posts_shown() . " AND " . RESURRECTION_POSTS_ALONE . " AND c.section=? AND c.commentid>? ORDER BY c.commentid LIMIT ?) AS newer";
		$newadded = (int)db_query($sql, true, [...resurrection_posts_reader(), $section, $cid, $limit + 1])[0]['newadded'];
	}

	$commentbuffer = array();
	if ($cid == 0) {
		// Bound: `comscroll` is a request value. 1.1.2 pasted the page times the page size in; a page past PHP's
		// integer range became a float there and the page failed with a database error. Past the end is empty.
		// One more than the page shows, only to know whether an older page has any (maintenance task 55).
		$offset = $com > intdiv(PHP_INT_MAX, $limit) ? PHP_INT_MAX : $com * $limit;
		$commentbuffer = resurrection_posts_read(RESURRECTION_POSTS_ALONE . " AND c.section=? ORDER BY c.commentid DESC LIMIT ?,?", [$section, $offset, $limit + 1]);
	} else {
		$commentbuffer = array_reverse(resurrection_posts_read(RESURRECTION_POSTS_ALONE . " AND c.section=? AND c.commentid>? ORDER BY c.commentid ASC LIMIT ?", [$section, $cid, $limit]));
	}
	// Whether there is an older page: the player came from one, or there was one comment more.
	$hasolder = $cid > 0 || count($commentbuffer) > $limit;
	$commentbuffer = array_slice($commentbuffer, 0, $limit);

	$rowcount = count($commentbuffer);
	if ($rowcount > 0)
		$session['lastcommentid'] = $commentbuffer[0]['commentid'];

	// The talk was shown to this session, whichever page of it (maintenance task 95, resurrection_talk_grant(), lib/posts.php).
	resurrection_talk_grant('talk', $section);

	// The chat feed's grant (maintenance task 37): the newest page of a section's list (no comscroll, or 0, and no
	// cid), shown to a signed-in player, lets this session's script ask chatfeed.php for the section's new comments for
	// LOGINTIMEOUT seconds (resurrection_commentary_feed()). A list with no box (message "X") records none. The list then
	// names the feed's address, its newest comment and the page's size (below).
	$feed = "";
	if ($signed) {
		// Where the talk's presses go: the address its box posts to. The feed draws by it, and a press finds its way back by the page's size.
		$at = resurrection_talk_address("comment=1");
		$_SESSION['commentary_shown'][$section] = array('at' => $at, 'limit' => $limit);
		addnav("", $at);
		$feed = " data-rz-talk='chatfeed.php?section=" . rawurlencode($section) . "'";
		if ($com == 0 && $cid == 0 && $message != "X") {
			resurrection_talk_grant('feed', $section);
			$feed .= " data-rz-feed='chatfeed.php?section=" . rawurlencode($section) . "' data-rz-feed-after='"
				. (int)($commentbuffer[0]['commentid'] ?? 0) . "' data-rz-feed-limit='" . (int)$limit . "'" . resurrection_comment_ago_words();
		}
	}

	// The posts, the replies they show, the counts and the player's own likes, each asked for once.
	$all = \Resurrection\Http\Input::integer($_GET, 'replies', 0, 0);
	$open = $all > 0 ? array($all) : array();
	$view = resurrection_post_view($section, $linkbios, $message == "X", ($com > 0 ? "comscroll=" . $com . "&" : ""));
	$posts = resurrection_posts_built($commentbuffer, resurrection_posts_hanging(array_map('intval', array_column($commentbuffer, 'commentid')), $open, resurrection_post_public($section)), $view);

	// The moderate hook runs on every page with a talk, as in 1.1.2, and its line stands in the page.
	resurrection_comment_places_heard();
	$needclose = 0;
	// The line between new and old (maintenance task 55) stands under the last new one, where an older one follows it (maintenance task 96; until
	// then the newest were last, and "New since you were here" stood over the first new one). It is no post, so no hook gets it.
	$since = resurrection_comment_since(array_reverse($commentbuffer));
	$since = $since === null || $since === 0 ? null : $rowcount - 1 - $since;
	$list = "";
	if ($rowcount > 0) {
		modulehook("collapse{",array("name"=>"com-".$section));
		$needclose = 1;
		$posts = resurrection_posts_heard($posts);
	}

	// The box, its label over it and its hint under it, or what a module says of a player it mutes.
	$speaks = false;
	$box = "";
	if ($session['user']['loggedin']) {
		$muted = resurrection_talk_muted($section, $box);
		$speaks = $muted === null && $message != "X";
	}
	// A color the lines before left open ends before the talk, so no span holds it.
	output_notl("`0");
	if ($signed) {
		resurrection_talk_said($section);
		rawoutput(resurrection_talk_form($section, $com, $all));
	}
	rawoutput($box);
	if ($speaks) {
		// The message labels the comment input talkform() prints next (Phase 5 task 9); the color is closed
		// first, so the label never straddles a color span.
		resurrection_talk_label((string)$message, true);
		talkform($section,$talkline,$limit,$schema);
		if ($hint !== "") rawoutput("<p class='rz-hint'>" . $hint . "</p>");
		$speaks = resurrection_may_speak($section);
	}

	// The posts are a list (Phase 5 task 10), one item each, and so are a post's replies. A page whose talk goes on by itself has the list with
	// nothing in it too, so that the first post comes in.
	$told = array();
	foreach ($posts as $place => $post) {
		$told[$post['id']] = resurrection_post_told($post['now'], $speaks);
		$list .= resurrection_post_item($post, $view, $speaks);
		if ($place === $since) $list .= "<li class='rz-comment-since'><span>" . resurrection_comment_attribute(translate_inline("Before your last visit")) . "</span></li>";
	}
	$jump = false;
	if (!isset($session['user']['prefs']['nojump']) || $session['user']['prefs']['nojump'] == false) {
		$jump = true;
	}

	$older = translate_inline("Older");
	$ref = translate_inline("Refresh");
	$newer = translate_inline("Newer");
	// The pager is a row of 44px secondary buttons (Phase 5 task 10), 1.1.2's Previous and Next links with their keys and targets: Older and
	// Newer, each only where it leads to a page (maintenance task 55), and at its right what the talk is made with (maintenance task 96). Refresh,
	// its third until then, is for a browser without scripts: where they run, new posts come in by themselves.
	$pager = array();
	if ($hasolder){
		$req = comscroll_sanitize($REQUEST_URI)."&comscroll=".($com+1);
		$req = str_replace("?&","?",$req);
		if (!strpos($req,"?")) $req = str_replace("&","?",$req);
		$req .= "&refresh=1";
		if ($jump) {
			$req .= "#$section";
		}
		$pager[] = array($older, $req);
		addnav("",$req);
	}
	$last = appendlink(comscroll_sanitize($REQUEST_URI),"refresh=1");

	// Okay.. we have some smart-ass (or stupidass, you guess) players
	// who think that the auto-reload firefox plugin is a good way to
	// avoid our timeouts.  Won't they be surprised when I take that little
	// hack away.
	$last = appendcount($last);

	$last = str_replace("?&","?",$last);
	if ($jump) {
		$last .= "#$section";
	}
	//if (!strpos($last,"?")) $last = str_replace("&","?",$last);
	//debug($last);
	addnav("",$last);
	if ($com>0 || ($cid > 0 && $newadded > $limit)){
		$req = comscroll_sanitize($REQUEST_URI)."&comscroll=".($com-1);
		$req = str_replace("?&","?",$req);
		if (!strpos($req,"?")) $req = str_replace("&","?",$req);
		$req .= "&refresh=1";
		if ($jump) {
			$req .= "#$section";
		}
		$pager[] = array($newer, $req);
		addnav("",$req);
	}
	if ($list !== "" || str_contains($feed, 'data-rz-feed=')) {
		rawoutput("<ul class='rz-comments rz-posts'" . $feed . ($feed === "" ? "" : resurrection_comment_feed_words((string)$ref, $last, str_contains($feed, 'data-rz-feed=') ? $told : null)) . ">" . $list . "</ul>");
	}
	rawoutput(resurrection_talk_foot($pager, array($ref, $last)));
	resurrection_translator_loose();
	tlschema();
	if ($needclose) modulehook("}collapse");
}

/**
 * The words over the comment box, its label, or over the line that says there is no box (maintenance task 55): muted, by the
 * stylesheet, where 1.1.2 had them in green. They are looked up with 1.1.2's marks, so that a host's translation is found;
 * a colour the page or the translation gives them stays.
 */
function resurrection_talk_label(string $message, bool $box): void {
	output_notl("`0");
	rawoutput($box ? "<label for='inputinsertcommentary'>" : "<p class='rz-talk-label'>");
	output_notl(preg_replace('/\A(?:`n|`@|\s)+|(?:`n|\s)+\z/', '', translate("`n`@" . $message . "`n")));
	output_notl("`0");
	rawoutput($box ? "</label>" : "</p>");
}

/**
 * What the chat feed's script needs to say how old a comment is, as the page does (maintenance task 55): the words of
 * resurrection_ago(), on the list. Nothing for a player who reads Real Time or no time.
 */
function resurrection_comment_ago_words(): string {
	global $session;
	if (($session['user']['prefs']['timestamp'] ?? RESURRECTION_COMMENT_TIMESTAMP_DEFAULT) != 2) return "";
	resurrection_ago(0, 0, $words);
	$html = "";
	foreach ($words as $name => $word) $html .= " data-rz-ago-" . $name . "='" . resurrection_comment_attribute($word) . "'";
	return $html;
}

/**
 * What the chat feed's script says and leads to when it stops: the page again and the button's word. Where there is a feed, $told is what each post of the page
 * is like (resurrection_post_told()), by its number, and the script says so where it stops for good (maintenance task 97; until then it stopped without a word).
 *
 * @param array<int, string>|null $told
 */
function resurrection_comment_feed_words(string $refresh, string $link, ?array $told): string {
	$html = " data-rz-feed-refresh='" . resurrection_comment_attribute($link) . "' data-rz-feed-refresh-word='" . resurrection_comment_attribute($refresh) . "'";
	if ($told === null) return $html;
	// Looked up without the line break translate_inline() prints, so that the page is what it was but for this.
	$stopped = (string)translate("New messages have stopped coming in.");
	resurrection_translator_gather();
	return $html . " data-rz-feed-stopped='" . resurrection_comment_attribute($stopped)
		. "' data-rz-feed-told='" . implode(',', array_map(static fn (int $id, string $like): string => $id . ':' . $like, array_keys($told), $told)) . "'";
}

/**
 * A row's text as its list item prints it, after the viewcommentary hook (maintenance task 37, from viewcommentary()):
 * the line's closing line break taken off and an open colour closed. The page prints it through output_notl(), the
 * chat feed through the same appoencode() pass.
 */
function resurrection_comment_item(mixed $line): string {
	return preg_replace('/`n\s*\z/', '', (string)$line)."`0";
}

/** The most rows one chat feed answer holds (maintenance task 37); "more" says there are others. */
const RESURRECTION_COMMENTARY_FEED_ROWS = 25;

/** Seconds between two answers of the chat feed for one section and session (maintenance task 37). */
const RESURRECTION_COMMENTARY_FEED_INTERVAL = 10;

/** How many posts a request of the feed may name: a page shows at most this many. */
const RESURRECTION_COMMENTARY_FEED_POSTS = 100;

/**
 * The chat feed (maintenance task 37, Jim's decision of 2026-12-19; chatfeed.php, assets/ui/behaviors.js), for the script on the page that showed
 * a place's talk. It runs without the page hit (RESURRECTION_FEED_HIT in common.php), without saveuser() and outside forced navigation, and a GET
 * writes nothing in the database. Its session state is the grant viewcommentary() recorded and the time of its last answer.
 *
 * A GET asks for what came after the newest post the page has ($query['after']) and, since maintenance task 96, how the posts it shows are now
 * ($query['posts'], their numbers, and $query['open'], those whose replies are all shown); since maintenance task 97 what it was told each is like, too
 * ($query['told'], resurrection_post_told()), so that one that hasn't changed is left out:
 *
 * 405 for a method that is neither GET nor POST; 400 for a section viewcommentary() would refuse, an after that is not a whole number of at least
 * 0 or a list that isn't one; 403 for __all__, a section with no grant in the last LOGINTIMEOUT seconds or one whose grant was for another clan,
 * clan rank or staff flags, and a section the blockcommentarea hook blocks; 429 with Retry-After within RESURRECTION_COMMENTARY_FEED_INTERVAL
 * seconds of the section's last answer, which changes nothing; else 200 with
 * {"rows": [{"id", "class", "html", "told"}], "posts": [{"id", "html", "told"}], "gone": [ids], "more", "now"}:
 * - rows: at most RESURRECTION_COMMENTARY_FEED_ROWS new posts, the oldest first, of what the player sees (resurrection_posts_shown(), lib/posts.php),
 *   each drawn as the page draws it (lib/post_view.php), with every link and button, through the viewcommentary hook;
 * - posts: of each named post that stands there and isn't as the page was told, what is under its words now: its buttons, its counts and its replies;
 * - gone: the named ones this player doesn't see there. They are looked for at this place alone and by the one rule, so that one from another place,
 *   one that is closed to them and one that never was get the same answer;
 * - and the server's time, by which the script keeps the list's times right (maintenance task 55).
 *
 * A GET with $query['all'], a post's number, is "See All": what is under that post with every reply, {"id", "html", "told"}, where this session was shown the
 * talk. It waits for nothing. 404 for a post that isn't there for this player.
 *
 * A POST is a heart pressed on the page ($post: the form token and the button's own value): what the press does, as JSON, {"liked", "likes"}. With $post['feed'] it is a
 * question of the feed's page (maintenance task 97) or a player's (task 98), answered as a place's is (resurrection_feed_answer(), lib/feed.php); and with $post['names']
 * it asks whose name begins so, while one is written in a box (maintenance task 100, resurrection_names_answer(), lib/post_names.php).
 *
 * @param array<mixed> $query the request's query ($_GET)
 * @param array<mixed> $post the request's body ($_POST)
 * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
 */
function resurrection_commentary_feed(string $method, array $query, array $post = array()): array {
	global $session;
	$headers = array('Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store');
	$refuse = static fn (int $status, string $error, array $more = array()): array
		=> array('status' => $status, 'headers' => $headers + $more, 'body' => array('error' => $error));
	$answer = static fn (array $body): array => array('status' => 200, 'headers' => $headers, 'body' => $body);
	if ($method === 'POST') {
		if (empty($session['loggedin']) || !\Resurrection\Security\Csrf::valid($_SESSION, $post['csrf_token'] ?? null)) return $refuse(403, 'Not available.');
		if (isset($post['feed'])) {
			require_once __DIR__ . '/feed.php';
			return resurrection_feed_answer($post, $refuse, $answer);
		}
		if (isset($post['names'])) return resurrection_names_answer($post, $refuse, $answer);
		$asked = resurrection_talk_asked($post['press'] ?? null);
		if ($asked === null || !in_array($asked[0], array('like', 'unlike'), true)) return $refuse(400, 'Invalid request.');
		$done = resurrection_post_like($asked[1], $asked[0] === 'like');
		if ($done['status'] !== 200) return $refuse($done['status'], 'Not available.');
		list($likes, $liked) = resurrection_post_likes($asked[1]);
		return $answer(array('liked' => $liked, 'likes' => $likes));
	}
	if ($method !== 'GET') return $refuse(405, 'Use GET or POST.', array('Allow' => 'GET, POST'));
	$section = $query['section'] ?? null;
	if (!is_string($section) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section)) return $refuse(400, 'Invalid request.');
	$named = resurrection_commentary_feed_asked($query);
	if ($named === null) return $refuse(400, 'Invalid request.');
	['all' => $all, 'after' => $after, 'posts' => $posts, 'open' => $open, 'told' => $told] = $named;
	if (empty($session['loggedin']) || $section === '__all__') return $refuse(403, 'Not available.');
	if (!resurrection_talk_granted($all === null ? 'feed' : 'talk', $section)) return $refuse(403, 'Not available.');
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes")) return $refuse(403, 'Not available.');
	if ($all === null) {
		$wait = resurrection_commentary_feed_wait($section);
		if ($wait > 0) return $refuse(429, 'Too soon.', array('Retry-After' => (string)$wait));
	}

	$found = $all !== null ? array() : resurrection_posts_read(RESURRECTION_POSTS_ALONE . " AND c.section=? AND c.commentid > ? ORDER BY c.commentid ASC LIMIT ?", array($section, $after, RESURRECTION_COMMENTARY_FEED_ROWS + 1));
	$more = count($found) > RESURRECTION_COMMENTARY_FEED_ROWS;
	$found = array_slice($found, 0, RESURRECTION_COMMENTARY_FEED_ROWS);
	$new = array_map('intval', array_column($found, 'commentid'));
	// The posts the page shows, looked for at this place alone.
	$there = array();
	foreach ($posts === array() ? array() : db_query('SELECT c.commentid, c.section, c.comment FROM ' . resurrection_posts_from() . ' WHERE ' . resurrection_posts_shown() . ' AND ' . RESURRECTION_POSTS_ALONE
		. ' AND c.section=? AND c.commentid IN (' . resurrection_posts_marks($posts) . ')', true, array(...resurrection_posts_reader(), $section, ...$posts)) as $row) $there[(int)$row['commentid']] = array('section' => (string)$row['section'], 'comment' => (string)$row['comment']);
	if ($all !== null && $there === array()) return $refuse(404, 'Not available.');
	$hanging = resurrection_posts_hanging(array_values(array_unique(array(...$new, ...array_keys($there)))), $open, resurrection_post_public($section));

	tlschema("commentary");
	// A player's page opened from the talk under the Message of the Day leads back there.
	$at = (string)($_SESSION['commentary_shown'][$section]['at'] ?? '');
	$view = resurrection_post_view($section, str_starts_with($at, 'motd.php') ? RESURRECTION_PAGE_FROM['motd'] : '', false, '', $at);
	$speaks = resurrection_may_speak($section) && resurrection_talk_muted($section) === null;
	$rows = array();
	foreach (resurrection_posts_heard(resurrection_posts_built($found, $hanging, $view)) as $drawn) $rows[] = resurrection_commentary_feed_row($drawn, $view, $speaks);
	$standing = resurrection_commentary_feed_standing(array_diff_key($there, array_flip($new)), $all === null ? $told : array(), $hanging, $view, static fn (): bool => $speaks);
	tlschema();
	if ($all !== null) return $answer($standing[0]);
	return $answer(array('rows' => $rows, 'posts' => $standing, 'gone' => array_values(array_diff($posts, array_keys($there))), 'more' => $more, 'now' => time()));
}

/**
 * What a question of a page's script names, a place's and the feed's alike (maintenance task 97): the newest post it has ('after'), the posts it shows ('posts'), what it
 * was told each is like ('told', in the same order), and those whose replies are all shown ('open'); or one post whose every reply it asks for ('all'). Null for
 * what can't be read.
 *
 * @param array<mixed> $asked
 * @return array{all: ?int, after: int, posts: list<int>, open: list<int>, told: array<int, string>}|null
 */
function resurrection_commentary_feed_asked(array $asked): ?array {
	$number = static fn (mixed $value): bool => is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/', $value) === 1 && (string)(int)$value === $value;
	$all = $asked['all'] ?? null;
	$after = $asked['after'] ?? null;
	$posts = resurrection_commentary_feed_posts($asked['posts'] ?? '');
	$open = resurrection_commentary_feed_posts($asked['open'] ?? '');
	$told = $asked['told'] ?? '';
	if (!$number($all ?? $after) || $posts === null || $open === null || !is_string($told) || preg_match('/\A(?:[a-f0-9]{0,12}(?:,[a-f0-9]{0,12}){0,' . RESURRECTION_COMMENTARY_FEED_POSTS . '})?\z/', $told) !== 1) return null;
	if ($all !== null) return array('all' => (int)$all, 'after' => 0, 'posts' => array((int)$all), 'open' => array((int)$all), 'told' => array());
	$told = $told === '' ? array() : explode(',', $told);
	return array('all' => null, 'after' => (int)$after, 'posts' => $posts, 'open' => $open, 'told' => count($told) === count($posts) && $posts !== array() ? array_combine($posts, $told) : array());
}

/** How many seconds the script must wait for its next answer, 0 for none; an answer that is given is counted. */
function resurrection_commentary_feed_wait(string $section): int {
	$now = time();
	$last = $_SESSION['commentary_feed_answered'][$section] ?? null;
	if (is_int($last) && $last <= $now && $now - $last < RESURRECTION_COMMENTARY_FEED_INTERVAL) return RESURRECTION_COMMENTARY_FEED_INTERVAL - ($now - $last);
	$_SESSION['commentary_feed_answered'][$section] = $now;
	return 0;
}

/**
 * A new post, as an answer has it.
 *
 * @param array<string, mixed> $drawn
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @return array{id: int, class: string, html: string, told: string}
 */
function resurrection_commentary_feed_row(array $drawn, array $view, bool $speaks): array {
	return array('id' => $drawn['id'], 'class' => $drawn['class'] . ' rz-post', 'html' => resurrection_post_whole($drawn, $view, $speaks), 'told' => resurrection_post_told($drawn['now'], $speaks));
}

/**
 * Of the posts a page shows and that stand there, those that aren't as the page was told (maintenance task 97): what is under the words of each now. One that
 * is as it was is neither drawn nor answered, so the hooks of its replies' rows run for it when something changed.
 *
 * @param array<int, array{section: string, comment: string}> $there
 * @param array<int, string> $told
 * @param array{held: array<int, int>, seen: array<int, int>, replies: array<int, list<array<string, mixed>>>, likes: array<int, array{0: int, 1: bool}>, calls: array<int, array<array-key, int>>} $hanging
 * @param array<string, mixed> $view resurrection_post_view()'s
 * @param callable(string): bool $speaks whether the reader may answer what was said at a place
 * @return list<array{id: int, html: string, told: string}>
 */
function resurrection_commentary_feed_standing(array $there, array $told, array $hanging, array $view, callable $speaks): array {
	$changed = array();
	foreach ($there as $id => $post) {
		$now = resurrection_post_told(resurrection_post_like_now($id, $post['comment'], $hanging, $view), $speaks($post['section']));
		if (($told[$id] ?? '') !== $now) $changed[$id] = $now;
	}
	$standing = array();
	foreach (resurrection_posts_heard(array_map(static fn (int $id): array => resurrection_post_hangs($view, $id, $hanging), array_keys($changed))) as $drawn) {
		$standing[] = array('id' => $drawn['id'], 'html' => resurrection_post_under($drawn, $view, $speaks($there[$drawn['id']]['section'])), 'told' => $changed[$drawn['id']]);
	}
	return $standing;
}

/**
 * The posts a request of the feed names, their numbers with commas between them; '' for none, and null for what is no such list or too long.
 *
 * @return list<int>|null
 */
function resurrection_commentary_feed_posts(mixed $named): ?array {
	if ($named === '') return array();
	if (!is_string($named) || preg_match('/\A[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9})*\z/', $named) !== 1) return null;
	$posts = array_values(array_unique(array_map('intval', explode(',', $named))));
	return count($posts) > RESURRECTION_COMMENTARY_FEED_POSTS ? null : $posts;
}

/**
 * The pager of the moderator's list (Phase 5 task 10; until maintenance task 96 every place's, resurrection_talk_foot() now): Older and Newer as a
 * row of 44px secondary buttons, each the link 1.1.2 printed. Only a page that exists has one (maintenance task 55).
 *
 * @param list<array{0: string, 1: string}> $items label (already translated, HTML) and link
 */
function resurrection_comment_pager($items){
	$out = "<nav class='rz-pager' aria-label=\"".htmlspecialchars(translate_inline("Comment pages"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\">";
	foreach ($items as $item) $out .= "<a class='button' href=\"{$item[1]}\">{$item[0]}</a>";
	return $out."</nav>";
}

/**
 * The box, every place's and Moderation's. $limit is 1.1.2's, and nothing asks it since maintenance task 96: until then a player who wrote half of
 * what a place showed of a day had no box there (the setting postinglimit).
 *
 * The feed's (maintenance task 97) is the same box, and $section the place its line goes to. Its token is used once and stands in place of the counter, which is the one
 * of the page the player left: that page's own box still posts.
 */
function talkform($section,$talkline,$limit=10,$schema=false){
	require_once("lib/forms.php");
	global $REQUEST_URI,$session,$translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	tlschema("commentary");

	$jump = false;
	if (isset($session['user']['prefs']['nojump']) && $session['user']['prefs']['nojump'] == true) {
		$jump = true;
	}

	$feed = resurrection_talk_on_feed();
	$req = resurrection_talk_posts_to();
	if ($jump && !$feed) {
		$req .= "#$section";
	}
	if (!$feed) addnav("",$req);
	// The form is laid out as its label, then the input and Post in a row that wraps, the characters left under them
	// (Phase 5 task 10; Post since maintenance task 96, Send since task 36, 1.1.2's Add).
	output_notl("<form action=\"$req\" method='POST' autocomplete='false' class='rz-talkform'>",true);
    if ($feed) {
        rawoutput(resurrection_feed_box_fields($section));
    } else {
        rawoutput(resurrection_csrf_field());
        $_SESSION['commentary_sections'][$section] = ['talkline' => $talkline, 'schema' => $schema];
        resurrection_talk_grant('box', $section);
    }
	// Where a name calls somebody the box has the list of players while one is written (maintenance task 100).
	previewfield("insertcommentary", $session['user']['name'], $talkline, true, (resurrection_public_place((string)$section) ? array("data-rz-names"=>"chatfeed.php") : array()) + array("size"=>"40", "maxlength"=>RESURRECTION_COMMENT_LENGTH));
	// A clan's custom say line is player text; the hidden field is informational (the session holds the talk line).
	if (!$feed) {
		rawoutput("<input type='hidden' name='talkline' value='".htmlspecialchars((string)$talkline, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>");
		rawoutput("<input type='hidden' name='schema' value='$schema'>");
		rawoutput("<input type='hidden' name='counter' value='{$session['counter']}'>");
		$session['commentcounter'] = $session['counter'];
	}
	if ($section=="X"){
		$vname = getsetting("villagename", LOCATION_FIELDS);
		$iname = getsetting("innname", LOCATION_INN);
		$sections = commentarylocs();
		reset ($sections);
		rawoutput(resurrection_label_for('commentary-section', "Section:", true));
		output_notl("<select name='section'".resurrection_control_id('commentary-section').">",true);
		while (list($key,$val)=resurrection_array_next($sections)){
            $_SESSION['commentary_sections'][$key] = ['talkline' => $talkline, 'schema' => $schema];
            resurrection_talk_grant('box', (string)$key);
			output_notl("<option value='$key'>$val</option>",true);
		}
		output_notl("</select>",true);
	}else{
		output_notl("<input type='hidden' name='section' value='$section'>",true);
	}
	$send = htmlentities(translate_inline("Post"), ENT_QUOTES, getsetting("charset", "ISO-8859-1"));
	output_notl("<input type='submit' class='".resurrection_button_class(true)."' value='$send'>`n",true);
	rawoutput("<div id='previewtext'></div></form>");
	tlschema();
}
?>
