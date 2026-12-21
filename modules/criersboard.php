<?php
// The Crier's Board, a module for Legend of the Green Dragon: Resurrection.
// Copyright (c) 2026 Jim Lunsford.
// A Phoenix 2:33 LLC Project.
//
// You may use, change and share this module under either of these licenses, as you choose:
// - the GNU Affero General Public License, version 3 or (at your option) any later version, with the additional permission below; or
// - Creative Commons Attribution-NonCommercial-ShareAlike 2.0, the license of Legend of the Green Dragon 1.1.2.
//
// Additional permission under GNU AGPL version 3 section 7: If you modify this module, or any covered work, by combining it with Legend of the Green Dragon 1.1.2 or a work based on it, such as Legend of the Green Dragon: Resurrection (or a modified version of either), containing parts covered by the terms of Creative Commons Attribution-NonCommercial-ShareAlike 2.0, Jim Lunsford grants you additional permission to convey the resulting work and to run it so that users interact with it over a network.
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready

/*
Resurrection (maintenance task 39, docs/history/maintenance/MAINT39-20261221.md): a notice board at the edge of every
village's square, kept by Barnaby Wick, the town crier. A player at the module's level, or with a dragon kill, pins
short notices (280 characters) and replies to them, one level deep; every player reads them on the board and on the
bio page. It is bundled, installed and off: a host turns it on in Modules.

Built from Bonumark Stream (https://bonumark.org/), Jim Lunsford's microblog: its posts, its comments (here the
replies), its comment limit, its paging and its text length were read at Bonumark Stream 0.8.11 (commit 3e97e35) and
rewritten here. Each rewritten piece names its source file. Nothing is shared at run time, and nothing else of Bonumark
Stream ships.

Storage is one table of its own, criersboard: each notice and each reply a row (noticeid, author, parent: 0 for a
notice or the notice a reply is on, notice: the text, postdate). No preferences.
*/

require_once("lib/http.php");
require_once("lib/villagenav.php");

/** The longest notice or reply, in characters as typed, colour codes included, as the chat counts them. */
const CRIERSBOARD_LENGTH = 280;
/** The most replies a notice holds; the next is refused. */
const CRIERSBOARD_REPLIES = 50;
/** Notices to a page on the board and on a player's page; on the bio page. */
const CRIERSBOARD_PAGE = 25;
const CRIERSBOARD_BIO = 10;

function criersboard_getmoduleinfo(){
	$info = array(
		"name"=>"The Crier's Board",
		"author"=>"Jim Lunsford",
		"version"=>"1.0",
		"category"=>"Village",
		"description"=>"A notice board in every village, kept by Barnaby Wick, the town crier: short notices and replies, on the board and on the bio page. Built from Bonumark Stream.",
		"settings"=>array(
			"The Crier's Board Settings,title",
			"postlevel"=>"Level from which a player may pin notices and replies (a player with a dragon kill always may),int,1,15|5",
			"postlimit"=>"Notices and replies one player can pin in the time below,int,1,100|5",
			"postwindow"=>"Seconds the limit counts back,int,60,86400|600",
		),
	);
	return $info;
}

/**
 * The board's table: notices and replies in one, an author's acctid, the notice a reply is on (0 for a notice), the text
 * (280 characters in utf8mb4) and the post date, with an index for each of the queries: Recent and a notice's replies
 * (parent, postdate), the limit's count and a deletion (author, postdate), and a player's notices (author, parent,
 * postdate).
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/migrations/0001_initial_schema.php's comments table (id, user_id,
 * parent_id, body, created_at), as _bonumark_stream/app/comments.php reads and writes it; its post, status and hash
 * columns are left out.
 *
 * @return array<string, array<string, string>>
 */
function criersboard_descriptor(): array {
	return array(
		'noticeid' => array('name' => 'noticeid', 'type' => 'int(11) unsigned', 'extra' => 'auto_increment'),
		'author' => array('name' => 'author', 'type' => 'int(11) unsigned', 'default' => '0'),
		'parent' => array('name' => 'parent', 'type' => 'int(11) unsigned', 'default' => '0'),
		'notice' => array('name' => 'notice', 'type' => 'varchar(280)', 'default' => ''),
		'postdate' => array('name' => 'postdate', 'type' => 'datetime'),
		'key-PRIMARY' => array('name' => 'PRIMARY', 'type' => 'primary key', 'unique' => '1', 'columns' => 'noticeid'),
		'key-recent' => array('name' => 'recent', 'type' => 'key', 'columns' => 'parent,postdate'),
		'key-author' => array('name' => 'author', 'type' => 'key', 'columns' => 'author,postdate'),
		'key-notices' => array('name' => 'notices', 'type' => 'key', 'columns' => 'author,parent,postdate'),
	);
}

