<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
// translator ready
// addnews ready
// mail ready
require_once("lib/datetime.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");

/** The reason a quick ban gives when the moderator writes none (Jim's decision of 2026-12-03, maintenance task 15). */
const RESURRECTION_QUICK_BAN_REASON = "Banned for 3 days for comments that broke the game's rules.";

/**
 * Comments a page on the moderation overview (maintenance task 15; 1.1.2 showed 100). The overview mixes every
 * section, and each comment carries its checkbox and Ban link: 25 is about two screens on a desktop and four on a
 * phone, a batch a moderator reads, checks and deletes at once; the pager reaches the rest.
 */
const RESURRECTION_MODERATION_PAGE_SIZE = 25;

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
 * page (viewcommentary()) and the chat feed (resurrection_commentary_feed()) both build every row here. $row is one
 * commentary row joined with its author's name, acctid, clanrank and race and their clan's clanshort; $linkbios links the
 * name to the bio, else it is the unlinked span; $moderation adds the section's name to the head line (the moderation
 * pages, message "X").
 *
 * $board, null for the chat, makes it a row of the Crier's Board (maintenance task 39, modules/criersboard.php): its
 * text is always a plain comment, as typed (never an emote, an area's verb or a game master's line), and $board, the
 * board's own markup (its replies and its buttons), ends its body. With null the row is the chat's, byte for byte. A board
 * row's answer also holds its name (the head line's first part), its time and its words, each its own markup (maintenance
 * task 69: a reply shows these and no portrait).
 *
 * @param array<string, mixed> $row
 * @return array{html: string, class: string, link: string, ban: ?string, name?: string, time?: string, words?: string}
 */
function resurrection_comment_row(array $row, bool $linkbios, bool $moderation, ?string $board = null): array {
	global $session;
	$clanrankcolors=array("`!","`#","`^","`&","`\$");
	// The same colours as classes, for the clan tag's border (maintenance task 55).
	$clanrankclasses=array("colLtBlue","colLtCyan","colLtYellow","colLtWhite","colLtRed");
	$ban = null;
	$row['comment'] = comment_sanitize($row['comment']);
	$x=0;
	$ft="";
	for ($x=0;strlen($ft)<5 && $x<strlen($row['comment']);$x++){
		if (substr($row['comment'],$x,1)=="`" && strlen($ft)==0) {
			$x++;
		}else{
			$ft.=substr($row['comment'],$x,1);
		}
	}

	$link = "bio.php?char=" . $row['acctid'] .
		"&ret=".URLEncode($_SERVER['REQUEST_URI']);

	if (substr($ft,0,2)=="::")
		$ft = substr($ft,0,2);
	elseif (substr($ft,0,1)==":")
		$ft = substr($ft,0,1);
	elseif (substr($ft,0,3)=="/me")
		$ft = substr($ft,0,3);

	$row['comment'] = holidayize($row['comment'],'comment');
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
		$prefix = ($row['clanshort']>""?"{$rankcolor}&lt;`2{$row['clanshort']}{$rankcolor}&gt; `&":"");
		$rawname = $prefix.$rawname;
		// The clan tag after the name: its letters with their own codes, and round them a border in the rank's colour, which
		// 1.1.2's brackets had (maintenance task 55).
		if ($row['clanshort']>"") $clan = "<span class='" . trim('rz-comment-clan ' . ($clanrankclasses[$rank] ?? '')) . "'><span class='rz-comment-tag'>"
			. resurrection_comment_markup(comment_sanitize((string)$row['clanshort'])) . "</span></span>";
	}
	// The comment's kind (maintenance task 36; docs/UI-DESIGN-SPEC.md, "Commentary"). A game master's /game line
	// (author 0, no name); a comment in an area with its own talk line, stored by injectcommentary() as
	// :`3<verb>, "`#<text>`3", shown as a plain comment with its verb; any other emote (:, ::, /me), its action where the
	// words stand, in italics (maintenance task 55; beside the name until then); else a plain comment. The ban reason
	// ($ban) keeps 1.1.2's sentence.
	$kind = 'plain';
	$verb = '';
	$text = $row['comment'];
	$x = ($ft=="::" || $ft=="/me" || $ft==":" || $ft=="/game") ? strpos($row['comment'],$ft) : false;
	if ($board === null && $ft=="/game" && $row['name'] === '') {
		if ($x!==false) {
			$kind = 'game';
			$text = substr($row['comment'],0,$x).substr($row['comment'],$x+strlen($ft));
		}
	} elseif ($board === null && preg_match('/\A:`3((?:(?!, "`#).)+), "`#(.*)`3"\z/s', $row['comment'], $said) === 1) {
		$kind = 'verb';
		$verb = $said[1];
		$text = $said[2];
		$ban = substr($row['comment'],0,$x)."`0`&{$rawname}`0`& ".substr($row['comment'],$x+strlen($ft))."`0`n";
	} elseif ($board === null && ($ft=="::" || $ft=="/me" || $ft==":")) {
		if ($x!==false) {
			$kind = 'emote';
			// The colour codes before the marker (1.1.2 printed them ahead of the name, then reset them) colour the action.
			$text = substr($row['comment'],0,$x).substr($row['comment'],$x+strlen($ft));
			$ban = substr($row['comment'],0,$x)."`0`&{$rawname}`0`& ".substr($row['comment'],$x+strlen($ft))."`0`n";
		}
	}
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
	if ($moderation) {
		// Maintenance task 16: the comment's section by its name (commentarylocs(): the game's own sections, and each
		// active module's through its moderate hook, such as the Dark Horse tavern's name), or its key where nothing
		// names it (a module that is off); 1.1.2 printed every key ("(darkhorse)"). A clan hall is named by its clan
		// since maintenance task 20 (resurrection_comment_section_name()). The key itself, kept beside the line, groups
		// the comments below (1.1.2 read it back out of the line).
		$sectionnames = commentarylocs();
		$meta[] = "<span class='rz-comment-section'>" . resurrection_comment_markup("(" . resurrection_comment_section_name((string)$row['section'], $sectionnames) . "`0)") . "</span>";
	}

	// The row (maintenance task 36): the portrait, then the head line (the name linked to the bio, the clan tag, the
	// verb, the time), then the words in the page's text colour, an emote's action in italics (maintenance task 55). A game
	// master's line has no portrait and no name.
	$head = array();
	if ($kind !== 'game') {
		if ($name !== '') {
			$head[] = $linkbios ? "<a href='$link' class='rz-plain-link rz-comment-name'>$name</a>" : "<span class='rz-comment-name'>$name</span>";
		}
		if ($clan !== '') $head[] = $clan;
		if ($kind === 'verb') $head[] = "<span class='rz-comment-verb'>" . resurrection_comment_markup($verb) . "</span>";
	}
	$head = array_merge($head, $meta);
	$body = $head === array() ? '' : "<div class='rz-comment-head'>" . implode(' ', $head) . "</div>";
	$body .= "<div class='rz-comment-text" . ($kind === 'emote' ? " rz-comment-action" : "") . "'>" . resurrection_comment_markup($text) . "</div>";
	if ($board !== null) $body .= $board;
	$portrait = '';
	if ($kind !== 'game') {
		$art = $row['acctid'] === null ? null : resurrection_comment_portrait((int)$row['acctid'], (string)($row['race'] ?? ''));
		$portrait = $art === null ? "<span class='rz-comment-portrait rz-comment-portrait-none' aria-hidden='true'></span>"
			: "<img class='rz-comment-portrait' src='" . resurrection_comment_attribute($art['src']) . "' alt='" . resurrection_comment_attribute($art['alt'])
				. "' width='" . (int)$art['width'] . "' height='" . (int)$art['height'] . "'>";
	}
	$html = $portrait . "<div class='rz-comment-body'>" . $body . "</div>";
	$class = 'rz-comment' . ($kind === 'game' ? ' rz-comment-game'
		: (!empty($session['user']['acctid']) && (int)$row['author'] === (int)$session['user']['acctid'] ? ' rz-comment-own' : ''));
	$out = array('html' => $html, 'class' => $class, 'link' => $link, 'ban' => $ban);
	// The board's row has its parts too, for a reply and the report page (maintenance task 69): the name as the head line
	// has it, the time and the words.
	if ($board !== null) $out += array('name' => $head[0] ?? '', 'time' => $meta[0] ?? '', 'words' => resurrection_comment_markup($text));
	return $out;
}

