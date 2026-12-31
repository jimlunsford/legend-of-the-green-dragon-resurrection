<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The battle screen (Phase 5 task 10, docs/history/phase-5/PHASE5-TASK10-BATTLE-COMMENTARY-20261031.md; maintenance task
 * 52, docs/UI-DESIGN-SPEC.md, "The fight page").
 *
 * battle.php and the combat routes print as they always did; this file sorts what they print into the screen's parts
 * and page_footer() puts them back in this order, on every page with a fight:
 *
 *  1. the fighter cards, your side and theirs: the player and the companions that take part, then each foe, with their
 *     hitpoint bars and what this request changed (show_enemies() registers the foes);
 *  2. the bar: Fight (the one primary) and Run (resurrection_battle_action('main', ...)), and right under it automatic
 *     fighting, one row (resurrection_battle_automatic()), in one place every round;
 *  3. this round's lines: what the page printed before the fight, the lines before the first round, then an ordered
 *     list, one item per round, each line a row;
 *  4. the result block: what was printed after the last round (victory or defeat, gold, experience, gems, death), then
 *     what to do next (resurrection_battle_next());
 *  5. the other actions, each a labelled group of secondary buttons: the special abilities, the superuser actions.
 *
 * A win or a loss that forestvictory() or forestdefeat() words (maintenance task 53: the forest, the road, a module's
 * fight) has its result over this round's lines: the cards, the result, what to do next, the lines, the other actions.
 *
 * What a route prints after resurrection_battle_close() comes last. Until maintenance task 52 the groups stood between
 * the bar and the lines, and what the page printed before the fight over the cards; until maintenance task 89b automatic
 * fighting stood under the lines with them, more than a phone's screen down after 10 rounds.
 */

require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/../src/Ui/Art.php';

$resurrection_battle = null;

/**
 * Starts the battle screen on this page, once: what the page printed so far is kept before it, and the page buffer
 * starts empty for what the fight prints.
 */
function resurrection_battle_open(): void {
	global $resurrection_battle, $output;
	if ($resurrection_battle !== null) return;
	$resurrection_battle = array(
		'prefix'=>(string)$output, 'phase'=>'after', 'intro'=>'', 'rounds'=>array(), 'tail'=>'',
		'enemies'=>null, 'fight'=>'', 'before'=>null, 'after'=>'', 'end'=>null, 'actions'=>array(), 'notes'=>array(), 'targets'=>array(),
		'victory'=>false, 'defeat'=>false, 'outcome'=>null, 'next'=>'',
	);
	$output = '';
}

/** Moves what the page buffer holds to the part of the screen the fight is in, and empties the buffer. */
function resurrection_battle_flush(): void {
	global $resurrection_battle, $output;
	if ($resurrection_battle === null) return;
	$phase = $resurrection_battle['phase'];
	if (is_int($phase)) $resurrection_battle['rounds'][$phase] .= (string)$output;
	elseif ($phase === 'skip') { /* A second battle on one page: its opening lines are already shown. */ }
	else $resurrection_battle[$phase] .= (string)$output;
	$output = '';
}

/**
 * The foes the cards show (show_enemies(), and battle.php after its rounds). The last call wins.
 *
 * @param array<int|string, array<string, mixed>> $enemies
 */
function resurrection_battle_enemies(array $enemies): void {
	global $resurrection_battle, $options;
	resurrection_battle_open();
	$resurrection_battle['enemies'] = $enemies;
	// The fight's type picks each foe's portrait (Phase 5 task 14) and what its fighters lose, hit points or soul: battle.php's
	// $options, as the route stored them; a route that only shows a stored fight sets them from it.
	$resurrection_battle['fight'] = is_array($options ?? null) && is_string($options['type'] ?? null) ? $options['type'] : '';
}

/**
 * Each fighter's hitpoints now, by its place: the player's, each foe's and each companion's that takes part. battle.php's
 * rounds work on these; a card shows what a request's rounds changed.
 *
 * @param array<array-key, mixed>|null $enemies
 * @return array{you: float, foes: array<array-key, float>, companions: array<array-key, float>}
 */
function resurrection_battle_hitpoints(?array $enemies): array {
	global $session, $companions;
	$now = array('you'=>(float)($session['user']['hitpoints'] ?? 0), 'foes'=>array(), 'companions'=>array());
	foreach ($enemies ?? array() as $place=>$enemy) if (is_array($enemy)) $now['foes'][$place] = (float)($enemy['creaturehealth'] ?? 0);
	foreach (is_array($companions) ? $companions : array() as $place=>$companion) {
		if (is_array($companion)) $now['companions'][$place] = (float)($companion['hitpoints'] ?? 0);
	}
	return $now;
}

/** battle.php begins: what it prints before its first round opens the log. */
function resurrection_battle_begin(): void {
	global $resurrection_battle;
	resurrection_battle_open();
	resurrection_battle_flush();
	$resurrection_battle['phase'] = $resurrection_battle['rounds'] === array() ? 'intro' : 'skip';
}