/**
 * Makes the board's table where it is missing (from the descriptor, table_create_from_descriptor(), printing nothing,
 * as dag makes its table: the install command has no page to print on), or brings one that is there to the descriptor
 * (synctable()): a table that already matches changes nothing, so no table change runs and nothing commits early
 * (docs/MODULE-AUTHOR-GUIDE.md, section 7). upgrades/0014-criersboard.php calls it before the step's transaction.
 */
function criersboard_tables(): void {
	require_once 'lib/tabledescriptor.php';
	$table = db_prefix('criersboard');
	if (!db_table_exists($table)) {
		db_query(table_create_from_descriptor($table, criersboard_descriptor()));
		return;
	}
	synctable($table, criersboard_descriptor(), true);
}

function criersboard_install(){
	module_addhook("village");
	module_addhook("bioend");
	module_addhook("delete_character");
	module_addhook("newday-runonce");
	module_addhook("scene");
	criersboard_tables();
	return true;
}

function criersboard_uninstall(){
	// Every uninstall removes the module's settings; its own step drops its table, every notice and reply with it.
	db_query('DROP TABLE IF EXISTS ' . db_prefix('criersboard'));
	return true;
}

function criersboard_dohook($hookname, $args){
	global $session;
	switch($hookname){
	case "village":
		// Every village's Info section, the capital's and each of Multiple Cities' alike.
		tlschema($args['schemas']['infonav']);
		addnav($args['infonav']);
		tlschema();
		addnav("V?The Crier's Board","runmodule.php?module=criersboard");
		break;
	case "scene":
		// The board stands at the edge of the square: the village's scene, named for the village the player is in.
		if (($args['script'] ?? '') === 'runmodule.php' && ($_GET['module'] ?? '') === 'criersboard') {
			$args['scene'] = 'village';
			$place = trim(full_sanitize((string)($session['user']['location'] ?? '')));
			if ($place !== '') $args['alt'] = $place;
		}
		break;
	case "bioend":
		// Only a signed-in player sees a bio page (bio.php); the board's foot is theirs too. A failure to read leaves
		// the bio page whole: it is logged (its class, file and line, no player value).
		if (empty($session['user']['loggedin'])) break;
		try {
			criersboard_bio((int)($args['acctid'] ?? 0), (string)($args['name'] ?? ''));
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
		}
		break;
	case "delete_character":
		// Inside the deletion's own transaction (lib/charcleanup.php): it commits or rolls back with the account.
		criersboard_delete_author((int)($args['acctid'] ?? 0));
		break;
	case "newday-runonce":
		// Once a game day (daily maintenance): the rows of a character deleted while the board was off go now.
		criersboard_sweep();
		break;
	}
	return $args;
}

// ---------------------------------------------------------------------------------------------------------------------
// Settings, the level and the limit.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The board's settings as declared, each checked against its declaration (resurrection_settings_rules()), read with
 * locks inside a change. A stored value the declaration refuses closes the board: DomainException.
 *
 * @return array{postlevel:int,postlimit:int,postwindow:int}
 */
function criersboard_settings(bool $lock = false): array {
	require_once 'lib/typed_editor.php';
	$schema = \Resurrection\Http\SettingDescriptor::declare(criersboard_getmoduleinfo()['settings']);
	$values = resurrection_settings_values('criersboard', $lock);
	try {
		resurrection_settings_rules('criersboard', $schema, $values);
	} catch (InvalidArgumentException $error) {
		throw new DomainException('Invalid board settings.', 0, $error);
	}
	$value = static fn (string $key): int => (int)($values[$key] ?? $schema[$key]['default']);
	return array('postlevel'=>$value('postlevel'), 'postlimit'=>$value('postlimit'), 'postwindow'=>$value('postwindow'));
}

/** Whether a player may pin notices and replies: at the board's level, or with a dragon kill. */
function criersboard_may_post(array $player, int $postlevel): bool {
	return (int)($player['level'] ?? 0) >= $postlevel || (int)($player['dragonkills'] ?? 0) > 0;
}