/**
 * Where "New since you were here" stands in one list of comments (maintenance task 55): the place of the first one that
 * came after the player's last page before this sign-in ($_SESSION['last_visit'], lib/sign_in.php, in the clock of a
 * comment's date) and after the player's own last one, so that nobody's own words have the line over them. Null with none,
 * and for a session without that time: a visitor's, or one from before an upgrade.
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

$comsecs = array();
function commentarylocs() {
	global $comsecs, $session;
	if (is_array($comsecs) && count($comsecs)) return $comsecs;

	$vname = getsetting("villagename", LOCATION_FIELDS);
	$iname = getsetting("innname", LOCATION_INN);
	tlschema("commentary");
	$comsecs['village'] = sprintf_translate("%s Square", $vname);
	if ($session['user']['superuser'] & ~SU_DOESNT_GIVE_GROTTO) {
		// The staff's own section, on the Staff chat page since maintenance task 14 (1.1.2: "Grotto").
		$comsecs['superuser']=translate_inline("Staff chat");
	}
	$comsecs['shade']=translate_inline("Land of the Shades");
	$comsecs['grassyfield']=translate_inline("Grassy Field");
	$comsecs['inn']="$iname";
	$comsecs['motd']=translate_inline("MotD");
	$comsecs['veterans']=translate_inline("Veterans Club");
	$comsecs['hunterlodge']=translate_inline("Hunter's Lodge");
	$comsecs['gardens']=translate_inline("Gardens");
	$comsecs['waiting']=translate_inline("Clan Hall Waiting Area");
	if (getsetting("betaperplayer", 1) == 1 && @file_exists("pavilion.php")) {
		$comsecs['beta']=translate_inline("Pavilion");
	}
	tlschema();
	// All of the ones after this will be translated in the modules.
	$comsecs = modulehook("moderate", $comsecs);
	rawoutput(tlbutton_clear());
	return $comsecs;
}

/**
 * A comment section's name on the moderation pages (maintenance task 20). The game's own sections and each active
 * module's are named by commentarylocs() ($names); a clan hall's key (clan-N) is "Clan hall: " and the clan's name, or
 * says that the clan no longer exists; any other key (a module that is off) shows as it is. Plain text, colour codes
 * taken out of the clan's name: the caller escapes it. 1.1.2 showed a clan hall's key ("clan-3").
 * @param array<string, string> $names
 */
function resurrection_comment_section_name(string $key, array $names): string {
    if (isset($names[$key])) return (string)$names[$key];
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
    unset($query['removecomment'], $query['comment'], $query['refresh'], $query['c'], $query['comscroll']);
    return ['Return to the page', $page . ($query !== [] ? '?' . http_build_query($query) : '')];
}

/** A commentary refusal in the game's frame (Phase 6 task 27): the same status and message, with the way back. */
function resurrection_commentary_refuse(int $status, string $message): never {
    resurrection_refuse_page($status, $message, 'Commentary', $message, resurrection_commentary_way());
}

/**
 * The commentary limit (Maintenance task 4, Jim's decision J3; lib/abuse_limits.php): a player who has posted
 * comment_post_limit comments in the last comment_post_window seconds, every section together, posts no more until the
 * oldest of them leaves the window. The comment is refused with 429 and Retry-After before anything else is done with it
 * (no module hook runs and nothing is stored), in the game's frame with the way back to the page, on the Message of the day
 * as a paper (resurrection_refuse_paper()) and in a host's own window in the window's frame; what the player typed is kept on the refusal, read-only. Moderators
 * (SU_EDIT_COMMENTS) are not limited, and a game master's /game post is the game's own comment (author 0), so it is
 * neither limited nor counted.
 */