/**
 * battle.php has printed what a skill or a new target said, before the encounter lines: it is held back and follows
 * them (resurrection_battle_release()), so the log opens with "You have encountered ...".
 */
function resurrection_battle_hold(): void {
	global $resurrection_battle;
	if ($resurrection_battle === null) return;
	resurrection_battle_flush();
	$resurrection_battle['held'] = $resurrection_battle['phase'] === 'intro' ? $resurrection_battle['intro'] : '';
	if ($resurrection_battle['phase'] === 'intro') $resurrection_battle['intro'] = '';
}

/** The held lines follow the encounter lines. */
function resurrection_battle_release(): void {
	global $resurrection_battle, $output;
	if ($resurrection_battle === null) return;
	$output .= $resurrection_battle['held'] ?? '';
	$resurrection_battle['held'] = '';
	resurrection_battle_flush();
}

/** battle.php starts a round: one more item in the log. The request's first one finds each fighter as it stood before. */
function resurrection_battle_round(): void {
	global $resurrection_battle, $enemies;
	if ($resurrection_battle === null) return;
	resurrection_battle_flush();
	$resurrection_battle['before'] ??= resurrection_battle_hitpoints(is_array($enemies) ? $enemies : null);
	$resurrection_battle['rounds'][] = '';
	$resurrection_battle['phase'] = count($resurrection_battle['rounds']) - 1;
}

/**
 * battle.php's rounds are over: what follows is the result. The cards show the fighters as they stand here, before a win or
 * a loss heals, revives or takes anyone (a master's lesson, the mushrooms, a companion that leaves after the fight).
 */
function resurrection_battle_rounds_end(bool $victory, bool $defeat): void {
	global $resurrection_battle, $newenemies, $companions, $session;
	if ($resurrection_battle === null) return;
	if ($resurrection_battle['before'] !== null) {
		$resurrection_battle['end'] = resurrection_battle_hitpoints(is_array($newenemies) ? $newenemies : null)
			+ array('party'=>is_array($companions) ? $companions : array(), 'level'=>$session['user']['level'] ?? 1, 'max'=>$session['user']['maxhitpoints'] ?? 0);
	}
	resurrection_battle_flush();
	$resurrection_battle['phase'] = 'after';
	$resurrection_battle['victory'] = $resurrection_battle['victory'] || $victory;
	$resurrection_battle['defeat'] = $resurrection_battle['defeat'] || $defeat;
}

/**
 * Ends the result block: what the route prints next (the graveyard's page, the Dragon's epilogue form) follows the
 * battle screen as ordinary page content. Nothing on a page without a battle screen.
 */
function resurrection_battle_close(): void {
	global $resurrection_battle;
	if ($resurrection_battle === null) return;
	resurrection_battle_flush();
	$resurrection_battle['phase'] = 'tail';
}

/**
 * What to do next, HTML (maintenance task 53: the searches, the ways on from a loss): on a page with a battle screen it
 * stands under the result, whenever it is printed; on any other page it stands here, and a color the page's words left
 * open ends before it.
 */
function resurrection_battle_next(string $html): void {
	global $resurrection_battle;
	if ($resurrection_battle !== null) {
		$resurrection_battle['next'] .= $html;
		return;
	}
	output_notl('`0');
	rawoutput($html);
}

/**
 * On the page of a fight that has just ended, places of this page's menu where Fight and Run stood, over a phone's tabs
 * (maintenance task 53). Each is a nav as addnav() took it, with its words, and an address the page allows. Above a phone
 * the menu alone has them. Only places that cost nothing: a tap too many on Fight or Run lands on one.
 *
 * @param list<array<array-key, mixed>> $navs
 */