/**
 * The seconds an account must wait before its next notice or reply (0: it may pin now): the notices and replies it
 * pinned in the last postwindow seconds, together, against postlimit, by the game's own limit (lib/abuse_limits.php).
 * A moderator (SU_EDIT_COMMENTS) never waits, as resurrection_comment_wait() exempts them.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_comment_rate_limits() and
 * bms_comment_throttle_reserve(): at most 5 in 600 seconds per account, every one saved counted, the moderator not
 * limited. Here the numbers are the module's settings, the count is of the board's own rows, and the wait is the
 * game's.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_wait(int $acctid, int $superuser, array $settings, ?int $now = null): int {
	require_once 'lib/abuse_limits.php';
	if (($superuser & SU_EDIT_COMMENTS) !== 0 || $acctid < 1) return 0;
	$now ??= time();
	$rows = db_query('SELECT postdate FROM ' . db_prefix('criersboard') . ' WHERE author=? AND postdate>? ORDER BY postdate', true,
		array($acctid, date('Y-m-d H:i:s', $now - $settings['postwindow'])));
	return resurrection_limit_wait(array_map(static fn (array $row): int => (int)strtotime((string)$row['postdate']), $rows),
		$settings['postlimit'], $settings['postwindow'], $now);
}

/**
 * The limit's refusal: what was not pinned, the limit, how long to wait and that nothing was changed, as the chat's
 * (resurrection_comment_limited_message()).
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_limited_message(string $what, int $wait, array $settings): string {
	require_once 'lib/abuse_limits.php';
	return 'Your ' . $what . ' was not pinned: you can pin ' . resurrection_limit_count($settings['postlimit'], 'notice or reply', 'notices and replies')
		. ' in ' . resurrection_limit_duration($settings['postwindow']) . '. Try again in ' . resurrection_limit_duration($wait) . '. Nothing was changed.';
}

// ---------------------------------------------------------------------------------------------------------------------
// What a notice holds.
// ---------------------------------------------------------------------------------------------------------------------

/** A refusal the player is told, with its status: 400, 403, 404 or 409. */
function criersboard_refusal(int $status, string $message): DomainException {
	return new DomainException($message, $status);
}

/**
 * A notice or reply as it is stored, from what the player typed: at most 280 characters as typed, colour codes
 * included, counted as the chat counts them (mb_strlen(), as injectrawcomment() does); one that is only colour codes is
 * empty, as addcommentary() reads it. Then the chat's own treatment (injectcommentary()): line breaks (`n) out, the
 * word filter (soap(), which reads the soap setting), and the colour codes past maxcolors taken out. comment_sanitize()
 * runs where the row is shown (resurrection_comment_row()), as the chat's. A link is never made of it: every part of the
 * row is escaped text.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_create_comment() (the text trimmed, an empty one
 * refused, a long one refused), counted as _bonumark_stream/app/functions-text.php's bms_text_length() counts.
 */
function criersboard_clean(string $what, string $raw): string {
	require_once 'lib/sanitize.php';
	require_once 'lib/censor.php';
	if (!mb_check_encoding($raw, 'UTF-8')) throw criersboard_refusal(400, "Your $what was not pinned: it is not valid text. Nothing was changed.");
	$raw = trim($raw);
	if (preg_match('/[\x00-\x1f\x7f]/', $raw) === 1) throw criersboard_refusal(400, "Your $what was not pinned: it cannot hold line breaks or control characters. Nothing was changed.");
	$tcom = color_sanitize($raw);
	if (trim($tcom) === '') throw criersboard_refusal(400, "Your $what was not pinned: it is empty. Nothing was changed.");
	if (mb_strlen($raw, 'UTF-8') > CRIERSBOARD_LENGTH) {
		throw criersboard_refusal(400, sprintf("Your %s was not pinned: it is longer than %s characters. Nothing was changed.", $what, CRIERSBOARD_LENGTH));
	}
	// The chat's treatment, as injectcommentary() applies it (lib/commentary.php).
	$text = str_replace("`n", "", soap($raw));
	$colorcount = 0;
	$y = strlen($text);
	for ($x = 0; $x < $y; $x++) {
		if (substr($text, $x, 1) == "`") {
			$colorcount++;
			if ($colorcount >= getsetting("maxcolors", 10)) {
				$text = substr($text, 0, $x) . color_sanitize(substr($text, $x));
				$x = $y;
			}
			$x++;
		}
	}
	// What is left once the chat's `n is out: empty, as the chat refuses an empty comment.
	if (trim(color_sanitize($text)) === '') throw criersboard_refusal(400, "Your $what was not pinned: it is empty. Nothing was changed.");
	if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > CRIERSBOARD_LENGTH) {
		throw criersboard_refusal(400, "Your $what was not pinned: it cannot be read. Nothing was changed.");
	}
	return $text;
}

// ---------------------------------------------------------------------------------------------------------------------
// Changes: pin and delete, each in one transaction.
// ---------------------------------------------------------------------------------------------------------------------

/** Runs $work in one transaction: it commits whole or not at all. */
function criersboard_transaction(callable $work): mixed {
	$connection = $GLOBALS['dbinfo']['connection'];
	if ($connection->inTransaction()) throw new LogicException('Nested board change.');
	$connection->beginTransaction();
	try {
		$result = $work();
		$connection->commit();
		return $result;
	} finally {
		if ($connection->inTransaction()) $connection->rollBack();
	}
}

/** Locks the module's row inside a change: a board that is off, or whose settings cannot be read, is closed. */
function criersboard_lock(): array {
	$active = db_query('SELECT active FROM ' . db_prefix('modules') . ' WHERE modulename=? FOR UPDATE', true, array('criersboard'));
	if (count($active) !== 1 || (int)$active[0]['active'] !== 1) throw new DomainException('The board is closed.');
	return criersboard_settings(true);
}