function resurrection_commentary_limit(string $comment): void {
    global $session;
    require_once __DIR__ . '/abuse_limits.php';
    $superuser = (int)$session['user']['superuser'];
    if (str_starts_with($comment, '/game') && ($superuser & SU_IS_GAMEMASTER) === SU_IS_GAMEMASTER) return;
    $wait = resurrection_comment_wait((int)$session['user']['acctid'], $superuser);
    if ($wait === 0) return;
    resurrection_limit_retry_after($wait);
    $message = resurrection_comment_limited_message($wait);
    $kept = [['Your comment, not posted:', $comment]];
    $way = resurrection_commentary_way();
    if (resurrection_refusal_framed()) resurrection_refuse_page(429, $message, 'Commentary', $message, $way, $kept);
    // Outside forced navigation the comment came from the Message of the day, or from a window of a host's own.
    (resurrection_paper_address((string)$GLOBALS['REQUEST_URI']) ? 'resurrection_refuse_paper' : 'resurrection_refuse_popup')(429, $message, 'Commentary', $message, $way ?? ['Return to the MoTD', 'motd.php'], $kept);
}

function addcommentary() {
	global $session, $emptypost;
    require_once 'lib/web_security.php';
    require_once 'lib/commentary_security.php';
    if (isset($_GET['removecomment'])) resurrection_commentary_refuse(405, 'Use POST for moderation.');
    if (isset($_POST['removecomment'])) {
        // The request may not come from this session's page (its CSRF check): the expired-action answer, which changes
        // nothing and goes back to the player's own last page (resurrection_refuse_action(), Phase 6 task 22).
        try { resurrection_delete_comment($session, $_SESSION, $_SERVER['REQUEST_METHOD'] ?? '', $_POST); }
        catch (DomainException|InvalidArgumentException $error) { resurrection_refuse_action(403, 'Invalid moderation request.'); }
    }
    if (!isset($_POST['insertcommentary'])) { return; }
    resurrection_require_post();
    if (!$session['loggedin']) resurrection_commentary_refuse(403, 'Sign in to comment.');
    try {
        $section = \Resurrection\Http\Input::string($_POST, 'section');
        $comment = trim(\Resurrection\Http\Input::string($_POST, 'insertcommentary'));
        $counter = \Resurrection\Http\Input::integer($_POST, 'counter');
        if (!isset($_SESSION['commentary_sections'][$section])) { throw new DomainException('Section not available.'); }
        $talkline = $_SESSION['commentary_sections'][$section]['talkline'];
        $schema = $_SESSION['commentary_sections'][$section]['schema'];
    } catch (DomainException|InvalidArgumentException $error) { resurrection_commentary_refuse(400, 'Invalid comment.'); }

	if (array_key_exists('commentcounter',$session) &&
			$session['commentcounter']==$counter) {
		if ($section || $talkline || $comment) {
			$tcom = color_sanitize($comment);
			if ($tcom == "" || $tcom == ":" || $tcom == "::" || $tcom == "/me")
				$emptypost = 1;
			else {
				resurrection_commentary_limit($comment);
				injectcommentary($section, $talkline, $comment, $schema);
			}
		}
	}
}

function injectsystemcomment($section,$comment) {
	//function lets gamemasters put in comments without a user association...be careful, it is not trackable who posted it
	if (strncmp($comment, "/game", 5) !== 0) {
		$comment = "/game" . $comment;
	}
	injectrawcomment($section,0,$comment);
}