function resurrection_battle_places(array $navs): void {
	resurrection_battle_next(resurrection_made_last(static function () use ($navs): void {
		foreach ($navs as $nav) if (!is_blocked($nav[1])) addnav('', $nav[1]);
	}, static function () use ($navs): string {
		global $session;
		$links = '';
		foreach ($navs as $nav) {
			if (is_blocked($nav[1]) || empty($session['allowednavs'][$nav[1]])) continue;
			$links .= resurrection_template_part('placelink', array('link'=>htmlspecialchars($nav[1], ENT_QUOTES, 'UTF-8'),
				'text'=>htmlspecialchars(resurrection_nav_words($nav), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
		}
		return $links === '' ? '' : resurrection_template_part('placebar', array('links'=>$links));
	}));
}

/**
 * A win's or a loss's own words begin (maintenance task 53; forestvictory() and forestdefeat(), lib/forestoutcomes.php).
 * They print as they always did, with a heading where each stands (resurrection_outcome_heading()), until
 * resurrection_outcome_end(). On a page with a battle screen they are its result block, with what a module printed after
 * the last round; on a page with none, a box of their own where they were printed.
 */
function resurrection_outcome_begin(): void {
	global $output, $nestedtags, $resurrection_battle, $resurrection_outcome;
	$resurrection_outcome = null;
	if (($resurrection_battle['phase'] ?? null) === 'after') return;
	// A color the page left open ends here; the words have colors of their own.
	output_notl('`0');
	$resurrection_outcome = array('page'=>(string)$output, 'tags'=>$nestedtags);
	$output = '';
	$nestedtags = array();
}

/** A heading among a win's or a loss's words: plain text, already translated. */
function resurrection_outcome_heading(string $headline): void {
	global $resurrection_outcome_heads;
	$resurrection_outcome_heads[] = $headline;
	rawoutput('<!--rz-outcome-'.array_key_last($resurrection_outcome_heads).'-->');
}

/**
 * The words end: with what was gained or lost, they are the answer (resurrection_answer_html(), lib/what_happened.php).
 * Nothing when the page takes no output (set_block_new_output()).
 *
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_outcome_end(array $gains, bool $lost): void {
	global $output, $nestedtags, $block_new_output, $resurrection_battle, $resurrection_outcome;
	if (!$lost && !$block_new_output) resurrection_answer_opens();
	if ($resurrection_outcome === null) {
		if (!$block_new_output) $resurrection_battle['outcome'] = array('gains'=>$gains, 'lost'=>$lost);
		return;
	}
	$printed = (string)$output;
	$output = $resurrection_outcome['page'];
	$nestedtags = $resurrection_outcome['tags'];
	$resurrection_outcome = null;
	if (!$block_new_output) rawoutput(resurrection_outcome_html($printed, $gains, $lost));
}

/**
 * The answer made of a win's or a loss's printed words: each heading with its lines, every line in the order it was
 * printed. A line from before the first heading (a module's, as the fight ended) stands under it.
 *
 * @param list<array{0: string, 1: string, 2: string}> $gains
 */
function resurrection_outcome_html(string $printed, array $gains, bool $lost): string {
	global $resurrection_outcome_heads;
	$pieces = preg_split('/<!--rz-outcome-(\d+)-->/', $printed, -1, PREG_SPLIT_DELIM_CAPTURE) ?: array('');
	$early = resurrection_battle_lines($pieces[0]);
	$parts = array();
	for ($place = 1; $place + 1 < count($pieces); $place += 2) {
		$parts[] = array((string)$resurrection_outcome_heads[(int)$pieces[$place]], array_merge($early, resurrection_battle_lines($pieces[$place + 1])));
		$early = array();
	}
	return resurrection_answer_html($parts, $gains, $lost);
}

/**
 * Everything the fight has printed so far, in print order, for the battle-victory and battle-defeat hooks' fightoutput
 * (a module reads the page as 1.1.2 printed it). With no battle screen open, the page buffer itself.
 */
function resurrection_battle_fightoutput(): string {
	global $resurrection_battle, $output;
	if ($resurrection_battle === null) return (string)$output;
	return $resurrection_battle['prefix'].$resurrection_battle['intro'].implode('', $resurrection_battle['rounds'])
		.$resurrection_battle['after'].(string)$output;
}

/**
 * One line of a round, as battle.php and lib/extended-battle.php print it: a hit, a miss or a riposte (maintenance task
 * 52). The line is in the page's text color, and the number of a hit is bold: yours, the damage you and your companions do,
 * in --accent, or theirs, the damage you and they take, in --damage. $text is translated as output() translates it, with a
 * %s for each name and the last one for the number; a name goes in as a value and keeps its own color codes, closed after it.
 *
 * @param list<mixed> $names
 */
function resurrection_battle_line(string $text, array $names, int|float|null $number = null, bool $yours = true): void {
	global $output, $block_new_output;
	if ($block_new_output) return;
	// The number's mark goes through output_notl() as two characters no text has, and becomes its element after it.
	$marks = array("\x02", "\x03");
	$values = array_map(static fn (mixed $name): string => str_replace($marks, '', (string)$name).'`0', $names);
	if ($number !== null) $values[] = $marks[0].$number.$marks[1];
	$printed = strlen((string)$output);
	// "`0" first: a color a module's line left open ends with that line.
	output_notl('`0'.translate($text), ...$values);
	$output = substr($output, 0, $printed)
		.str_replace($marks, array('<b class="rz-hit-'.($yours ? 'you' : 'foe').'">', '</b>'), substr($output, $printed));
}

/**
 * A line a fight prints itself, as output() prints it, in the page's text color (maintenance task 83; 1.1.2 gave each a
 * color): who strikes first, what a win brings, what a loss takes. $text is looked up as it is written, codes and all, so a
 * host's translation still finds it; then its color codes go, the translation's too, and its bold, middle and line ends
 * stay. Each of $values, a name, a number or words of a module's, keeps its own color codes, closed after it. No color
 * runs into the line or out of it. It prints where output() does, with a battle screen on the page or none.
 */
function resurrection_battle_say(string $text, mixed ...$values): void {
	global $block_new_output;
	if ($block_new_output) return;
	require_once __DIR__ . '/village_map.php';
	$values = array_map(static fn (mixed $value): mixed => is_string($value) && str_contains($value, '`') ? $value.'`0' : $value, $values);
	output_notl('`0'.resurrection_village_plain((string)translate($text)).'`0', ...$values);
}

/**
 * One of the fight's action forms: it joins the bar, 'main' (Fight, then Run, one way out of the round beside it), the row
 * right under it, 'auto' (automatic fighting), or a group under the lines: 'special' (special abilities) or 'other'
 * (superuser actions). A button takes a key with resurrection_button_key(), and a form of the screen is sent once from a
 * page (assets/ui/behaviors.js).
 */
function resurrection_battle_action(string $group, string $html): void {
	global $resurrection_battle;
	resurrection_battle_open();
	$resurrection_battle['actions'][$group][] = $html;
}

/** Text beside a group's heading (the specialty's uses left). */
function resurrection_battle_note(string $group, string $text): void {
	global $resurrection_battle;
	resurrection_battle_open();
	$resurrection_battle['notes'][$group] = $text;
}

/** The form that turns you to the foe at this place in the list, on that foe's card (maintenance task 52). */
function resurrection_battle_target(int|string $place, string $html): void {
	global $resurrection_battle;
	resurrection_battle_open();
	$resurrection_battle['targets'][$place] = $html;
}

/**
 * The automatic rounds a fight offers now (1.1.2's lib/fightnav.php), by what each sends: its words, in English. The rounds
 * to the end are for a player who can run from the fight ($flee) only with "Always", and for one who can't also with "Only
 * when the player cannot run"; against more than one foe who stands ($standing) the words say how far they go.
 *
 * @return array<string, string> 'five', 'ten' and 'full', those there are
 */
function resurrection_battle_automatic(bool $flee, int $standing = 1): array {
	if (!getsetting('autofight', 0)) return array();
	$offers = array('five'=>'For 5 Rounds', 'ten'=>'For 10 Rounds');
	$full = getsetting('autofightfull', 0);
	if ($flee ? $full == 1 : $full) $offers['full'] = $standing > 1 ? 'Until current enemy dies' : 'Until End';
	return $offers;
}

/** Whether a fight takes the rounds a form sent ('' for a round alone): only what it offers (maintenance task 89b). */
function resurrection_battle_takes(string $rounds, bool $flee): bool {
	return $rounds === '' || isset(resurrection_battle_automatic($flee)[$rounds]);
}

/**
 * What a fight's form puts in its button's tag, by what it does: in the bar its key, the same in every fight, F for Fight and
 * R for Run; on automatic fighting 5, 0 for ten rounds and U for the end (1.1.2: 5, 1 and U; 1 to 4 are the abilities' since
 * maintenance task 52); in a form outside the screen, one that begins a fight, that it goes once (the screen's forms all do).
 */
function resurrection_battle_attributes(string $group, string $does): string {
	if ($group === '') return resurrection_button_once();
	$keys = array('main'=>array('fight'=>'F', 'run'=>'R'), 'auto'=>array('five'=>'5', 'ten'=>'0', 'full'=>'U'));
	return resurrection_button_key($keys[$group][$does] ?? '');
}

/**
 * A special ability's button, its name over what it costs, "1 use" or "2 uses" (maintenance task 52; "Regeneration (1)"
 * until then). $label is the ability's name, already translated.
 */
function resurrection_battle_ability(string $label, int $cost): string {
	tlschema('battle');
	$uses = $cost === 1 ? translate_inline('1 use') : sprintf_translate('%s uses', $cost);
	tlschema();
	return resurrection_template_part('daytwo', array('text'=>htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
		'note'=>htmlspecialchars($uses, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
}

/** A form's button class: the one primary action (Fight) and every other, secondary. */
function resurrection_battle_button(bool $primary = false): string {
	return resurrection_button_class($primary);
}

/**
 * HTML split into its lines at each <br>, each line balanced: a tag open at a line break is closed at its end and
 * opened again at the start of the next line, a closing tag with nothing open is dropped. Lines with no text are left
 * out. With $split false, the whole HTML as one balanced piece.
 *
 * @return list<string>
 */
function resurrection_battle_lines(string $html, bool $split = true): array {
	static $void = array('br'=>1, 'img'=>1, 'input'=>1, 'hr'=>1, 'meta'=>1, 'link'=>1, 'wbr'=>1, 'area'=>1, 'source'=>1, 'col'=>1);
	$lines = array();
	/** @var list<array{0: string, 1: string}> $stack the open tags: name, and the tag as written */
	$stack = array();
	$line = '';
	foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: array() as $piece) {
		if ($piece[0] !== '<') { $line .= $piece; continue; }
		if ($split && preg_match('/^<br\b[^>]*>$/i', $piece)) {
			$lines[] = $line.resurrection_battle_closing($stack);
			$line = resurrection_battle_reopening($stack);
			continue;
		}
		if (preg_match('/^<\/([a-z][a-z0-9]*)/i', $piece, $m)) {
			$name = strtolower($m[1]);
			$found = -1;
			for ($i = count($stack) - 1; $i >= 0; $i--) if ($stack[$i][0] === $name) { $found = $i; break; }
			if ($found < 0) continue;
			while (count($stack) > $found) { $open = array_pop($stack); $line .= '</'.$open[0].'>'; }
			continue;
		}
		$line .= $piece;
		if (preg_match('/^<([a-z][a-z0-9]*)/i', $piece, $m) && !isset($void[strtolower($m[1])]) && substr($piece, -2) !== '/>') {
			$stack[] = array(strtolower($m[1]), $piece);
		}
	}
	$lines[] = $line.resurrection_battle_closing($stack);
	if (!$split) return array($lines[0]);
	$kept = array();
	foreach ($lines as $one) {
		$text = trim(str_replace(array('&nbsp;', "\xc2\xa0"), ' ', strip_tags($one, '<img><input><button><select><textarea>')));
		if ($text !== '') $kept[] = trim($one);
	}
	return $kept;
}

/**
 * The closing tags for the open tags, innermost first.
 *
 * @param list<array{0: string, 1: string}> $stack
 */
function resurrection_battle_closing(array $stack): string {
	$out = '';
	foreach (array_reverse($stack) as $open) $out .= '</'.$open[0].'>';
	return $out;
}

/**
 * The open tags as written, outermost first, to open them again on the next line.
 *
 * @param list<array{0: string, 1: string}> $stack
 */
function resurrection_battle_reopening(array $stack): string {
	$out = '';
	foreach ($stack as $open) $out .= $open[1];
	return $out;
}

/**
 * A foe's maximum hitpoints, when the game knows them: recorded when the fight started (creaturemaxhealth: the forest
 * and the Dragon, since task 10), the master's (trainingmaxhp) or the PvP victim's (pvpmaxhp) as their routes record
 * them, or a graveyard torment's ($soul), which 1.1.2 always created with the player's level × 5 + 50. Null otherwise (a
 * fight that started before task 10, an enemy a script added during the fight): the card shows the number with no bar.
 *
 * @param array<string, mixed> $enemy
 */
function resurrection_battle_foe_max(array $enemy, bool $soul): ?float {
	foreach (array('creaturemaxhealth', 'trainingmaxhp', 'pvpmaxhp') as $key) {
		if (isset($enemy[$key]) && is_numeric($enemy[$key]) && (float)$enemy[$key] > 0) return (float)$enemy[$key];
	}
	if ($soul && isset($enemy['creaturelevel']) && is_numeric($enemy['creaturelevel'])) return (float)$enemy['creaturelevel'] * 5 + 50;
	return null;
}

/** Plain text of a name or weapon with color codes, escaped for HTML. */
function resurrection_battle_plain(mixed $text): string {
	require_once __DIR__ . '/sanitize.php';
	return htmlspecialchars(trim(full_sanitize((string)$text)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * What a request's rounds changed: the whole hitpoints the card shows after them less the ones it showed before, 0 for no
 * change or none known. Hitpoints below 0 are 0 on a card, so they are here.
 */
function resurrection_battle_change(?float $before, ?float $after): int {
	if ($before === null || $after === null) return 0;
	return (int)round(max(0.0, $after)) - (int)round(max(0.0, $before));
}

/**
 * One fighter's hitpoints: "current / max" with what this request changed beside it, "−22" or "+5", over a bar when the
 * maximum is known; the piece a loss took shows on the bar in a second color. $text stands in place of the number (a
 * fallen foe's, "???"); with $bar false there is no bar.
 */
function resurrection_battle_hp(string $label, float $current, ?float $max, int $change = 0, ?string $text = null, bool $bar = true): string {
	$num = static fn (float $value): string => (string)round($value);
	$current = max(0.0, $current);
	$shown = '';
	if ($change !== 0) {
		$shown = resurrection_template_part('fightchange', array('kind'=>$change < 0 ? 'lost' : 'gained', 'text'=>($change < 0 ? '&minus;' : '+').abs($change)));
	}
	$track = '';
	if ($max !== null && $bar) {
		// The fill's class (rz-fill-0 to rz-fill-100), as the character panel's bars (Phase 6 task 3).
		$fill = static fn (float $value): string => $max > 0 ? resurrection_fill_percent($value / $max * 100) : '0';
		$track = resurrection_template_part('fightbar', array('percent'=>$fill($current),
			'was'=>$change < 0 ? resurrection_template_part('fightbarwas', array('percent'=>$fill(round($current) - $change))) : ''));
	}
	return resurrection_template_part('fighthp', array('label'=>htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
		'value'=>$text ?? $num($current).($max === null ? '' : ' / '.$num($max)), 'change'=>$shown, 'bar'=>$track));
}

/**
 * A foe's portrait on its card (Phase 5 task 14), through the template's fighterportrait part, or nothing: by the
 * fight's type, the creature's, the master's, the Green Dragon's or a PvP victim's race portrait (Art::foe()); a
 * creature with no portrait of its own gets the fallback of the type a module names through the `creatureportrait`
 * hook, or the unknown one. The alt text is the foe's name as the card shows it, its color codes dropped.
 *
 * @param array<array-key, mixed> $enemy
 */
function resurrection_battle_portrait(array $enemy, string $fight): string {
	require_once __DIR__ . '/sanitize.php';
	$alt = trim(full_sanitize((string)($enemy['creaturename'] ?? '')));
	$art = \Resurrection\Ui\Art::foe($enemy, $fight, $alt, function (array $args) { return modulehook('creatureportrait', $args); });
	return resurrection_battle_picture($art);
}

/**
 * A card's portrait, or nothing.
 *
 * @param array{src: string, alt: string, width: int, height: int}|null $art
 */
function resurrection_battle_picture(?array $art): string {
	if ($art === null) return '';
	return rtrim(templatereplace('fighterportrait', array(
		'src'=>htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8'),
		'alt'=>htmlspecialchars($art['alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
		'width'=>(string)$art['width'],
		'height'=>(string)$art['height'],
	)), "\n");
}

/** Whether the fight's fighters lose soul in place of hitpoints: a graveyard torment, whoever is alive when the page is drawn. */
function resurrection_battle_soul(): bool {
	global $resurrection_battle;
	return ($resurrection_battle['fight'] ?? '') === 'graveyard';
}

/**
 * Whether a foe still stands.
 * @param array<array-key, mixed> $enemy
 */
function resurrection_battle_stands(array $enemy): bool {
	return empty($enemy['dead']) && (float)($enemy['creaturehealth'] ?? 0) > 0;
}

/**
 * One card: a fighter's portrait, name, level and weapon, hitpoints, and on a foe's the target's mark or its button.
 *
 * @param array{kind: string, state?: string, portrait: string, mark?: string, name: string, sub?: string, hp: string, pick?: string} $card HTML
 */
function resurrection_battle_card(array $card): string {
	$sub = $card['sub'] ?? '';
	return resurrection_template_part('fightcard', array('kind'=>$card['kind'], 'state'=>$card['state'] ?? '', 'portrait'=>$card['portrait'], 'mark'=>$card['mark'] ?? '', 'name'=>$card['name'],
		'sub'=>$sub === '' ? '' : resurrection_template_part('fightsub', array('text'=>$sub)), 'hp'=>$card['hp'], 'pick'=>$card['pick'] ?? ''));
}

/** "Level 8 · Broadsword": a fighter's level and its weapon, when it uses one, as HTML. */
function resurrection_battle_sub(mixed $level, mixed $weapon): string {
	$sub = htmlspecialchars(sprintf_translate('Level %s', (int)$level), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	$weapon = resurrection_battle_plain($weapon);
	return $weapon === '' ? $sub : $sub.' &middot; <i>'.$weapon.'</i>';
}

/** Your side: the player's card, then one for each companion that takes part. */
function resurrection_battle_yours(): string {
	global $resurrection_battle, $session, $companions;
	$u = $session['user'];
	if (empty($session['loggedin']) || empty($u['loggedin'])) return '';
	$soul = resurrection_battle_soul();
	$before = $resurrection_battle['before'];
	// A fight that ended here shows the fighters as its last round left them; one that goes on, as they are.
	$end = $resurrection_battle['victory'] || $resurrection_battle['defeat'] ? $resurrection_battle['end'] : null;
	$level = $end['level'] ?? $u['level'];
	$label = $soul ? translate_inline('Soul', 'common') : translate_inline('HP', 'common');
	// A master's fight that ended leaves you whole again, as the header says: a phone shows no card of yours (maintenance task 54).
	$whole = $end !== null && $resurrection_battle['fight'] === \Resurrection\Ui\Art::FIGHT_TRAINING ? ' rz-fighter-whole' : '';
	$now = (float)($end['you'] ?? ($soul ? $u['soulpoints'] : $u['hitpoints']));
	$max = $soul ? (float)((int)$level * 5 + 50) : (float)($end['max'] ?? $u['maxhitpoints']);
	// A loss that left you dead shows you fallen, as a foe (maintenance task 83). A master's lesson leaves you alive, and a win
	// with the mushrooms is no loss.
	list($state, $text) = $end !== null && $resurrection_battle['defeat'] && empty($u['alive']) ? resurrection_battle_fallen($now, $max, $soul) : array('', null);
	$cards = resurrection_battle_card(array('kind'=>'player', 'state'=>$whole.$state, 'portrait'=>resurrection_battle_picture(resurrection_player_portrait()),
		'name'=>resurrection_battle_plain($u['name']), 'sub'=>resurrection_battle_sub($level, $soul ? '' : ($u['weapon'] ?? '')),
		'hp'=>resurrection_battle_hp($label, $now, $max, resurrection_battle_change($before['you'] ?? null, $resurrection_battle['end']['you'] ?? null), $text)));
	foreach ($end['party'] ?? (is_array($companions) ? $companions : array()) as $place=>$companion) {
		if (!is_array($companion) || !empty($companion['suspended'])) continue;
		$now = (float)($companion['hitpoints'] ?? 0);
		$max = isset($companion['maxhitpoints']) && (float)$companion['maxhitpoints'] > 0 ? (float)$companion['maxhitpoints'] : null;
		list($state, $text) = resurrection_battle_fallen($now, $max, $soul);
		$icon = \Resurrection\Ui\Art::icon('companions');
		$cards .= resurrection_battle_card(array('kind'=>'companion', 'state'=>$state,
			'portrait'=>$icon === null ? '' : resurrection_battle_picture(array('alt'=>'') + $icon),
			'name'=>resurrection_battle_plain($companion['name'] ?? $place),
			'hp'=>resurrection_battle_hp($label, $now, $max, resurrection_battle_change($before['companions'][$place] ?? null, $resurrection_battle['end']['companions'][$place] ?? null), $text)));
	}
	return $cards;
}

/**
 * What a fallen fighter's card says in place of its number: "0 / 84 · DEAD", or "DEFEATED" in the graveyard; for one that
 * stands, nothing.
 *
 * @return array{0: string, 1: string|null} the card's state class, and the text as HTML
 */
function resurrection_battle_fallen(float $health, ?float $max, bool $soul): array {
	if ($health > 0) return array('', null);
	$text = resurrection_battle_plain(translate_inline($soul ? '`7DEFEATED`0' : '`7DEAD`0'));
	return array(' rz-fighter-down', $max === null ? $text : '0 / '.round($max).' &middot; '.$text);
}

/** Their side: a card for each foe, in the fight's order. */
function resurrection_battle_theirs(): string {
	global $resurrection_battle;
	$soul = resurrection_battle_soul();
	$label = $soul ? translate_inline('Soul', 'common') : translate_inline('HP', 'common');
	$enemies = array_filter($resurrection_battle['enemies'] ?? array(), 'is_array');
	$several = count(array_filter($enemies, 'resurrection_battle_stands')) > 1;
	$cards = '';
	foreach ($enemies as $place=>$enemy) {
		$health = (float)($enemy['creaturehealth'] ?? 0);
		$max = resurrection_battle_foe_max($enemy, $soul);
		$change = resurrection_battle_change($resurrection_battle['before']['foes'][$place] ?? null, $resurrection_battle['end']['foes'][$place] ?? null);
		list($state, $text) = resurrection_battle_fallen($health, $max, $soul);
		$hidden = $text === null && !empty($enemy['hidehitpoints']);
		$mark = ''; $pick = '';
		if ($several && resurrection_battle_stands($enemy)) {
			if (!empty($enemy['istarget'])) {
				$state .= ' rz-fighter-target';
				$mark = resurrection_template_part('fightmark', array('text'=>htmlspecialchars(translate_inline('Your target'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
			} else {
				$pick = $resurrection_battle['targets'][$place] ?? '';
			}
		}
		$cards .= resurrection_battle_card(array('kind'=>'foe', 'state'=>$state, 'portrait'=>resurrection_battle_portrait($enemy, (string)$resurrection_battle['fight']),
			'mark'=>$mark, 'name'=>resurrection_battle_plain($enemy['creaturename'] ?? ''), 'sub'=>resurrection_battle_sub($enemy['creaturelevel'] ?? 0, $enemy['creatureweapon'] ?? ''),
			// "???" hides what the foe has, so it hides what it lost too.
			'hp'=>resurrection_battle_hp($label, $health, $max, $hidden ? 0 : $change, $hidden ? '???' : $text, !$hidden), 'pick'=>$pick));
	}
	return $cards;
}

/** The fighter cards, your side and theirs, as the fight left them. */
function resurrection_battle_cards(): string {
	tlschema('battle');
	$yours = resurrection_battle_yours();
	$theirs = resurrection_battle_theirs();
	tlschema();
	return $yours.$theirs === '' ? '' : resurrection_template_part('fightsides', array('yours'=>$yours, 'theirs'=>$theirs));
}

/**
 * The bar: Fight, twice as wide as Run; one button alone goes across. Right under it automatic fighting, a row of two or three
 * whose heading only a screen reader has (maintenance task 89b): on a phone, whose bar stands over the tabs, right under the
 * fighters' cards.
 */
function resurrection_battle_bar(): string {
	global $resurrection_battle;
	$buttons = $resurrection_battle['actions']['main'] ?? array();
	return ($buttons === array() ? '' : resurrection_template_part('fightmain', array('buttons'=>implode('', $buttons)))).resurrection_battle_group('auto');
}

/** The labelled groups under the lines: the special abilities, a superuser's actions. */
function resurrection_battle_groups(): string {
	return resurrection_battle_group('special').resurrection_battle_group('other');
}

/** A labelled group of buttons, or nothing where the fight has none. */
function resurrection_battle_group(string $group): string {
	global $resurrection_battle;
	if (empty($resurrection_battle['actions'][$group])) return '';
	// The headings fightnav() gave these groups as nav headings, in its translation schema.
	$title = array('special'=>'Special Abilities', 'auto'=>'Automatic Fighting', 'other'=>'`&Super user`0')[$group] ?? '';
	$note = isset($resurrection_battle['notes'][$group])
		? resurrection_template_part('fightnote', array('text'=>htmlspecialchars($resurrection_battle['notes'][$group], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))) : '';
	return resurrection_template_part('fightgroup', array('id'=>$group, 'note'=>$note, 'buttons'=>implode('', $resurrection_battle['actions'][$group]),
		'title'=>resurrection_battle_plain(translate_inline($title, 'fightnav'))));
}

/** Lines as rows of the log or the result block. */
function resurrection_battle_rows(string $html): string {
	$out = '';
	foreach (resurrection_battle_lines($html) as $line) $out .= templatereplace('battleline', array('text'=>$line));
	return $out;
}

/**
 * What the page printed before the fight ("You failed to flee your opponent!", the drink that wears off): the marks it left
 * (checkday()'s, which badnav.php reads) and its lines, which open this round's (maintenance task 52). Markup a line break
 * would cut in two (a table, a form, a list, a superuser's debug lines) stays one piece.
 *
 * @return array{0: string, 1: string}
 */
function resurrection_battle_opening(): array {
	global $resurrection_battle;
	$marks = '';
	$html = (string)preg_replace_callback('/<!--.*?-->\s*/s', static function (array $mark) use (&$marks): string { $marks .= $mark[0]; return ''; }, $resurrection_battle['prefix']);
	if (preg_match('/<(?:(?:table|form|ul|ol|dl|p|pre|section|fieldset|details|h[1-6])\b|div class=\'debug\')/i', $html) !== 1) return array($marks, resurrection_battle_rows($html));
	$whole = resurrection_battle_lines($html, false)[0];
	return array($marks, trim($whole) === '' ? '' : templatereplace('battleline', array('text'=>$whole)));
}

/** This round's lines: what the page printed before the fight, the opening lines, then one item per round. */
function resurrection_battle_log(string $opening = ''): string {
	global $resurrection_battle;
	$intro = $opening.resurrection_battle_rows($resurrection_battle['intro']);
	$rounds = '';
	tlschema('battle');
	foreach ($resurrection_battle['rounds'] as $round) {
		$rows = resurrection_battle_rows($round);
		// A round that printed nothing (a foe past its attacks) shows no item.
		if ($rows === '') continue;
		$rounds .= templatereplace('battleround', array('lines'=>$rows));
	}
	$label = translate_inline('Battle log');
	tlschema();
	if ($intro === '' && $rounds === '') return '';
	return templatereplace('battlelog', array('intro'=>$intro === '' ? '' : templatereplace('battleintro', array('lines'=>$intro)),
		'rounds'=>$rounds === '' ? '' : templatereplace('battlerounds', array('rounds'=>$rounds)),
		'label'=>htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
}

/**
 * The result block: what followed the last round, headed Victory or Defeat when the fight ended; a win or a loss that
 * forestvictory() or forestdefeat() worded is the answer (resurrection_outcome_html()).
 */
function resurrection_battle_result(): string {
	global $resurrection_battle;
	$ended = $resurrection_battle['outcome'];
	if ($ended !== null) return resurrection_outcome_html($resurrection_battle['after'], $ended['gains'], $ended['lost']);
	$rows = resurrection_battle_rows($resurrection_battle['after']);
	if ($rows === '') return '';
	if (!$resurrection_battle['victory'] && !$resurrection_battle['defeat']) return templatereplace('battleafter', array('lines'=>$rows));
	tlschema('battle');
	$title = translate_inline($resurrection_battle['victory'] ? 'Victory' : 'Defeat');
	tlschema();
	return templatereplace('battleresult', array('kind'=>$resurrection_battle['victory'] ? 'victory' : 'defeat', 'lines'=>$rows,
		'title'=>htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
}

/** Whether this page has a fight: its picture is a strip then, but for the Green Dragon's (maintenance task 52). */
function resurrection_battle_strip(): bool {
	global $resurrection_battle;
	return $resurrection_battle !== null && $resurrection_battle['fight'] !== \Resurrection\Ui\Art::FIGHT_DRAGON;
}

/**
 * page_footer(): puts the page back together when it has a battle screen: the cards, the bar with automatic fighting under it, this round's lines, the
 * result, what to do next, the other actions, then what the route printed after the battle; the result and what to do next
 * before the lines when it is the answer. Each piece is balanced, so no color or bold the fight left open runs into the
 * next.
 */
function resurrection_battle_assemble(): void {
	global $resurrection_battle, $output, $nestedtags;
	if ($resurrection_battle === null) return;
	resurrection_battle_flush();
	list($marks, $opening) = resurrection_battle_opening();
	$tail = resurrection_battle_lines($resurrection_battle['tail'], false)[0];
	$lines = resurrection_battle_log($opening);
	$result = resurrection_battle_result().$resurrection_battle['next'];
	$screen = resurrection_battle_cards().resurrection_battle_bar().($resurrection_battle['outcome'] === null ? $lines.$result : $result.$lines).resurrection_battle_groups();
	$output = $marks.templatereplace('battle', array('screen'=>$screen)).$tail;
	if (is_array($nestedtags)) foreach ($nestedtags as $key=>$open) $nestedtags[$key] = false;
	$resurrection_battle = null;
}
?>