/**
 * Pins a notice ($parent 0) or a reply (on notice $parent) for the signed-in player, in one transaction with the module's
 * row, its settings and the player's account locked, so two posts from one account are counted one after the other.
 * Refused, changing nothing: below the level (403), over the limit ("limited", with the wait), a reply to a notice that
 * is not there (404), to a reply (409) or to a notice with 50 replies (409). Returns ['result' => 'pinned', 'id'] or
 * ['result' => 'limited', 'wait'].
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_create_comment() (the account allowed, the post
 * there, the limit checked, the row inserted) and bms_find_published_post_for_comment() and
 * _bonumark_stream/app/interactions.php's bms_stream_post_record_by_slug() (a comment goes only on a post that is
 * there and is a Stream Post: here only on a notice).
 *
 * @return array{result: string, id?: int, wait?: int}
 */
function criersboard_pin(int $parent, string $text): array {
	return criersboard_transaction(function () use ($parent, $text): array {
		global $session;
		$id = (int)$session['user']['acctid'];
		$what = $parent === 0 ? 'notice' : 'reply';
		$settings = criersboard_lock();
		if (count(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE acctid=? FOR UPDATE', true, array($id))) !== 1) {
			throw new DomainException('Player no longer exists.');
		}
		if (!criersboard_may_post($session['user'], $settings['postlevel'])) {
			throw criersboard_refusal(403, sprintf("Your %s was not pinned: you can pin a notice or a reply from level %s, or with a dragon kill. Nothing was changed.", $what, $settings['postlevel']));
		}
		if ($parent !== 0) {
			$target = db_query('SELECT n.noticeid,n.parent FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.noticeid=? AND a.locked=0 FOR UPDATE', true, array($parent));
			if (count($target) !== 1) throw criersboard_refusal(404, "Your reply was not pinned: that notice is not on the board. Nothing was changed.");
			if ((int)$target[0]['parent'] !== 0) throw criersboard_refusal(409, "Your reply was not pinned: you can reply to a notice, not to a reply. Nothing was changed.");
			$replies = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' WHERE parent=?', true, array($parent))[0]['n'];
			if ($replies >= CRIERSBOARD_REPLIES) {
				throw criersboard_refusal(409, sprintf("Your reply was not pinned: that notice already has %s replies, the most it can hold. Nothing was changed.", CRIERSBOARD_REPLIES));
			}
		}
		$wait = criersboard_wait($id, (int)$session['user']['superuser'], $settings);
		if ($wait > 0) return array('result'=>'limited', 'wait'=>$wait);
		db_query('INSERT INTO ' . db_prefix('criersboard') . ' (author,parent,notice,postdate) VALUES (?,?,?,?)', true,
			array($id, $parent, $text, date('Y-m-d H:i:s')));
		return array('result'=>'pinned', 'id'=>(int)db_insert_id());
	});
}

/**
 * Deletes one of the signed-in player's own notices, with its replies, or one of their replies, in one transaction.
 * Refused, changing nothing: one that is not there (404) and someone else's (403). Returns 'notice' or 'reply'.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_delete_comment_permanently() (deleted by its id,
 * refused when nothing matched), and _bonumark_stream/app/database-posts.php, bms_delete_post_metadata_by_id() (a post
 * deleted with what hangs on it: here a notice's replies).
 */
function criersboard_delete(int $noticeid): string {
	return criersboard_transaction(function () use ($noticeid): string {
		global $session;
		criersboard_lock();
		$rows = db_query('SELECT author,parent FROM ' . db_prefix('criersboard') . ' WHERE noticeid=? FOR UPDATE', true, array($noticeid));
		if (count($rows) !== 1) throw criersboard_refusal(404, "That was not deleted: it is not on the board. Nothing was changed.");
		if ((int)$rows[0]['author'] !== (int)$session['user']['acctid']) throw criersboard_refusal(403, "That was not deleted: it is not yours. Nothing was changed.");
		$notice = (int)$rows[0]['parent'] === 0;
		if ($notice) db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE parent=?', true, array($noticeid));
		db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE noticeid=?', true, array($noticeid));
		return $notice ? 'notice' : 'reply';
	});
}

/**
 * A deleted character's board (the delete_character hook, inside the deletion's transaction): their notices with every
 * reply on them, and their replies on others' notices.
 */