function injectrawcomment($section, $author, $comment)
{
    if (!preg_match('/\\A[A-Za-z0-9_-]{1,20}\\z/', $section) || mb_strlen($comment, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Invalid commentary section or length.');
    }
    db_query('INSERT INTO ' . db_prefix('commentary') . ' (postdate,section,author,comment) VALUES (?,?,?,?)', true,
        [date('Y-m-d H:i:s'), $section, (int)$author, $comment]);
	invalidatedatacache("comments-{$section}");
	// invalidate moderation screen also.
	invalidatedatacache("comments-or11");
}

function injectcommentary($section, $talkline, $comment, $schema=false) {
	global $session,$doublepost, $translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	// Make the comment pristine so that we match on it correctly.
	// Already raw input, including literal backslashes.
	tlschema("commentary");
	$doublepost=0;
	$emptypost = 0;
	$colorcount = 0;
	if ($comment !="") {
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

		$args = array('commentline'=>$commentary, 'commenttalk'=>$talkline);
		$args = modulehook("commentary", $args);
		$commentary = $args['commentline'];
		$talkline = $args['commenttalk'];
		tlschema($schema);
		$talkline = translate_inline($talkline);
		tlschema();

		$commentary = preg_replace("'([^[:space:]]{45,45})([^[:space:]])'","\\1 \\2",$commentary);
		// Bind the raw comment below.
		// do an emote if the area has a custom talkline and the user
		// isn't trying to emote already.
		if ($talkline!="says" && substr($commentary,0,1)!=":" &&
				substr($commentary,0,2)!="::" &&
				substr($commentary,0,3)!="/me" &&
				substr($commentary,0,5) != "/game") {
			$commentary = ":`3$talkline, \"`#$commentary`3\"";
		}
		if (substr($commentary,0,5)=="/game" && ($session['user']['superuser']&SU_IS_GAMEMASTER)==SU_IS_GAMEMASTER) {
			//handle game master inserts now, allow double posts
			injectsystemcomment($section,$commentary);
		} else {
			$sql = "SELECT comment,author FROM " . db_prefix("commentary") . " WHERE section=? ORDER BY commentid DESC LIMIT 1";
			$result = db_query($sql, true, [$section]);
			$row = db_fetch_assoc($result);
			db_free_result($result);
			if (!$row || $row['comment']!=$commentary ||
					$row['author']!=$session['user']['acctid']){
				injectrawcomment($section, $session['user']['acctid'],
						$commentary);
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

/** $heading and $hint are resurrection_talk_place()'s (maintenance task 55); a talk without them has neither. */
function viewcommentary($section,$message="Interject your own commentary?",$limit=10,$talkline="says",$schema=false,$heading="",$hint="") {
 	global $session,$REQUEST_URI,$doublepost, $translation_namespace;
	global $emptypost;
    if (!is_string($section) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section)) { throw new InvalidArgumentException('Invalid commentary section.'); }
    if ($section === '__all__' && (empty($session['loggedin']) || !($session['user']['superuser'] & SU_EDIT_COMMENTS))) { throw new DomainException('Comment moderation is not authorized.'); }
    // Maintenance task 21: the overview (__all__) leaves out the clan halls' and the petitions' comments in its query, as
    // it always left them out of its list (each is on its own page), so a page of it lists its full page size and its
    // counts (new comments, the first unseen page) count only what it lists. 1.1.2 counted them and hid them.
    $sectionWhere = $section === '__all__' ? "section NOT LIKE 'clan-%' AND section NOT LIKE 'pet-%'" : 'section=?';
    $sectionParameters = $section === '__all__' ? [] : [$section];
    $limit = max(1, min(100, (int)$limit));

	rawoutput("<a name='$section'></a>");
	// Let's add a hook for modules to block commentary sections
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes"))
		return;
	// The phone tab bar's Talk tab jumps here (Phase 5 task 8).
	rawoutput(resurrection_talk_anchor());
	if ($heading != "") rawoutput("<h2 class='rz-talkplace-head'>" . resurrection_plain_text(translate_inline($heading)) . "</h2>");
	$hint = $hint != "" ? resurrection_plain_text(translate_inline($hint)) : "";

	if ($schema === false)
		$schema=$translation_namespace;
	tlschema("commentary");

	$nobios = array("motd.php"=>true);
	if (!array_key_exists(basename($_SERVER['SCRIPT_NAME']),$nobios)) $nobios[basename($_SERVER['SCRIPT_NAME'])] = false;
	if ($nobios[basename($_SERVER['SCRIPT_NAME'])])
		$linkbios=false;
	else
		$linkbios=true;

	if ($message=="X") $linkbios=true;

	if ($doublepost) output("`\$`bDouble post?`b`0`n");
	if ($emptypost) output("`\$`bWell, they say silence is a virtue.`b`0`n");


	// Needs to be here because scrolling through the commentary pages, entering a bio, then scrolling again forward
	// then re-entering another bio will lead to $com being smaller than 0 and this will lead to an SQL error later on.
	$com=\Resurrection\Http\Input::integer($_GET, 'comscroll');
	if ($com < 0) $com = 0;
	$cc = false;
	if (httpget("comscroll") !==false && (int)($session['lastcom'] ?? -1)==$com+1)
		$cid = (int)$session['lastcommentid'];
	else
		$cid = 0;

	$session['lastcom'] = $com;

	if ($com > 0 || $cid > 0) {
		// Find newly added comments.
		$sql = "SELECT COUNT(commentid) AS newadded FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") . ".acctid = " .
			db_prefix("commentary"). ".author WHERE $sectionWhere AND " .
			"(".db_prefix("accounts").".locked=0 or ".db_prefix('accounts').".locked is null) AND commentid > '$cid'";
		$result = db_query($sql, true, $sectionParameters);
		$row = db_fetch_assoc($result);
		$newadded = $row['newadded'];
	} else {
		$newadded = 0;
	}

	$commentbuffer = array();
	if ($cid == 0) {
		$sql = "SELECT ". db_prefix("commentary") . ".*, " .
			db_prefix("accounts").".name, " .
			db_prefix("accounts").".acctid, " .
			db_prefix("accounts").".clanrank, " .
			db_prefix("accounts").".race, " .
			db_prefix("clans") .  ".clanshort FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") .  ".acctid = " .
			db_prefix("commentary"). ".author LEFT JOIN " .
			db_prefix("clans") . " ON " .
			db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") .
			".clanid WHERE $sectionWhere AND " .
			"( ".db_prefix("accounts") . ".locked=0 OR ".db_prefix("accounts") .".locked is null ) ".
			"ORDER BY commentid DESC LIMIT ?,?";
		// Bound: `comscroll` is a request value. 1.1.2 pasted the page times the page size in; a page past PHP's
		// integer range became a float there and the page failed with a database error. Past the end is empty.
		// One more than the page shows, only to know whether an older page has any (maintenance task 55).
		$offset = $com > intdiv(PHP_INT_MAX, $limit) ? PHP_INT_MAX : $com * $limit;
		$result = db_query($sql, true, [...$sectionParameters, $offset, $limit + 1]);
		while($row = db_fetch_assoc($result)) $commentbuffer[] = $row;
	} else {
		$sql = "SELECT " . db_prefix("commentary") . ".*, " .
			db_prefix("accounts").".name, " .
			db_prefix("accounts").".acctid, " .
			db_prefix("accounts").".clanrank, " .
			db_prefix("accounts").".race, " .
			db_prefix("clans").".clanshort FROM " .
			db_prefix("commentary") . " LEFT JOIN " .
			db_prefix("accounts") . " ON " .
			db_prefix("accounts") . ".acctid = " .
			db_prefix("commentary"). ".author LEFT JOIN " .
			db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" .
			db_prefix("accounts") .
			".clanid WHERE $sectionWhere AND " .
			"( ".db_prefix("accounts") . ".locked=0 OR ".db_prefix("accounts") .".locked is null ) ".
			"AND commentid > '$cid' " .
			"ORDER BY commentid ASC LIMIT $limit";
		$result = db_query($sql, true, $sectionParameters);
		while ($row = db_fetch_assoc($result)) $commentbuffer[] = $row;
		$commentbuffer = array_reverse($commentbuffer);
	}
	// Whether there is an older page: the player came from one, or there was one comment more.
	$hasolder = $cid > 0 || count($commentbuffer) > $limit;
	$commentbuffer = array_slice($commentbuffer, 0, $limit);

	$rowcount = count($commentbuffer);
	if ($rowcount > 0)
		$session['lastcommentid'] = $commentbuffer[0]['commentid'];

	// The chat feed's grant (maintenance task 37): the newest page of a section's list (no comscroll, or 0, and no
	// cid), shown to a signed-in player, lets this session's script ask chatfeed.php for the section's new comments for
	// LOGINTIMEOUT seconds (resurrection_commentary_feed()). The moderation pages (message "X", __all__ among them)
	// record none. The list then names the feed's address, its newest comment and the page's size (below).
	$feed = null;
	if ($com == 0 && $cid == 0 && $message != "X" && $section !== '__all__' && !empty($session['loggedin'])) {
		$_SESSION['commentary_feed'][$section] = time();
		$_SESSION['commentary_feed_scope'][$section] = resurrection_commentary_feed_scope();
		if ($rowcount > 0) $feed = " data-rz-feed='chatfeed.php?section=" . rawurlencode($section) . "' data-rz-feed-after='"
			. (int)$commentbuffer[0]['commentid'] . "' data-rz-feed-limit='" . (int)$limit . "'" . resurrection_comment_ago_words();
	}

	$counttoday=0;
	$sectionkeys = array();
	$rowclass = array();
	for ($i=0; $i < $rowcount; $i++){
		$row = $commentbuffer[$i];
		$commentids[$i] = $row['commentid'];
		if (date("Y-m-d",strtotime($row['postdate']))==date("Y-m-d")){
			if ($row['name']==$session['user']['name']) $counttoday++;
		}
		// The row (resurrection_comment_row(), the chat feed's too since maintenance task 37).
		$item = resurrection_comment_row($row, $linkbios, $message=="X");
		if ($message=="X") $sectionkeys[$i] = (string)$row['section'];
		$op[$i] = $item['html'];
		$rowclass[$i] = $item['class'];
		$link = $item['link'];
		if ($item['ban'] !== null) $rawc[$i] = $item['ban'];
		addnav("",$link);
		$auth[$i] = $row['author'];
		// The Ban link's reason is the comment as plain text, its colour codes taken out (maintenance task 15). The ban
		// form escapes it once where it shows it; 1.1.2 escaped it twice here (HTMLEntities, then htmlentities), so the
		// form showed "&amp;" and "&lt;" in place of & and <.
		if (isset($rawc[$i])) {
			$rawc[$i] = trim(full_sanitize($rawc[$i]));
		}
	}
	$i--;
	$outputcomments=array();
	$sect="x";

	$moderating=false;
	if (($session['user']['superuser'] & SU_EDIT_COMMENTS) && $message=="X")
		$moderating=true;

	$del=translate_inline("Del");
	$scriptname=substr($_SERVER['SCRIPT_NAME'],strrpos($_SERVER['SCRIPT_NAME'],"/")+1);
	$pos=strpos($_SERVER['REQUEST_URI'],"?");
	$return=$scriptname.($pos==false?"":substr($_SERVER['REQUEST_URI'],$pos));
	$one=(strstr($return,"?")==false?"?":"&");

	for (;$i>=0;$i--){
		// The row first, then the moderator's controls at its end (maintenance task 36; 1.1.2 printed them first).
		$out=$op[$i];
		if ($moderating){
			// Each comment's checkbox and its Ban link, a named link, not bracketed text (maintenance task 15; 1.1.2
			// printed "[ x | Ban ]"). A game master's line has no ban reason of its own (1.1.2 read one that was never
			// set): its reason is empty.
			$ban = translate_inline("Ban");
			$reason = rawurlencode($rawc[$i] ?? '');
			if ($session['user']['superuser'] & SU_EDIT_USERS){
				$out.="<span class='rz-comment-mod'><input type='checkbox' name='comment[{$commentids[$i]}]'".resurrection_control_id("comment-{$commentids[$i]}")."> ".resurrection_label_for("comment-{$commentids[$i]}", "Select this comment")."<a class='rz-comment-ban' href='user.php?op=setupban&userid=".$auth[$i]."&reason=".$reason."'>".htmlspecialchars($ban, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</a></span>";
				addnav("","user.php?op=setupban&userid=$auth[$i]&reason=".$reason);
			}else{
				$out.="<span class='rz-comment-mod'><input type='checkbox' name='comment[{$commentids[$i]}]'".resurrection_control_id("comment-{$commentids[$i]}")."> ".resurrection_label_for("comment-{$commentids[$i]}", "Select this comment")."</span>";
			}
			$sect=$sectionkeys[$i] ?? "x";
			if (substr($sect,0,5)!="clan-" || $sect==$section){
				if (substr($sect,0,4)!="pet-"){
					if (!isset($outputcomments[$sect]) ||
							!is_array($outputcomments[$sect]))
						$outputcomments[$sect]=array();
					array_push($outputcomments[$sect],array($rowclass[$i],$out,$commentbuffer[$i]));
				}
			}
		}else{
			if ($session['user']['superuser'] & SU_EDIT_COMMENTS) {
                $action = htmlspecialchars($return, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $out .= '<form action="' . $action . '" method="POST"' . resurrection_presentation('inline-form-dq') . '>' . resurrection_csrf_field()
                    . '<input type="hidden" name="removecomment" value="' . (int)$commentids[$i] . '"><button class="button" type="submit">' . htmlspecialchars($del, ENT_QUOTES, 'UTF-8') . '</button></form>';
                addnav('', $return);
			}
			if (!array_key_exists($sect,$outputcomments) || !is_array($outputcomments[$sect]))
				$outputcomments[$sect]=array();
			array_push($outputcomments[$sect],array($rowclass[$i],$out,$commentbuffer[$i]));
		}
	}

	if ($moderating){
		$scriptname=substr($_SERVER['SCRIPT_NAME'],strrpos($_SERVER['SCRIPT_NAME'],"/")+1);
		addnav("","$scriptname?op=commentdelete&return=".URLEncode($_SERVER['REQUEST_URI']));
		// Maintenance task 16: in sentence case, as the button beside it (1.1.2: "Delete Checked Comments").
		$mod_Del1 = htmlentities(translate_inline("Delete checked comments"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		$mod_Del2 = htmlentities(translate_inline("Delete checked and ban (3 days)"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
		// Maintenance task 20: Delete and ban asks nothing (1.1.2 asked in the browser; tasks 3 and 15 kept the question):
		// deleted comments can be restored for 180 days and the ban lifted. Maintenance task 15's default reason, the same
		// as moderate.php's own when no reason is sent, stays.
		$mod_reason = translate_inline("Reason:");
		$mod_reason_desc = htmlentities(translate_inline(RESURRECTION_QUICK_BAN_REASON), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));

		output_notl("<form action='$scriptname?op=commentdelete&return=".URLEncode($_SERVER['REQUEST_URI'])."' method='POST'>",true);
		rawoutput(resurrection_csrf_field());
		output_notl("<input type='submit' class='button' value=\"$mod_Del1\">",true);
		output_notl("<input type='submit' class='button' name='delnban' value=\"$mod_Del2\">",true);
		output_notl("`n".resurrection_label_for('reason0', "Reason:", true)." <input name='reason0'".resurrection_control_id('reason0')." size='60' value=\"$mod_reason_desc\" data-rz-copy-to='reason'>",true);
	}


	//output the comments
	ksort($outputcomments);
	reset($outputcomments);
	$sections = commentarylocs();
	$needclose = 0;
	// The comments are a list (Phase 5 task 10): one item per comment, its row since maintenance task 36 (the portrait,
	// the head line, the text, a moderator's Del; Jim's decision of 2026-12-19). The moderation screen (moderate.php)
	// uses the same list since task 11: each item keeps its checkbox and Ban link, each section its heading link.
	// 1.1.2's lines one after another, kept for the 1.1.2 skins, went with them (Phase 5 task 15).
	// One item of each list may say where the new ones begin (maintenance task 55; 1.1.2 marked every new comment). It is no
	// comment, so no hook gets it.
	$sincelabel = resurrection_comment_attribute(translate_inline("New since you were here"));

	while (list($sec,$v)=resurrection_array_next($outputcomments)){
		if ($sec!="x") {
			if($needclose) modulehook("}collapse");
			// A clan hall's heading names its clan, escaped (maintenance task 20; 1.1.2 showed "(clan-3)").
			output_notl("`n<hr><a href='moderate.php?area=%s'>`b`^%s`0`b</a>`n",
				$sec, isset($sections[$sec]) ? $sections[$sec] : (str_starts_with((string)$sec, 'clan-')
					? htmlspecialchars(resurrection_comment_section_name((string)$sec, $sections), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : "($sec)"), true);
			addnav("", "moderate.php?area=$sec");
			modulehook("collapse{",array("name"=>"com-".$sec));
			$needclose = 1;
		} else {
			modulehook("collapse{",array("name"=>"com-".$section));
			$needclose = 1;
		}
		reset($v);
		if (count($v)) {
			// A color the lines before left open ends before the list, so no span holds it.
			output_notl("`0");
			rawoutput("<ul class='rz-comments'" . ($sec == "x" && $feed !== null ? $feed : "") . ">");
		}
		$since = resurrection_comment_since(array_column($v, 2));
		while (list($key,$item)=resurrection_array_next($v)){
			list($class, $val) = $item;
			if ($key === $since) rawoutput("<li class='rz-comment-since'><span>" . $sincelabel . "</span></li>");
			$args = array('commentline'=>$val);
			$args = modulehook("viewcommentary", $args);
			$val = $args['commentline'];
			// The item ends the line, so its closing line break goes; an open color ends with the item.
			rawoutput("<li class='$class'>");
			output_notl(resurrection_comment_item($val), true);
			rawoutput("</li>");
		}
		if (count($v)) rawoutput("</ul>");
	}

	if ($moderating && $needclose) {
		modulehook("}collapse");
		$needclose = 0;
	}

	if ($moderating){
		output_notl("`n");
		rawoutput("<input type='submit' class='button' value=\"$mod_Del1\">");
		rawoutput("<input type='submit' class='button' name='delnban' value=\"$mod_Del2\">");
		output_notl("`n");
		resurrection_label_open('reason');
		output_notl("%s", $mod_reason);
		resurrection_label_close();
		rawoutput("<input name='reason' size='60' id='reason' value=\"$mod_reason_desc\">");
		rawoutput("</form>");
		output_notl("`n");
	}

	if ($session['user']['loggedin']) {
		$args = modulehook("insertcomment", array("section"=>$section));
		if (array_key_exists("mute",$args) && $args['mute'] &&
				!($session['user']['superuser'] & SU_EDIT_COMMENTS)) {
			output_notl("%s", $args['mutemsg']);
		} elseif ($counttoday<($limit/2) ||
				($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO)
				|| !getsetting('postinglimit',1)){
			if ($message!="X"){
				// The message labels the comment input talkform() prints next (Phase 5 task 9); the color is closed
				// first, so the label never straddles a color span.
				resurrection_talk_label((string)$message, true);
				if (talkform($section,$talkline,$limit,$schema) !== false && $hint !== "") rawoutput("<p class='rz-hint'>" . $hint . "</p>");
			}
		}else{
			resurrection_talk_label((string)$message, false);
			output_notl("`@");
			output("Sorry, you've exhausted your posts in this section for now.`0`n");
		}
	}

	$jump = false;
	if (!isset($session['user']['prefs']['nojump']) || $session['user']['prefs']['nojump'] == false) {
		$jump = true;
	}

	$older = translate_inline("Older");
	$ref = translate_inline("Refresh");
	$newer = translate_inline("Newer");
	// The pager is a row of 44px secondary buttons (Phase 5 task 10): Older, Refresh and Newer since maintenance task 36
	// (Jim's decision of 2026-12-19), 1.1.2's Previous, Refresh and Next links with their keys and targets;
	// resurrection_comment_pager() collects them. First Unseen and Last Page went with the five-button row. Older and Newer
	// are there only when they lead to a page (maintenance task 55).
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
	$pager[] = array($ref, $last, true);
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
	rawoutput(resurrection_comment_pager($pager));
	if (!$cc) db_free_result($result);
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
 * A row's text as its list item prints it, after the viewcommentary hook (maintenance task 37, from viewcommentary()):
 * the line's closing line break taken off and an open colour closed. The page prints it through output_notl(), the
 * chat feed through the same appoencode() pass.
 */
function resurrection_comment_item(mixed $line): string {
	return preg_replace('/`n\s*\z/', '', (string)$line)."`0";
}

/**
 * What a chat feed grant is bound to besides its time (maintenance task 37): the player's clan, clan rank and staff
 * flags when the page showed the list. A section's comments are only as private as the page that shows them, and
 * those decide which pages a player sees, so a grant ends when any of them changes.
 */
function resurrection_commentary_feed_scope(): string {
	global $session;
	return (int)($session['user']['clanid'] ?? 0) . ':' . (int)($session['user']['clanrank'] ?? 0) . ':' . (int)($session['user']['superuser'] ?? 0);
}

/** The most rows one chat feed answer holds (maintenance task 37); "more" says there are others. */
const RESURRECTION_COMMENTARY_FEED_ROWS = 25;

/** Seconds between two answers of the chat feed for one section and session (maintenance task 37). */
const RESURRECTION_COMMENTARY_FEED_INTERVAL = 10;

/**
 * The chat feed (maintenance task 37, Jim's decision of 2026-12-19; chatfeed.php, assets/ui/behaviors.js): a
 * section's comments newer than $query['after'], for the script on the page that showed the section's list. It reads
 * and writes nothing in the account and nothing in the database: chatfeed.php runs without the page hit
 * (RESURRECTION_FEED_HIT in common.php), without saveuser() and outside forced navigation. Its session state is the
 * grant viewcommentary() recorded and the time of its last answer.
 *
 * 405 for any method but GET; 400 for a section viewcommentary() would refuse or an after that is not a whole number
 * of at least 0; 403 for __all__, a section with no grant in the last LOGINTIMEOUT seconds or one whose grant was for
 * another clan, clan rank or staff flags, and a section the blockcommentarea hook blocks; 429 with Retry-After within
 * RESURRECTION_COMMENTARY_FEED_INTERVAL seconds of the section's last answer, which changes nothing; else 200 with
 * {"rows": [{"id", "class", "html"}], "more", "now"}: at most RESURRECTION_COMMENTARY_FEED_ROWS rows, oldest first, from
 * accounts that are not locked, each the page's row (resurrection_comment_row()) with the name unlinked and no
 * moderator controls, through the viewcommentary hook and appoencode() as the page prints it; and the server's time, by
 * which the script keeps the list's times right (maintenance task 55).
 *
 * @param array<mixed> $query the request's query ($_GET)
 * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
 */
function resurrection_commentary_feed(string $method, array $query): array {
	global $session, $nestedtags;
	$headers = array('Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store');
	$refuse = static fn (int $status, string $error, array $more = array()): array
		=> array('status' => $status, 'headers' => $headers + $more, 'body' => array('error' => $error));
	if ($method !== 'GET') return $refuse(405, 'Use GET.', array('Allow' => 'GET'));
	$section = $query['section'] ?? null;
	$after = $query['after'] ?? null;
	if (!is_string($section) || !preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $section)
			|| !is_string($after) || !preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/', $after) || (string)(int)$after !== $after) {
		return $refuse(400, 'Invalid request.');
	}
	if (empty($session['loggedin']) || $section === '__all__') return $refuse(403, 'Not available.');
	$now = time();
	$granted = $_SESSION['commentary_feed'][$section] ?? null;
	if (!is_int($granted) || $granted > $now || $now - $granted > (int)getsetting('LOGINTIMEOUT', 900)
			|| ($_SESSION['commentary_feed_scope'][$section] ?? null) !== resurrection_commentary_feed_scope()) {
		return $refuse(403, 'Not available.');
	}
	$args = modulehook("blockcommentarea", array("section"=>$section));
	if (isset($args['block']) && ($args['block'] == "yes")) return $refuse(403, 'Not available.');
	$last = $_SESSION['commentary_feed_answered'][$section] ?? null;
	if (is_int($last) && $last <= $now && $now - $last < RESURRECTION_COMMENTARY_FEED_INTERVAL) {
		return $refuse(429, 'Too soon.', array('Retry-After' => (string)(RESURRECTION_COMMENTARY_FEED_INTERVAL - ($now - $last))));
	}
	$_SESSION['commentary_feed_answered'][$section] = $now;

	$sql = "SELECT " . db_prefix("commentary") . ".*, " .
		db_prefix("accounts").".name, " .
		db_prefix("accounts").".acctid, " .
		db_prefix("accounts").".clanrank, " .
		db_prefix("accounts").".race, " .
		db_prefix("clans") .  ".clanshort FROM " .
		db_prefix("commentary") . " LEFT JOIN " .
		db_prefix("accounts") . " ON " .
		db_prefix("accounts") .  ".acctid = " .
		db_prefix("commentary"). ".author LEFT JOIN " .
		db_prefix("clans") . " ON " .
		db_prefix("clans") . ".clanid=" .
		db_prefix("accounts") .
		".clanid WHERE section=? AND " .
		"( ".db_prefix("accounts") . ".locked=0 OR ".db_prefix("accounts") .".locked is null ) ".
		"AND commentid > ? ORDER BY commentid ASC LIMIT ?";
	$result = db_query($sql, true, [$section, (int)$after, RESURRECTION_COMMENTARY_FEED_ROWS + 1]);
	$found = array();
	while ($row = db_fetch_assoc($result)) $found[] = $row;
	db_free_result($result);
	$more = count($found) > RESURRECTION_COMMENTARY_FEED_ROWS;
	$found = array_slice($found, 0, RESURRECTION_COMMENTARY_FEED_ROWS);

	tlschema("commentary");
	$rows = array();
	foreach ($found as $row) {
		$item = resurrection_comment_row($row, false, false);
		$args = modulehook("viewcommentary", array('commentline'=>$item['html']));
		// Each item starts with no colour open, as each of the page's items does.
		$saved = $nestedtags;
		$nestedtags = array();
		$html = appoencode(resurrection_comment_item($args['commentline']), true);
		$nestedtags = $saved;
		$rows[] = array('id' => (int)$row['commentid'], 'class' => $item['class'], 'html' => $html);
	}
	tlschema();
	return array('status' => 200, 'headers' => $headers, 'body' => array('rows' => $rows, 'more' => $more, 'now' => $now));
}

/**
 * The commentary's pager (Phase 5 task 10): Older, Refresh and Newer since maintenance task 36 (1.1.2's Previous,
 * Refresh and Next; First Unseen and Last Page went) as a row of 44px secondary buttons, each the link 1.1.2 printed. Only
 * a page that exists has one (maintenance task 55; until then the others stood there marked unavailable). Refresh, the
 * item with a third part that is true, is marked for the chat feed's script (assets/ui/behaviors.js), which offers it.
 *
 * @param list<array{0: string, 1: string, 2?: bool}> $items label (already translated, HTML) and link
 */
function resurrection_comment_pager($items){
	$out = "<nav class='rz-pager' aria-label=\"".htmlspecialchars(translate_inline("Comment pages"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."\">";
	foreach ($items as $item) $out .= "<a class='button' href=\"{$item[1]}\"" . (empty($item[2]) ? "" : " data-rz-refresh") . ">{$item[0]}</a>";
	return $out."</nav>";
}

function talkform($section,$talkline,$limit=10,$schema=false){
	require_once("lib/forms.php");
	global $REQUEST_URI,$session,$translation_namespace;
	if ($schema===false) $schema=$translation_namespace;
	tlschema("commentary");

	$jump = false;
	if (isset($session['user']['prefs']['nojump']) && $session['user']['prefs']['nojump'] == true) {
		$jump = true;
	}

	$counttoday=0;
	if (substr($section,0,5)!="clan-"){
		$sql = "SELECT author FROM " . db_prefix("commentary") . " WHERE section=? AND postdate>? ORDER BY commentid DESC LIMIT " . max(1, min(100, (int)$limit)) . "";
		$result = db_query($sql, true, [$section, date("Y-m-d 00:00:00")]);
		while ($row=db_fetch_assoc($result)){
			if ($row['author']==$session['user']['acctid']) $counttoday++;
		}
		if (round($limit/2,0)-$counttoday <= 0 && getsetting('postinglimit',1)){
			if ($session['user']['superuser']&~SU_DOESNT_GIVE_GROTTO){
				output("`n`)(You'd be out of posts if you weren't a superuser or moderator.)`n");
			}else{
				output("`n`)(You are out of posts for the time being.  Once some of your existing posts have moved out of the comment area, you'll be allowed to post again.)`n");
				return false;
			}
		}
	}
	if (translate_inline($talkline,$schema)!="says")
		$tll = strlen(translate_inline($talkline,$schema))+11;
		else $tll=0;
	$req = comscroll_sanitize($REQUEST_URI)."&comment=1";
	$req = str_replace("?&","?",$req);
	if (!strpos($req,"?")) $req = str_replace("&","?",$req);
	if ($jump) {
		$req .= "#$section";
	}
	addnav("",$req);
	// The form is laid out as its label, then the input and Send in a row that wraps, the characters left under them
	// (Phase 5 task 10; Send since maintenance task 36, 1.1.2's Add).
	output_notl("<form action=\"$req\" method='POST' autocomplete='false' class='rz-talkform'>",true);
    rawoutput(resurrection_csrf_field());
    $_SESSION['commentary_sections'][$section] = ['talkline' => $talkline, 'schema' => $schema];
	previewfield("insertcommentary", $session['user']['name'], $talkline, true, array("size"=>"40", "maxlength"=>200-$tll));
	// A clan's custom say line is player text; the hidden field is informational (the session holds the talk line).
	rawoutput("<input type='hidden' name='talkline' value='".htmlspecialchars((string)$talkline, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."'>");
	rawoutput("<input type='hidden' name='schema' value='$schema'>");
	rawoutput("<input type='hidden' name='counter' value='{$session['counter']}'>");
	$session['commentcounter'] = $session['counter'];
	if ($section=="X"){
		$vname = getsetting("villagename", LOCATION_FIELDS);
		$iname = getsetting("innname", LOCATION_INN);
		$sections = commentarylocs();
		reset ($sections);
		rawoutput(resurrection_label_for('commentary-section', "Section:", true));
		output_notl("<select name='section'".resurrection_control_id('commentary-section').">",true);
		while (list($key,$val)=resurrection_array_next($sections)){
            $_SESSION['commentary_sections'][$key] = ['talkline' => $talkline, 'schema' => $schema];
			output_notl("<option value='$key'>$val</option>",true);
		}
		output_notl("</select>",true);
	}else{
		output_notl("<input type='hidden' name='section' value='$section'>",true);
	}
	$send = htmlentities(translate_inline("Send"), ENT_QUOTES, getsetting("charset", "ISO-8859-1"));
	output_notl("<input type='submit' class='".resurrection_button_class(true)."' value='$send'>`n",true);
	if (round($limit/2,0)-$counttoday < 3 && getsetting('postinglimit',1)){
		output("`)(You have %s posts left today)`n`0",(round($limit/2,0)-$counttoday));
	}
	rawoutput("<div id='previewtext'></div></form>");
	tlschema();
}
?>
