<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Security/MotdPoll.php';
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/../src/Http/Input.php';
require_once __DIR__ . '/player_mutation.php';
require_once __DIR__ . '/news_line.php';
// addnews ready
// translator ready
// mail ready

/** A request's MoTD item number: 0 for none (a new item), otherwise an existing row's ID. */
function resurrection_motd_id(mixed $id): int {
	if ($id === false || $id === '') return 0;
	if (!is_string($id) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $id) || (int)$id > 4294967295) {
		throw new InvalidArgumentException('Invalid item.');
	}
	return (int)$id;
}

/** @return array<string, mixed>|null */
function resurrection_motd_row(int $id, bool $lock = false): ?array {
	if ($id < 1) return null;
	$rows = db_query("SELECT motditem,motdtitle,motdbody,motddate,motdtype,motdauthor FROM " . db_prefix("motd") . " WHERE motditem=?" . ($lock ? " FOR UPDATE" : ""), true, [$id]);
	return count($rows) === 1 ? $rows[0] : null;
}

/** A form is bound to the item it was shown with (or to "new"). @param array<string, mixed>|null $row */
function resurrection_motd_context(?array $row): string {
	return hash('sha256', json_encode($row === null ? ['new'] : [(string)$row['motditem'], (string)$row['motdtitle'], (string)$row['motdbody'],
		(string)$row['motddate'], (string)$row['motdtype'], (string)$row['motdauthor']], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** @param list<string> $fields */
function resurrection_motd_fields(array $fields): void {
	if (array_diff(array_keys($_POST), ['csrf_token', 'action_token', ...$fields]) !== []) throw new InvalidArgumentException('Unexpected field.');
}

/** Subject and body as stored: motdtitle is varchar(200), motdbody TEXT, both UTF-8. */
function resurrection_motd_text(mixed $value, int $characters, int $bytes): string {
	if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $characters || strlen($value) > $bytes) {
		throw new InvalidArgumentException('Invalid text.');
	}
	return $value;
}

/** A vote without an answer picked (Maintenance task 48): it has its own sentence. */
final class ResurrectionMotdNoAnswer extends InvalidArgumentException {}

/**
 * A refusal of the Message of the day (Maintenance task 48): the small page, a paper, with one plain sentence and the way
 * back. Nothing is written to the account, as when these were bare text. A visitor who is not signed in gets it too.
 */
function resurrection_motd_refuse(int $status, string $plain, string $message): never {
	resurrection_refuse_paper($status, $plain, 'Message of the Day', $message, ['Back to the Message of the Day', 'motd.php'], [], false);
}

function resurrection_motd_failure(Throwable $error): never {
	if ($error instanceof ResurrectionMotdNoAnswer) resurrection_motd_refuse(400, 'Invalid request.', 'Pick an answer first.');
	if ($error instanceof InvalidArgumentException) resurrection_motd_refuse(400, 'Invalid request.', "That request couldn't be read. Nothing was changed.");
	if ($error instanceof OutOfBoundsException) resurrection_motd_refuse(404, 'That item no longer exists.', 'That item no longer exists. Nothing was changed.');
	if ($error instanceof DomainException) resurrection_motd_refuse(409, 'This changed in the meantime, so nothing was changed.', 'This changed in the meantime, so nothing was changed.');
	\Resurrection\Http\FailureLog::record($error);
	resurrection_motd_refuse(500, 'That was not completed. Nothing was changed.', 'That was not completed. Nothing was changed.');
}

/** Spend a form's intent as resurrection_consume_action() does; one that was spent already is refused in the page's own frame. */
function resurrection_motd_consume(string $scope, string $context): void {
	resurrection_require_post();
	try {
		\Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null);
	} catch (DomainException $error) {
		resurrection_motd_refuse(409, 'Expired or repeated action.', 'That action has expired. Nothing was changed.');
	}
}

/** One transaction for a MoTD write; the caches are cleared after commit. */
function resurrection_motd_transaction(callable $action): void {
	$db = $GLOBALS['dbinfo']['connection'];
	$db->beginTransaction();
	try {
		$action();
		$db->commit();
	} catch (Throwable $error) {
		if ($db->inTransaction()) $db->rollBack();
		resurrection_motd_failure($error);
	}
	invalidatedatacache("motd");
	invalidatedatacache("lastmotd");
	invalidatedatacache("motddate");
}

/**
 * The staff's Edit and Del on an item, at its end (Maintenance task 71; until then under its title): quiet, each naming the item to
 * a screen reader. Edit is a link and Del a protected POST (1.1.2's deleted on a GET), which asks on a page from the server
 * (Maintenance task 20, motd_del()).
 */
function motd_admin($id, $poll=false, $subject="") {
	global $session;
	if ($session['user']['superuser'] & SU_POST_MOTD) {
		$name = trim((string)full_sanitize((string)$subject));
		$named = static fn (string $words): string => " aria-label='" . resurrection_plain_text($words . ($name === "" ? "" : ": " . $name)) . "'";
		$ed = translate_inline("Edit");
		$del = translate_inline("Del");
		rawoutput("<div class='rz-motd-admin'>");
		if (!$poll) rawoutput("<a href='motd.php?op=add&id=$id' class='button'" . $named((string)$ed) . ">" . htmlspecialchars($ed, ENT_QUOTES, 'UTF-8') . "</a>");
		$row = resurrection_motd_row((int)$id);
		if ($row !== null) {
			rawoutput("<form action='motd.php?op=del&id=".(int)$id."' method='POST' class='rz-inline'>".
				resurrection_action_fields('motd-del-'.(int)$id, resurrection_motd_context($row)).
				"<button type='submit' class='button'" . $named((string)$del) . ">".htmlspecialchars($del, ENT_QUOTES, 'UTF-8')."</button></form>");
		}
		rawoutput("</div>" . resurrection_form_script());
	}
}

/**
 * Who wrote an item and when, "Farmboy Keeper, December 19" (Maintenance task 71; before: the date as the table stores it): "today"
 * for this day, and the year when it is not this one, by the server's clock, as the months of the list are.
 */
function resurrection_motd_meta(mixed $author, mixed $date): string {
	$who = trim((string)full_sanitize((string)$author));
	$stamp = $date > "" ? strtotime((string)$date) : false;
	$when = "";
	if ($stamp !== false) {
		$words = date("Y-m-d", $stamp) === date("Y-m-d") ? translate_inline("today", "datetime") : resurrection_day_words(new DateTimeImmutable(date("Y-m-d H:i:s", $stamp)));
		$when = "<time class='rz-motd-date' datetime='" . date("c", $stamp) . "'>" . resurrection_plain_text($words) . "</time>";
	}
	if ($who === "" && $when === "") return "";
	return "<p class='rz-motd-meta'>" . ($who === "" ? "" : "<span class='rz-motd-author'>" . htmlspecialchars($who, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</span>" . ($when === "" ? "" : ", ")) . $when . "</p>";
}

function motditem($subject,$body,$author,$date,$id){
	// An item is its title (Manrope), who wrote it and when (--muted), its body (Inter), and the staff's own two.
	rawoutput("<article class='rz-motd'" . ($date ? " id='motd".date("YmdHis",strtotime($date))."'" : "") . ">");
	rawoutput("<h2 class='rz-motd-title'>" . resurrection_plain_text($subject) . "</h2>" . resurrection_motd_meta($author, $date));
	rawoutput("<div class='rz-motd-body'>" . resurrection_appoencode_closed(nltoappon($body)) . "</div>");
	if ($id > "") motd_admin($id, false, $subject);
	rawoutput("</article>");
}

/** "1 vote" or "3 votes". */
function resurrection_motd_votes(int $votes): string {
	return $votes === 1 ? translate_inline("1 vote") : sprintf_translate("%s votes", number_format($votes));
}

/**
 * A poll (Maintenance task 71): its title, who wrote it and when, its question, and a row for each answer with its votes and a bar
 * as long as its share of all of them. A signed-in player's rows are the ballot: the whole row is its answer's label. Nothing is
 * picked for one who has not voted; one who has sees theirs, and changes it. $month is the list's month the page shows, which
 * a vote comes back to.
 */
function pollitem($id,$subject,$body,$author,$date,$showpoll=true,$month=""){
	global $session;
	$id = (int)$id;
	$sql = "SELECT count(resultid) AS c, MAX(choice) AS choice FROM " . db_prefix("pollresults") . " WHERE motditem=? AND account=?";
	$result = db_query($sql, true, [$id, (int)($session['user']['acctid'] ?? 0)]);
	$row = db_fetch_assoc($result);
	// No vote is no answer: 1.1.2 compared NULL with the first answer's number, 0, and picked it.
	$choice = $row['choice'] === null ? null : (int)$row['choice'];
	// A stored poll that fails its schema is listed by its subject only, without a ballot.
	try { $body = \Resurrection\Security\MotdPoll::read($body); }
	catch (DomainException $error) { $body = null; }
	$showform = $session['user']['loggedin'] && $showpoll && $body !== null;

	rawoutput("<article class='rz-motd rz-motd-poll'><h2 class='rz-motd-title'>" . resurrection_plain_text($subject) . "</h2>" . resurrection_motd_meta($author, $date));
	if ($body !== null) {
		$sql = "SELECT count(resultid) AS c, choice FROM " . db_prefix("pollresults") . " WHERE motditem=? GROUP BY choice ORDER BY choice";
		$result = db_query_cached($sql,"poll-$id", 900, [$id]);
		$votes = array();
		while ($row = db_fetch_assoc($result)) $votes[(int)$row['choice']] = (int)$row['c'];
		$all = array_sum($votes);
		$html = "";
		foreach (\Resurrection\Security\MotdPoll::choices($body) as $key => $answer) {
			$mine = $votes[$key] ?? 0;
			$row = "<span class='rz-poll-text'>" . resurrection_appoencode_closed(stripslashes($answer)) . "</span> <span class='rz-poll-votes'>" . resurrection_plain_text(resurrection_motd_votes($mine))
				. "</span> <span class='rz-need' aria-hidden='true'><span class='rz-need-fill rz-fill-" . resurrection_fill_percent($all > 0 ? $mine / $all * 100 : 0) . "'></span></span>";
			$html .= $showform ? "<label class='rz-poll-row'><input type='radio' name='choice' value='$key'" . ($choice === $key ? " checked" : "") . resurrection_control_id("motd-$id-choice-$key") . "> $row</label>"
				: "<li class='rz-poll-row'>$row</li>";
		}
		$question = resurrection_appoencode_closed(stripslashes($body['body']));
		if ($showform) {
			$words = translate_inline($choice === null ? "Vote" : "Change Your Vote");
			$name = trim((string)full_sanitize((string)$subject));
			rawoutput("<form action='motd.php?op=vote" . ($month === "" ? "" : "&amp;month=$month") . "' method='POST'>" . resurrection_action_fields('motd-vote-'.$id, resurrection_motd_context(resurrection_motd_row($id)))
				. "<input type='hidden' name='motditem' value='$id'><fieldset class='rz-poll'><legend class='rz-poll-question'>$question</legend>$html</fieldset><button type='submit' class='"
				. resurrection_button_class($choice === null) . "'" . resurrection_button_once() . " aria-label='" . resurrection_plain_text($words . ($name === "" ? "" : ": " . $name)) . "'>" . resurrection_plain_text($words) . "</button></form>");
		} else rawoutput("<div class='rz-poll-question'>$question</div>" . ($html === "" ? "" : "<ul class='rz-poll'>$html</ul>"));
	}
	// After the ballot: the Del form cannot sit inside it.
	if ($showpoll) motd_admin($id, true, $subject);
	rawoutput("</article>");
}

/** Whether a request's month is one, "2026-11". */
function resurrection_motd_month(mixed $month): bool {
	return is_string($month) && preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month) === 1;
}

/** A month by its name and year, "November 2026". */
function resurrection_motd_month_words(string $month): string {
	$first = new DateTimeImmutable($month . '-01');
	return translate_inline($first->format('F'), 'datetime') . ' ' . $first->format('Y');
}

/**
 * The list of the months that have a message, the newest first, with $month picked, and the one button that opens it. A month
 * without one stands in it only while it is the one shown.
 *
 * @param list<string> $months
 */
function resurrection_motd_months(array $months, string $month): void {
	if ($month !== "" && !in_array($month, $months, true)) { $months[] = $month; rsort($months); }
	$html = "";
	foreach ($months as $one) $html .= "<option value='$one'" . ($one === $month ? " selected" : "") . ">" . resurrection_plain_text(resurrection_motd_month_words($one)) . "</option>";
	rawoutput("<form action='motd.php' method='GET' class='rz-find rz-motd-months'><div class='rz-field'><label for='motd-month'>" . resurrection_plain_text(translate_inline($month === "" ? "Older messages" : "Messages from"))
		. "</label><select name='month' id='motd-month'>$html</select></div><button type='submit' class='button' aria-label='" . resurrection_plain_text(translate_inline("Show that month's messages")) . "'>"
		. resurrection_plain_text(translate_inline("Show")) . "</button></form>");
}

/**
 * The vote must name a choice the poll lists. A stored poll that fails its schema refuses every vote (409).
 * @param array<string, mixed> $poll
 */
function resurrection_motd_choice(array $poll, int $choice): void {
	if (!array_key_exists($choice, \Resurrection\Security\MotdPoll::choices(\Resurrection\Security\MotdPoll::read($poll['motdbody'])))) {
		throw new InvalidArgumentException('Not a choice of this poll.');
	}
}

/**
 * A vote: a protected POST from a signed-in player, for an existing poll and one of the choices it lists.
 * As in 1.1.2, a player has one vote per poll, and voting again replaces it. The page comes back and says which one is in
 * (Maintenance task 71).
 */
function motd_vote(): never {
	global $session;
	resurrection_require_post();
	if (empty($session['loggedin']) || (int)($session['user']['acctid'] ?? 0) < 1) resurrection_motd_refuse(403, 'Sign in to vote.', "You're signed out. Log in to vote.");
	// The page the vote was made on: the newest messages, or a month's.
	$month = httpget('month');
	try {
		if ($month !== false && !resurrection_motd_month($month)) throw new InvalidArgumentException('Invalid month.');
		resurrection_motd_fields(['motditem', 'choice']);
		$item = \Resurrection\Http\Input::integer($_POST, 'motditem', 0, 1);
		$choice = \Resurrection\Http\Input::integer($_POST, 'choice', -1, 0);
		if ($item < 1 || $item > 4294967295) throw new InvalidArgumentException('Invalid vote.');
		if ($choice < 0) throw new ResurrectionMotdNoAnswer('No answer picked.');
		$poll = resurrection_motd_row($item);
		if ($poll === null || (int)$poll['motdtype'] !== 1) throw new OutOfBoundsException('Unknown poll.');
		resurrection_motd_choice($poll, $choice);
	} catch (Throwable $error) { resurrection_motd_failure($error); }
	$context = resurrection_motd_context($poll);
	resurrection_motd_consume('motd-vote-'.$item, $context);
	$account = (int)$session['user']['acctid'];
	$db = $GLOBALS['dbinfo']['connection'];
	$db->beginTransaction();
	try {
		// The poll row's lock orders concurrent votes, so a player never holds two.
		$locked = resurrection_motd_row($item, true);
		if ($locked === null) throw new OutOfBoundsException('Unknown poll.');
		if (resurrection_motd_context($locked) !== $context) throw new DomainException('Poll changed.');
		resurrection_motd_choice($locked, $choice);
		db_query("DELETE FROM " . db_prefix("pollresults") . " WHERE motditem=? AND account=?", true, [$item, $account]);
		db_query("INSERT INTO " . db_prefix("pollresults") . " (choice,account,motditem) VALUES (?,?,?)", true, [$choice, $account, $item]);
		$db->commit();
	} catch (Throwable $error) {
		if ($db->inTransaction()) $db->rollBack();
		resurrection_motd_failure($error);
	}
	invalidatedatacache("poll-$item");
	$answer = \Resurrection\Security\MotdPoll::choices(\Resurrection\Security\MotdPoll::read($poll['motdbody']))[$choice];
	resurrection_done_note_keep(sprintf_translate("Your vote is in: %s.", trim((string)full_sanitize(stripslashes($answer)))));
	header("Location: motd.php" . ($month === false ? "" : "?month=$month"));
	exit();
}

/**
 * A request for an op that needs SU_POST_MOTD from someone without it. 1.1.2 penalized a signed-in player on
 * any request, GET included, so a link on another site could cost a player experience. The penalty now needs
 * the player's own protected POST; any other such request is refused and changes nothing.
 */
function motd_refuse(): void {
	global $session;
	if (empty($session['user']['loggedin']) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		resurrection_motd_refuse(403, 'This action is not authorized.', "That is for the game's staff. Nothing was changed.");
	}
	resurrection_require_post();
	try {
		resurrection_player_mutation(function () {
			global $session;
			$session['user']['experience'] =
				(int)round($session['user']['experience']*0.9,0);
			addnews("%s was penalized for attempting to defile the gods.",
					$session['user']['name']);
		});
	} catch (Throwable $error) { resurrection_motd_failure($error); }
	output("You've attempted to defile the gods.  You are struck with a wand of forgetfulness.  Some of what you knew, you no longer know.");
}

function motd_form($id) {
	global $session;
	try {
		$id = resurrection_motd_id($id);
		$row = resurrection_motd_row($id);
		// Polls cannot be edited after they are begun.
		if ($row !== null && (int)$row['motdtype'] !== 0) throw new InvalidArgumentException('Polls cannot be edited.');
		$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
		if ($post) {
			resurrection_require_post();
			resurrection_motd_fields(['subject', 'body', 'preview', 'changeauthor', 'changedate']);
			foreach (['subject', 'body', 'preview', 'changeauthor', 'changedate'] as $field) \Resurrection\Http\Input::string($_POST, $field);
		}
		$subject = $post ? resurrection_motd_text(httppost('subject') === false ? '' : httppost('subject'), 200, 800) : '';
		$body = $post ? resurrection_motd_text(httppost('body') === false ? '' : httppost('body'), 65535, 65535) : '';
		$preview = httppost('preview');
	} catch (Throwable $error) { resurrection_motd_failure($error); }
	if ($subject=="" || $body=="" || $preview>""){
		$edit = translate_inline("Edit a MoTD");
		$add = translate_inline("Add a MoTD");
		// Maintenance task 17: the form ends with a named link back (1.1.2 put "[ Return ]" under its heading).
		$ret = translate_inline("Back to the Message of the day");

		if ($row !== null){
			$authors = db_query("SELECT name FROM " . db_prefix("accounts") . " WHERE acctid=?", true, [(int)$row['motdauthor']]);
			$row['motdauthorname'] = $authors[0]['name'] ?? '';
			$msg = $edit;
		}else{
			$row = array(
				"motditem"=>0,
				"motdauthorname"=>"",
				"motdtitle"=>"",
				"motdbody"=>"",
			);
			$msg = $add;
		}
		output_notl("`b%s`b`n", $msg);

		rawoutput("<form action='motd.php?op=add&id={$row['motditem']}' method='POST'>");
		rawoutput(resurrection_action_fields('motd-edit-'.(int)$row['motditem'], resurrection_motd_context((int)$row['motditem'] > 0 ? resurrection_motd_row((int)$row['motditem']) : null)));
		addnav("","motd.php?op=add&id={$row['motditem']}");
		if ($row['motdauthorname']>"")
			output("Originally by `@%s`0 on %s`n", $row['motdauthorname'],
					$row['motddate']);
		// 1.1.2's stripslashes() here undid magic quotes, which no longer apply to request values.
		if ($subject>"") $row['motdtitle'] = $subject;
		if ($body>"") $row['motdbody'] = $body;
		if ($preview>""){
			if (httppost('changeauthor') || $row['motdauthorname']=="")
				$row['motdauthorname']=$session['user']['name'];
			if (httppost('changedate') || !isset($row['motddate']) || $row['motddate']=="")
				$row['motddate']=date("Y-m-d H:i:s");
			motditem($row['motdtitle'], $row['motdbody'],
					$row['motdauthorname'],$row['motddate'], "");
		}
		resurrection_label_open('motd-subject');
		output("Subject: ");
		resurrection_label_close();
		rawoutput("<input type='text' size='50' name='subject'".resurrection_control_id('motd-subject')." value=\"".HTMLEntities(stripslashes($row['motdtitle']), ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"><br/>");
		resurrection_label_open('motd-body');
		output("Body:`n");
		resurrection_label_close();
		rawoutput("<textarea align='right' class='input' name='body'".resurrection_control_id('motd-body')." cols='37' rows='5'>".HTMLEntities(stripslashes($row['motdbody']), ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea><br/>");
		if ($row['motditem']>0){
			output("Options:`n");
			rawoutput("<input type='checkbox' value='1' name='changeauthor'".resurrection_control_id('motd-changeauthor').(httppost('changeauthor')?" checked":"").">");
			resurrection_label_open('motd-changeauthor');
			output("Change Author`n");
			resurrection_label_close();
			rawoutput("<input type='checkbox' value='1' name='changedate'".resurrection_control_id('motd-changedate').(httppost('changedate')?" checked":"").">");
			resurrection_label_open('motd-changedate');
			output("Change Date (force popup again)`n");
			resurrection_label_close();
		}
		$prev = translate_inline("Preview");
		$sub = translate_inline("Submit");
		rawoutput("<input type='submit' class='button' name='preview' value='$prev'> <input type='submit' class='button' value='$sub'></form>");
		rawoutput("<p class='rz-admin-back'><a href='motd.php'>" . htmlspecialchars($ret, ENT_QUOTES, 'UTF-8') . "</a></p>");
	}else{
		// Save: bound to the item as the form showed it; an item edited or deleted meanwhile is refused.
		resurrection_motd_consume('motd-edit-'.$id, resurrection_motd_context($row));
		$changeauthor = (bool)httppost('changeauthor');
		$changedate = (bool)httppost('changedate');
		resurrection_motd_transaction(function () use ($id, $row, $subject, $body, $changeauthor, $changedate) {
			global $session;
			if ($row === null) {
				db_query("INSERT INTO " . db_prefix("motd") . " (motdtitle,motdbody,motddate,motdauthor) VALUES (?,?,?,?)", true,
					[$subject, $body, date("Y-m-d H:i:s"), (int)$session['user']['acctid']]);
				return;
			}
			$locked = resurrection_motd_row($id, true);
			if ($locked === null || resurrection_motd_context($locked) !== resurrection_motd_context($row)) throw new DomainException('Item changed.');
			$sets = ['motdtitle=?', 'motdbody=?']; $values = [$subject, $body];
			if ($changeauthor) { $sets[] = 'motdauthor=?'; $values[] = (int)$session['user']['acctid']; }
			if ($changedate) { $sets[] = 'motddate=?'; $values[] = date("Y-m-d H:i:s"); }
			$values[] = $id;
			db_query("UPDATE " . db_prefix("motd") . " SET " . implode(',', $sets) . " WHERE motditem=?", true, $values);
		});
		header("Location: motd.php");
		exit();
	}
}

function motd_poll_form() {
	global $session;
	try {
		$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
		if ($post) {
			resurrection_require_post();
			resurrection_motd_fields(['subject', 'body', 'opt']);
			foreach (['subject', 'body'] as $field) \Resurrection\Http\Input::string($_POST, $field);
		}
		$subject = $post ? resurrection_motd_text(httppost('subject') === false ? '' : httppost('subject'), 200, 800) : '';
		$body = $post ? resurrection_motd_text(httppost('body') === false ? '' : httppost('body'), 65535, 65535) : '';
	} catch (Throwable $error) { resurrection_motd_failure($error); }
	if ($subject=="" || $body==""){
		output("`\$NOTE:`^ Polls cannot be edited after they are begun in order to ensure fairness and accuracy of results.`0`n`n");
		rawoutput("<form action='motd.php?op=addpoll' method='POST'>".resurrection_action_fields('motd-poll', resurrection_motd_context(null)));
		addnav("","motd.php?op=add");
		resurrection_label_open('motd-poll-subject');
		output("Subject: ");
		resurrection_label_close();
		rawoutput("<input type='text' size='50' name='subject'".resurrection_control_id('motd-poll-subject')." value=\"".HTMLEntities($subject, ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\"><br/>");
		resurrection_label_open('motd-poll-body');
		output("Body:`n");
		resurrection_label_close();
		rawoutput("<textarea class='input' name='body'".resurrection_control_id('motd-poll-body')." cols='37' rows='5'>".HTMLEntities($body, ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea><br/>");
		$option = translate_inline("Option");
		output("Choices:`n");
		// Each choice's box inside its label (Phase 5 task 11).
		$pollitem = "<label>$option <input name='opt[]'></label><br/>";
		rawoutput($pollitem);
		rawoutput($pollitem);
		rawoutput($pollitem);
		rawoutput($pollitem);
		rawoutput($pollitem);
		rawoutput("<div id='hidepolls'>");
		rawoutput("</div>");
		$addi = translate_inline("Add Poll Item");
		$add = translate_inline("Add");
		// Add Poll Item adds another choice (assets/ui/behaviors.js). 1.1.2's inline script also emptied #hidepolls, which
		// is empty, and its onClick rewrote the whole list, which lost what was typed into the choices it had added.
		rawoutput("<a href=\"#\" data-rz-append='hidepolls' data-rz-append-html=\"".htmlspecialchars($pollitem, ENT_QUOTES, 'UTF-8')."\">$addi</a><br>");
		rawoutput("<input type='submit' class='button' value='$add'></form>");
		// Maintenance task 17: the poll form ends with a named link back, as the item form does.
		rawoutput("<p class='rz-admin-back'><a href='motd.php'>" . htmlspecialchars(translate_inline("Back to the Message of the day"), ENT_QUOTES, 'UTF-8') . "</a></p>");
	}else{
		try {
			$opt = $_POST['opt'] ?? [];
			if (!is_array($opt) || !array_is_list($opt)) throw new InvalidArgumentException('Invalid options.');
			foreach ($opt as $label) resurrection_motd_text($label, 65535, 65535);
			// The stored form 1.1.2 wrote: request values carrying magic quotes' slashes, shown through stripslashes().
			$encoded = \Resurrection\Security\MotdPoll::encode(array("body"=>addslashes($body),"opt"=>array_map('addslashes', $opt)));
		} catch (DomainException $error) { resurrection_motd_failure(new InvalidArgumentException('Invalid poll.')); }
		catch (Throwable $error) { resurrection_motd_failure($error); }
		resurrection_motd_consume('motd-poll', resurrection_motd_context(null));
		resurrection_motd_transaction(function () use ($subject, $encoded) {
			global $session;
			db_query("INSERT INTO " . db_prefix("motd") . " (motdtitle,motdbody,motddate,motdtype,motdauthor) VALUES (?,?,?,1,?)", true,
				[$subject, $encoded, date("Y-m-d H:i:s"), (int)$session['user']['acctid']]);
		});
		header("Location: motd.php");
		exit();
	}
}

function motd_del($id) {
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') resurrection_motd_refuse(405, 'Use the Del button.', 'Use the Del button in the Message of the day. Nothing was changed.');
	try {
		$id = resurrection_motd_id($id);
		resurrection_motd_fields(['confirmed']);
		$row = resurrection_motd_row($id);
		if ($row === null) throw new OutOfBoundsException('Unknown item.');
	} catch (Throwable $error) { resurrection_motd_failure($error); }
	resurrection_motd_consume('motd-del-'.$id, resurrection_motd_context($row));
	// Maintenance task 20: Del asks on a page from the server first, in the page's own frame (its intent, spent above, is issued again
	// for the answer); Cancel goes back to the Message of the day.
	require_once __DIR__ . '/admin_table.php';
	$poll = (int)$row['motdtype'] === 1;
	resurrection_staff_question("motd.php?op=del&id=$id", 'Message of the Day', $poll ? translate_inline("Delete this poll?") : translate_inline("Delete this message?"),
		sprintf_translate("%s (%s)", full_sanitize((string)$row['motdtitle']), (string)$row['motddate']),
		[$poll ? translate_inline("It is deleted for good, with its choices: players no longer see it or its results in the Message of the day.")
			: translate_inline("It is deleted for good: players no longer see it in the Message of the day.")],
		$poll ? translate_inline("Delete the poll") : translate_inline("Delete the message"), "motd.php", ['motd-del-'.$id, resurrection_motd_context($row)], [], true);
	resurrection_motd_transaction(function () use ($id, $row) {
		$locked = resurrection_motd_row($id, true);
		if ($locked === null || resurrection_motd_context($locked) !== resurrection_motd_context($row)) throw new DomainException('Item changed.');
		db_query("DELETE FROM " . db_prefix("motd") . " WHERE motditem=?", true, [$id]);
	});
	header("Location: motd.php");
	exit();
}

?>