function criersboard_delete_author(int $acctid): void {
	if ($acctid < 1) return;
	db_query('DELETE r FROM ' . db_prefix('criersboard') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.parent WHERE n.author=? AND n.parent=0', true, array($acctid));
	db_query('DELETE FROM ' . db_prefix('criersboard') . ' WHERE author=?', true, array($acctid));
}

/**
 * Once a game day (the newday-runonce hook, from daily maintenance): every row whose author has no account goes, and a
 * notice's replies with it, whoever wrote them. A character deleted while the board was off left their rows, since the
 * delete_character hook runs only while it is on; the pages never show them (each query joins accounts), and they are
 * gone the first game day after the board is turned on again (Jim's decision: a deleted character's board goes with
 * them). A locked account's rows stay. One DELETE per kind, in one transaction: daily maintenance's own for the hook
 * (resurrection_invoke_module_hook(), which records the day in the same transaction), else the board's.
 */
function criersboard_sweep(): void {
	$work = static function (): void {
		// The replies on a notice whose author has no account.
		db_query('DELETE r FROM ' . db_prefix('criersboard') . ' AS r JOIN ' . db_prefix('criersboard') . ' AS n ON n.noticeid=r.parent LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.parent=? AND a.acctid IS NULL', true, array(0));
		// The notices and replies whose author has no account.
		db_query('DELETE n FROM ' . db_prefix('criersboard') . ' AS n LEFT JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE a.acctid IS NULL', true);
	};
	if ($GLOBALS['dbinfo']['connection']->inTransaction()) {
		$work();
	} else {
		criersboard_transaction($work);
	}
}

// ---------------------------------------------------------------------------------------------------------------------
// Reading: the notices, paged, and their replies.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The columns a row of the chat's needs (resurrection_comment_row()), read from the board (n), its author's account (a)
 * and their clan (c): the text as comment, the author's name, clan and race.
 */
const CRIERSBOARD_COLUMNS = 'n.noticeid,n.author,n.parent,n.notice AS comment,n.postdate,a.acctid,a.name,a.clanrank,a.race,c.clanshort';

/**
 * One page of notices, newest first, every player's or one author's: the page asked for, or the last when it is past
 * the end. Notices of a locked account, or of one no longer there, are not shown, as the chat feed shows none.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/stream-order.php, bms_stream_query_paged() (the total, the page,
 * the pages; a page past the last shows the last), _bonumark_stream/app/functions-stream.php, bms_sort_stream_posts()
 * (newest first) and bms_stream_posts_per_page() (a page size of 1 to 100).
 *
 * @return array{total:int,page:int,pages:int,rows:list<array<string, mixed>>}
 */
function criersboard_notices(?int $author, int $page, int $size): array {
	$size = max(1, min(100, $size));
	if ($author === null) {
		$total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.parent=0 AND a.locked=0')[0]['n'];
	} else {
		$total = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author WHERE n.parent=0 AND a.locked=0 AND n.author=?', true, array($author))[0]['n'];
	}
	$pages = max(1, (int)ceil($total / $size));
	$page = max(1, min($page, $pages));
	$limit = array($size, ($page - 1) * $size);
	if ($author === null) {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid'
			. ' WHERE n.parent=0 AND a.locked=0 ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?', true, $limit);
	} else {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid'
			. ' WHERE n.parent=0 AND a.locked=0 AND n.author=? ORDER BY n.postdate DESC, n.noticeid DESC LIMIT ? OFFSET ?', true, array_merge(array($author), $limit));
	}
	return array('total'=>$total, 'page'=>$page, 'pages'=>$pages, 'rows'=>$rows);
}

/**
 * The replies on each of $notices, oldest first, at most 50 each.
 *
 * From Bonumark Stream 3e97e35, _bonumark_stream/app/comments.php, bms_list_comments_for_slug() (a post's comments,
 * ORDER BY created_at ASC, id ASC).
 *
 * @param list<int> $notices
 * @return array<int, list<array<string, mixed>>>
 */
function criersboard_replies(array $notices): array {
	$replies = array();
	foreach ($notices as $notice) {
		$rows = db_query('SELECT ' . CRIERSBOARD_COLUMNS . ' FROM ' . db_prefix('criersboard') . ' AS n JOIN ' . db_prefix('accounts') . ' AS a ON a.acctid=n.author LEFT JOIN ' . db_prefix('clans') . ' AS c ON c.clanid=a.clanid'
			. ' WHERE n.parent=? AND a.locked=0 ORDER BY n.postdate, n.noticeid LIMIT ?', true, array((int)$notice, CRIERSBOARD_REPLIES));
		if ($rows !== array()) $replies[(int)$notice] = $rows;
	}
	return $replies;
}

// ---------------------------------------------------------------------------------------------------------------------
// The pages.
// ---------------------------------------------------------------------------------------------------------------------

