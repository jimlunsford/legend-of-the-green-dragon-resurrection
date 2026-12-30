<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
// Maintenance task 82: the page, what a word may be and what a try says are lib/word_pages.php's.
require_once("lib/word_pages.php");

check_su_access(SU_EDIT_COMMENTS);

tlschema("badword");

require_once("lib/superusernav.php");
superusernav();

/**
 * The words of one of the filter's two lists ('nasty', or 'good' for those always allowed), as 1.1.2 stored them: the first row's, with a space between two.
 * @return list<string>
 */
function resurrection_badword_list(string $type, bool $lock = false): array {
	$rows = db_query("SELECT words FROM " . db_prefix("nastywords") . " WHERE type=?" . ($lock ? " FOR UPDATE" : ""), true, [$type]);
	return array_values(array_filter(explode(" ", (string)($rows[0]['words'] ?? "")), static fn (string $word): bool => $word !== ''));
}

/**
 * "Add" and "Remove". One word goes into a list, or out of it, as the list is now, under its lock: another staff member's word that came or went since the
 * page was opened stays so. 1.1.2 rewrote a list on any request, in two statements, and until maintenance task 82 a list that had changed was refused.
 */
function resurrection_badword_press(string $type, bool $adds): never {
	resurrection_content_require_form('the word lists', RESURRECTION_WORDS_WAY);
	resurrection_require_post();
	try {
		$typed = resurrection_word_sent('word');
	} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the word lists', RESURRECTION_WORDS_WAY); }
	$scope = 'badword-' . $type;
	$made = resurrection_editor_made($scope, RESURRECTION_WORDS_WAY);
	$word = resurrection_word_stored($type, $typed);
	$why = resurrection_word_wrong($type, $adds, $word, resurrection_badword_list($type));
	if ($why === '') {
		resurrection_content_spend($scope, $made, RESURRECTION_WORDS_WAY);
		try {
			$why = resurrection_player_mutation(static function () use ($type, $adds, $word): string {
				$words = resurrection_badword_list($type, true);
				$why = resurrection_word_wrong($type, $adds, $word, $words);
				if ($why !== '') return $why;
				$joined = implode(" ", resurrection_word_applied($type, $adds, $word, $words));
				db_query("DELETE FROM " . db_prefix("nastywords") . " WHERE type=?", true, [$type]);
				db_query("INSERT INTO " . db_prefix("nastywords") . " (words,type) VALUES (?,?)", true, [$joined, $type]);
				return '';
			});
		} catch (Throwable $error) { resurrection_content_failure($error, 'the word lists', RESURRECTION_WORDS_WAY); }
	}
	if ($why !== '') resurrection_word_page(resurrection_badword_list('nasty'), resurrection_badword_list('good'), ['wrong' => $type, 'why' => $why, 'typed' => $typed]);
	invalidatedatacache($type === "good" ? "goodwordlist" : "nastywordlist");
	resurrection_editor_done((string)sprintf_translate($adds ? 'Added: %s.' : 'Removed: %s.', resurrection_word_shown($word)), 'badword.php');
}

try {
	$op = \Resurrection\Http\Input::choice($_GET, 'op', ['', 'test', 'find', 'add', 'remove', 'addgood', 'removegood'], '');
} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the word lists', RESURRECTION_WORDS_WAY); }

if ($op === 'add' || $op === 'remove') resurrection_badword_press('nasty', $op === 'add');
if ($op === 'addgood' || $op === 'removegood') resurrection_badword_press('good', $op === 'addgood');
$answer = [];
if ($op !== '') {
	// "Try" and "Find" write nothing. Each is a POST, so that what was typed stays out of the address.
	resurrection_content_require_form('the word lists', RESURRECTION_WORDS_WAY);
	resurrection_require_post();
	try {
		$answer = $op === 'test' ? ['tried' => resurrection_word_sent('word')] : ['find' => resurrection_word_sent('find')];
	} catch (InvalidArgumentException $error) { resurrection_content_failure($error, 'the word lists', RESURRECTION_WORDS_WAY); }
}
resurrection_word_page(resurrection_badword_list('nasty'), resurrection_badword_list('good'), $answer);