/** A POST form of one button: its action, the form token, the action token, its hidden fields and its button. */
function criersboard_button(string $url, string $scope, array $fields, string $button, string $label): string {
	global $session;
	addnav("", $url);
	$html = "<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST'" . resurrection_presentation("inline-form") . ">"
		. resurrection_action_fields($scope, (string)$session['user']['acctid']);
	foreach ($fields as $name => $value) {
		$html .= "<input type='hidden' name='" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . "'>";
	}
	return $html . "<button type='submit' class='" . resurrection_button_class() . "' aria-label='" . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>"
		. htmlspecialchars($button, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</button></form>";
}

/** A text box of the board with its label and button, posting to $op: the board's own box, or a notice's Reply box. */
function criersboard_box(string $op, string $id, string $label, string $button, array $fields, bool $visible): string {
	global $session;
	$url = "runmodule.php?module=criersboard&op=" . $op;
	addnav("", $url);
	$html = "<form action='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "' method='POST' class='rz-talkform'>"
		. resurrection_action_fields('criersboard-' . $op, (string)$session['user']['acctid'])
		. "<label for='" . $id . "'" . ($visible ? "" : " class='rz-sr'") . ">" . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</label>"
		. "<input type='text' id='" . $id . "' name='text' maxlength='" . CRIERSBOARD_LENGTH . "' size='40' autocomplete='off'>";
	foreach ($fields as $name => $value) {
		$html .= "<input type='hidden' name='" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . "'>";
	}
	return $html . "<input type='submit' class='" . resurrection_button_class(true) . "' value='" . htmlspecialchars($button, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'></form>";
}

/**
 * One row, the chat's (resurrection_comment_row(), its board form): the portrait, the name linked to the bio, the clan
 * tag, the time and the text, then the board's markup at the end of its body.
 *
 * @param array<string, mixed> $row
 */
function criersboard_row(array $row, string $board): string {
	require_once 'lib/commentary.php';
	$item = resurrection_comment_row($row, true, false, '', $board);
	addnav("", $item['link']);
	return "<li class='" . $item['class'] . "'>" . $item['html'] . "</li>";
}

/**
 * A list of notices, each with its replies. $forms: the Reply link and box under each notice and Delete on the player's
 * own, with $where (a short name for the list) keeping each box's id unique on the page; without it the list only reads.
 *
 * @param list<array<string, mixed>> $notices
 */
function criersboard_list(array $notices, bool $forms, bool $canpost, string $where): void {
	global $session;
	require_once 'lib/commentary.php';
	$own = (int)$session['user']['acctid'];
	$replies = criersboard_replies(array_map(static fn (array $row): int => (int)$row['noticeid'], $notices));
	$reply = translate_inline("Reply");
	$delete = translate_inline("Delete");
	$html = "<ul class='rz-comments'>";
	foreach ($notices as $notice) {
		$id = (int)$notice['noticeid'];
		$box = "criersboard-reply-" . $where . "-" . $id;
		$board = "";
		if ($forms) {
			$actions = array();
			if ($canpost) $actions[] = "<a class='button' href='#" . $box . "'>" . htmlspecialchars($reply, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a>";
			if ((int)$notice['author'] === $own) $actions[] = criersboard_button("runmodule.php?module=criersboard&op=delete", 'criersboard-delete', array('id'=>$id), $delete, translate_inline("Delete your notice"));
			if ($actions !== array()) $board .= "<div class='rz-comment-head'>" . implode(' ', $actions) . "</div>";
		}
		if (isset($replies[$id])) {
			$board .= "<ul class='rz-comments'>";
			foreach ($replies[$id] as $row) {
				$mine = $forms && (int)$row['author'] === $own
					? "<div class='rz-comment-head'>" . criersboard_button("runmodule.php?module=criersboard&op=delete", 'criersboard-delete', array('id'=>(int)$row['noticeid']), $delete, translate_inline("Delete your reply")) . "</div>"
					: "";
				$board .= criersboard_row($row, $mine);
			}
			$board .= "</ul>";
		}
		if ($forms && $canpost) {
			$board .= criersboard_box("reply", $box, translate_inline("Reply to this notice (280 characters)"), $reply, array('notice'=>$id), false);
		}
		$html .= criersboard_row($notice, $board);
	}
	output_notl("`0");
	rawoutput($html . "</ul>");
}

/**
 * Older and Newer for a list: the chat's pager row (resurrection_comment_pager()'s markup), each a link to that page of
 * the board, or the same label marked unavailable.
 *
 * @param array{total:int,page:int,pages:int,rows:list<array<string, mixed>>} $list
 */
function criersboard_pager(array $list, callable $url, string $label): void {
	$older = translate_inline("Older");
	$newer = translate_inline("Newer");
	$out = "<nav class='rz-pager' aria-label='" . htmlspecialchars(translate_inline($label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
	foreach (array(array($older, $list['page'] < $list['pages'] ? $list['page'] + 1 : null), array($newer, $list['page'] > 1 ? $list['page'] - 1 : null)) as [$text, $page]) {
		$text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if ($page === null) {
			$out .= "<span class='button rz-pager-off' aria-disabled='true'>" . $text . "</span>";
		} else {
			$link = $url($page);
			addnav("", $link);
			$out .= "<a class='button' href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "'>" . $text . "</a>";
		}
	}
	rawoutput($out . "</nav>");
}

/** A heading of the board's pages. */
function criersboard_heading(string $text): void {
	rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(translate_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
}

/** A line saying a list is empty. */
function criersboard_empty(string $text): void {
	rawoutput("<p class='rz-empty'>" . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>");
}

/** The line at the foot of the board: what it is built from, the About page's words. */
function criersboard_credit(): void {
	$link = "<a href='https://bonumark.org/' rel='noopener'>" . htmlspecialchars(translate_inline("Bonumark Stream"), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a>";
	rawoutput("<p>" . sprintf(htmlspecialchars(translate_inline("This board is built from %s, software for running your own microblog."), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $link) . "</p>");
}

/** The board's way back to the village, by Barnaby's leaving line. */
function criersboard_navs(): void {
	global $session;
	addnav("The Crier's Board");
	addnav("R?Read the board again", "runmodule.php?module=criersboard");
	addnav(array("V?Return to %s", $session['user']['location']), "runmodule.php?module=criersboard&op=leave");
}

/** The address of a page of the board: Recent's page and Your notices' page. */
function criersboard_board_url(int $page, int $mine): string {
	return "runmodule.php?module=criersboard" . ($page > 1 ? "&page=" . $page : "") . ($mine > 1 ? "&mine=" . $mine : "");
}

/**
 * The board: Barnaby's line ($line, or his entering line), the box when the player may pin, Recent (every player's
 * notices, newest first, 25 to a page, each with its replies, a Reply box and Delete on the player's own), Your notices
 * the same for the player's own, and the line at the foot.
 *
 * @param array{postlevel:int,postlimit:int,postwindow:int} $settings
 */
function criersboard_board(?string $line, int $page, int $mine, array $settings): void {
	global $session;
	$uid = (int)$session['user']['acctid'];
	if ($line === null) {
		output("`7A tall oak board stands at the edge of the square, shingled against the rain and bristling with notes: pinned, nailed, and in one case stabbed there with a fork. Beside it, `^Barnaby Wick`7, the town crier, clears a throat that has been cleared ten thousand times.`n`n`&\"Hear ye,\"`7 he says, mostly out of habit. `&\"Pin it short, pin it true, and I'll cry it to anyone who cares to listen.\"`0");
	} else {
		output($line);
	}
	output_notl("`n`n");
	$canpost = criersboard_may_post($session['user'], $settings['postlevel']);
	if ($canpost) {
		rawoutput(criersboard_box("post", "criersboard-notice", translate_inline("Pin a notice (280 characters)"), translate_inline("Post"), array(), true));
	} else {
		criersboard_empty(sprintf_translate("You can pin a notice from level %s, or with a dragon kill.", $settings['postlevel']));
	}
	$recent = criersboard_notices(null, $page, CRIERSBOARD_PAGE);
	$yours = criersboard_notices($uid, $mine, CRIERSBOARD_PAGE);
	criersboard_heading("Recent");
	if ($recent['rows'] === array()) {
		output("`&\"Quiet day,\"`7 Barnaby says, and sounds a little disappointed.`0`n");
	} else {
		criersboard_list($recent['rows'], true, $canpost, 'r');
		criersboard_pager($recent, static fn (int $n): string => criersboard_board_url($n, $yours['page']), "Recent notices, pages");
	}
	criersboard_heading("Your notices");
	if ($yours['rows'] === array()) {
		criersboard_empty(translate_inline("You have not pinned a notice."));
	} else {
		criersboard_list($yours['rows'], true, $canpost, 'y');
		criersboard_pager($yours, static fn (int $n): string => criersboard_board_url($recent['page'], $n), "Your notices, pages");
	}
	criersboard_credit();
	criersboard_navs();
}

/** A player's notices, for the bio page's foot and the player's page. */
function criersboard_author(int $acctid): ?array {
	if ($acctid < 1) return null;
	$rows = db_query('SELECT acctid,name FROM ' . db_prefix('accounts') . ' WHERE acctid=? AND locked=0', true, array($acctid));
	return count($rows) === 1 ? $rows[0] : null;
}

/** The bio page's foot (the bioend hook): the player's 10 newest notices with their replies, and the way to all of them. */
function criersboard_bio(int $acctid, string $name): void {
	if (criersboard_author($acctid) === null) return;
	$list = criersboard_notices($acctid, 1, CRIERSBOARD_BIO);
	if ($list['rows'] === array()) return;
	criersboard_heading("Notices on the Crier's Board");
	criersboard_list($list['rows'], false, false, 'b');
	$url = "runmodule.php?module=criersboard&op=notices&id=" . $acctid;
	addnav("", $url);
	rawoutput("<p><a class='button' href='" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "'>"
		. htmlspecialchars(sprintf_translate("All of %s's notices (%s)", full_sanitize($name), $list['total']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</a></p>");
}

/** A refused request in the game's frame, with the way back to the board; what the player typed kept, read-only. */
function criersboard_refuse(int $status, string $message, array $kept = array(), ?string $story = null): never {
	resurrection_refuse_page($status, $message, "The Crier's Board", ($story === null ? '' : $story . "`n`n`\$") . $message,
		array("Return to the board", "runmodule.php?module=criersboard"), $kept);
}

/** A whole number of at least 1 from the request, or a refusal (400) that changes nothing. */
function criersboard_number(array $source, string $key, int $default): int {
	try {
		$value = \Resurrection\Http\Input::integer($source, $key, $default, 1);
		if ($value > 2147483647) throw new InvalidArgumentException('Out of range.');
		return $value;
	} catch (InvalidArgumentException $error) {
		criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
	}
}

function criersboard_run(){
	global $session;
	require_once 'lib/player_mutation.php';
	require_once 'lib/commentary.php';
	$uid = (int)$session['user']['acctid'];
	$op = httpget('op');
	try {
		$settings = criersboard_settings();
	} catch (DomainException $error) {
		resurrection_refuse_page(409, "The Crier's Board is closed. Nothing was changed.", "The Crier's Board", "The Crier's Board is closed. Nothing was changed.", null);
	}
	$line = null;
	if ($op == "post" || $op == "reply") {
		resurrection_consume_action('criersboard-' . $op, (string)$uid);
		$what = $op == "post" ? "notice" : "reply";
		$raw = $_POST['text'] ?? '';
		$raw = is_string($raw) ? $raw : '';
		$kept = array(array($op == "post" ? "Your notice, not pinned:" : "Your reply, not pinned:", $raw));
		$parent = $op == "post" ? 0 : criersboard_number($_POST, 'notice', 0);
		if ($op == "reply" && $parent === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.", $kept);
		try {
			$result = criersboard_pin($parent, criersboard_clean($what, $raw));
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(400, 403, 404, 409), true)) criersboard_refuse($error->getCode(), $error->getMessage(), $kept);
			criersboard_refuse(409, "Your $what was not pinned. Nothing was changed.", $kept);
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "Your $what was not pinned. Nothing was changed.", $kept);
		}
		if ($result['result'] === 'limited') {
			require_once 'lib/abuse_limits.php';
			resurrection_limit_retry_after($result['wait']);
			criersboard_refuse(429, criersboard_limited_message($what, $result['wait'], $settings), $kept,
				"`&\"Breathe, friend,\"`7 Barnaby says. `&\"Even I don't cry that fast.\"`0");
		}
		$line = $op == "post"
			? "`7Barnaby reads your notice twice, nods, and hammers it to the board with more force than it needs.`0"
			: "`7Barnaby pins your note beneath the other, at a respectful angle.`0";
	} elseif ($op == "delete") {
		resurrection_consume_action('criersboard-delete', (string)$uid);
		$id = criersboard_number($_POST, 'id', 0);
		if ($id === 0) criersboard_refuse(400, "That request cannot be read. Nothing was changed.");
		try {
			criersboard_delete($id);
		} catch (DomainException $error) {
			if (in_array($error->getCode(), array(403, 404), true)) criersboard_refuse($error->getCode(), $error->getMessage());
			criersboard_refuse(409, "That was not deleted. Nothing was changed.");
		} catch (Throwable $error) {
			\Resurrection\Http\FailureLog::record($error);
			criersboard_refuse(500, "That was not deleted. Nothing was changed.");
		}
		$line = "`7Barnaby pulls your notice down and pockets the nail.`0";
	}
	if ($op == "notices") {
		$id = criersboard_number($_GET, 'id', 0);
		$author = $id === 0 ? null : criersboard_author($id);
		if ($author === null) criersboard_refuse(404, "There is no such player on the board.");
		$list = criersboard_notices($id, criersboard_number($_GET, 'page', 1), CRIERSBOARD_PAGE);
		page_header("The Crier's Board");
		output("`c`b`^The Crier's Board`b`c`n");
		rawoutput("<h3 class='rz-bios-heading'>" . htmlspecialchars(sprintf_translate("Notices pinned by %s", full_sanitize((string)$author['name'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</h3>");
		if ($list['rows'] === array()) {
			criersboard_empty(translate_inline("No notices are pinned in this name."));
		} else {
			criersboard_list($list['rows'], false, false, 'p');
			criersboard_pager($list, static fn (int $n): string => "runmodule.php?module=criersboard&op=notices&id=" . $id . ($n > 1 ? "&page=" . $n : ""), "Notice pages");
		}
		criersboard_credit();
		addnav("Return");
		addnav("Return to the bio", "bio.php?char=" . $id);
		villagenav();
		page_footer();
		return;
	}
	$page = $op == "" || $op === false ? criersboard_number($_GET, 'page', 1) : 1;
	$mine = $op == "" || $op === false ? criersboard_number($_GET, 'mine', 1) : 1;
	page_header("The Crier's Board");
	output("`c`b`^The Crier's Board`b`c`n");
	if ($op == "leave") {
		output("`7Behind you, Barnaby starts reading the board aloud to a pigeon.`0");
		villagenav();
	} else {
		if ($line === null) checkday();
		criersboard_board($line, $page, $mine, $settings);
	}
	page_footer();
}
?>
