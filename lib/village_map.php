<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
require_once __DIR__ . '/../src/Ui/Art.php';
/**
 * The village's page (Maintenance task 56, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "The village's map" and
 * "In the square"): its menu as a map in the page's card, and its own words under the map.
 *
 * The map is made of the page's own navs. village.php and the modules add them with addnav(), as they always did, and
 * buildnavs() (lib/output.php) builds each once and in its place, so each has the key, the address, the entry in allowednavs,
 * the translation, the colors and the blocks it has in a menu; here they are only put in another order. The markup is this
 * file's, not the template's, so that a host's own copy of an older template has the map too.
 */

/** The forest's address, the gold button's. */
const RESURRECTION_MAP_FOREST = 'forest.php';

/** The places, in the map's order: the address of each one's link, and what the place is for (resurrection_map_line() changes some). */
const RESURRECTION_MAP_PLACES = [
	'runmodule.php?module=cities&op=travel' => '',
	'healer.php?return=village.php' => 'Get your wounds seen to',
	'weapons.php' => 'Buy a weapon',
	'armor.php' => 'Buy armor',
	'bank.php' => 'Keep your gold safe',
	'train.php' => 'Challenge your master',
	'inn.php' => 'Drinks, gossip, a room',
	'stables.php' => 'Buy a mount',
	'pvp.php' => 'Find them asleep',
	'mercenarycamp.php' => 'Hire a companion',
	'clan.php' => 'Join or start a clan',
	'gypsy.php' => 'Talk to the dead',
	'runmodule.php?module=gallery' => 'Buy a portrait',
	'runmodule.php?module=haberdasher' => 'Buy a hat',
	'lodge.php' => 'Spend your points',
	'gardens.php' => 'Stroll and talk',
	'rock.php' => 'Just a rock. Probably.',
];

/** The quiet links under the places, in their order; the last one of all is RESURRECTION_MAP_LOGOUT. */
const RESURRECTION_MAP_QUIET = ['news.php', 'runmodule.php?module=criersboard', 'list.php', 'hof.php', 'petition.php?op=faq', 'prefs.php'];
const RESURRECTION_MAP_LOGOUT = 'login.php?op=logout';

/** What the map calls three of the game's links, whose own words were a menu's. */
const RESURRECTION_MAP_NAMES = [
	RESURRECTION_MAP_FOREST => 'The Forest',
	'petition.php?op=faq' => 'New Player Help',
	RESURRECTION_MAP_LOGOUT => 'Log Out and Sleep in the Fields',
];

/** The heading village.php puts the staff's links under. */
const RESURRECTION_MAP_STAFF = 'Superuser';

/** The codes appoencode() makes a color of. */
const RESURRECTION_COLOR_CODES = '1234567~!@#$%^&)eEgGjJkKlLmMpPqQRTtVvxXyY';

/**
 * The map: print what this returns where it goes. $quiet are the headings whose links are the quiet ones, as addnav() took
 * them. It is made when the page is (resurrection_made_last()), so a link a module adds after it is on it too. A page on
 * which it was never printed, an event's that is still going, keeps its menu.
 *
 * @param array<array-key, mixed> $quiet
 */
function resurrection_village_map(array $quiet): string {
	return resurrection_made_last(static function (): void {
		// buildnavs() hands its navs over instead of making a menu of them.
		$GLOBALS['resurrection_nav_map'] = [];
	}, static fn (): string => resurrection_village_map_html($quiet));
}

/**
 * The map's links as buildnavs() handed them over, each in its part of the map. Of two links to one address the first is the
 * game's; the other is a module's.
 *
 * @param array<array-key, mixed> $quiet
 * @return array{forest: ?array<string, mixed>, places: array<string, array<string, mixed>>, others: list<array<string, mixed>>, quiet: list<array<string, mixed>>, staff: list<array<string, mixed>>, heading: string, lines: string}
 */
function resurrection_village_map_parts(array $quiet): array {
	global $resurrection_nav_map;
	$headings = array_map(static fn (mixed $heading): string => is_array($heading) ? '!array!' . serialize($heading) : (string)$heading, array_values($quiet));
	$parts = ['forest' => null, 'places' => [], 'others' => [], 'quiet' => [], 'staff' => [], 'heading' => '', 'lines' => ''];
	$known = $more = [];
	foreach (is_array($resurrection_nav_map) ? $resurrection_nav_map : [] as $group) {
		foreach ($group['navs'] as $entry) {
			// A line of text or raw HTML in the menu is no link: it stands under the quiet links as it is.
			if ($entry['made'] === null) { $parts['lines'] .= $entry['row']; continue; }
			$link = (string)$entry['nav'][1];
			if ($link === RESURRECTION_MAP_FOREST && $parts['forest'] === null) $parts['forest'] = $entry;
			elseif (isset(RESURRECTION_MAP_PLACES[$link]) && !isset($parts['places'][$link])) $parts['places'][$link] = $entry;
			elseif ((in_array($link, RESURRECTION_MAP_QUIET, true) || $link === RESURRECTION_MAP_LOGOUT) && !isset($known[$link])) $known[$link] = $entry;
			elseif ($group['section'] === RESURRECTION_MAP_STAFF) { $parts['staff'][] = $entry; $parts['heading'] = $group['heading']; }
			elseif (in_array($group['section'], $headings, true)) $more[] = $entry;
			else $parts['others'][] = $entry;
		}
	}
	// In the map's order, not the page's.
	$parts['places'] = array_filter(array_replace(array_fill_keys(array_keys(RESURRECTION_MAP_PLACES), null), $parts['places']));
	foreach (RESURRECTION_MAP_QUIET as $link) if (isset($known[$link])) $parts['quiet'][] = $known[$link];
	$parts['quiet'] = array_merge($parts['quiet'], $more);
	if (isset($known[RESURRECTION_MAP_LOGOUT])) $parts['quiet'][] = $known[RESURRECTION_MAP_LOGOUT];
	return $parts;
}

/** @param array<array-key, mixed> $quiet */
function resurrection_village_map_html(array $quiet): string {
	global $session, $resurrection_nav_map;
	if (empty($resurrection_nav_map)) return '';
	$parts = resurrection_village_map_parts($quiet);
	tlschema('village');
	$html = '';
	if ($parts['forest'] !== null) {
		$made = $parts['forest']['made'];
		$words = '<span class="rz-two"><b>' . resurrection_map_name($parts['forest']) . '</b> <small>' . resurrection_plain_text(resurrection_map_count((int)$session['user']['turns'],
			'No forest fights left today', '1 forest fight left today', '%s forest fights left today')) . '</small></span>';
		$html .= $made['button'] . resurrection_template_part('next', ['ways' => resurrection_next_link($made['link'], $made['key'], $words, true)]);
	}
	$tiles = '';
	foreach ($parts['places'] as $link => $entry) $tiles .= resurrection_map_tile($entry, resurrection_map_line($link));
	foreach ($parts['others'] as $entry) $tiles .= resurrection_map_tile($entry);
	if ($tiles !== '') $html .= '<ul class="rz-places">' . $tiles . '</ul>';
	if ($parts['quiet'] !== []) $html .= resurrection_map_links($parts['quiet']);
	if ($parts['staff'] !== []) $html .= '<div class="rz-map-staff">' . $parts['heading'] . resurrection_map_links($parts['staff']) . '</div>';
	if ($parts['lines'] !== '') $html .= '<div class="rz-map-lines">' . $parts['lines'] . '</div>';
	tlschema();
	// The menu's own label, as the template's navstart part has it.
	return '<nav class="rz-map" id="rz-map" aria-label="Navigation">' . $html . '</nav>';
}

/**
 * One place: its small picture with the key on it, its name, and what it is for. A link whose page has no small picture is
 * a plain tile with its name. One that is a press (resurrection_nav_press(), maintenance task 64) is the same tile as a button.
 *
 * @param array<string, mixed> $entry
 */
function resurrection_map_tile(array $entry, string $line = ''): string {
	$made = $entry['made'];
	$picture = \Resurrection\Ui\Art::small((string)$entry['nav'][1]);
	$key = $made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>';
	$art = $picture === null ? $key : '<span class="rz-place-art"><img src="' . htmlspecialchars($picture['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="'
		. $picture['width'] . '" height="' . $picture['height'] . '" loading="lazy">' . $key . '</span>';
	return '<li>' . $made['button'] . resurrection_nav_tag($made, $art . '<b>' . $made['html'] . '</b>' . ($line === '' ? '' : ' <small>' . resurrection_plain_text($line) . '</small>'),
		'rz-place' . ($picture === null ? ' rz-place-plain' : '')) . '</li>';
}

/** @param list<array<string, mixed>> $entries */
function resurrection_map_links(array $entries): string {
	$html = '';
	foreach ($entries as $entry) {
		$made = $entry['made'];
		$html .= '<li' . ($entry['nav'][1] === RESURRECTION_MAP_LOGOUT ? ' class="rz-map-leave"' : '') . '>' . $made['button'] . resurrection_nav_tag($made,
			($made['key'] === '' ? '' : '<span class="rz-key" aria-hidden="true">' . $made['key'] . '</span>') . '<span>' . resurrection_map_name($entry) . '</span>') . '</li>';
	}
	return '<ul class="rz-also">' . $html . '</ul>';
}

/**
 * What the map calls a link, as HTML: the link's own words, or RESURRECTION_MAP_NAMES' for the game's own three. Where a
 * host has translated the link's words and not yet these, the link's.
 *
 * @param array<string, mixed> $entry
 */
function resurrection_map_name(array $entry): string {
	$words = RESURRECTION_MAP_NAMES[(string)$entry['nav'][1]] ?? '';
	if ($words === '') return $entry['made']['html'];
	$said = translate_inline($words);
	$own = is_string($entry['nav'][0]) ? $entry['nav'][0] : '';
	if ($said === $words && $own !== '' && translate_inline($own) !== $own) return $entry['made']['html'];
	return resurrection_plain_text($said);
}

/** A count in words that are right for none, one and many, translated; $many has the number's place. */
function resurrection_map_count(int $count, string $none, string $one, string $many): string {
	if ($count < 1) return translate_inline($none);
	if ($count === 1) return translate_inline($one);
	return (string)\Resurrection\Compatibility\LegacySprintf::format(translate_inline($many), [number_format($count)]);
}

/** What a place is for, translated: the words that are true for this game and this player. */
function resurrection_map_line(string $link): string {
	global $session;
	$user = $session['user'];
	switch ($link) {
	case 'runmodule.php?module=cities&op=travel':
		// The character panel's own count, which the module gave it.
		$left = getcharstat_value('Personal Info', 'Free Travel');
		return is_numeric($left) ? resurrection_map_count((int)$left, 'No free trips left today', '1 free trip left today', '%s free trips left today') : '';
	case 'train.php':
		// At level 15 no master is left, as the yard itself says.
		if ((int)$user['level'] >= 15) return translate_inline('Nothing left but memories');
		break;
	case 'inn.php':
		if (!is_module_active('drinks')) return translate_inline('Gossip and a room');
		break;
	case 'clan.php':
		if ((int)$user['clanid'] > 0 && (int)$user['clanrank'] > CLAN_APPLICANT) return translate_inline('Meet your clan');
		break;
	case 'lodge.php':
		// A player with no point is stopped at its door, as the lodge itself has it (maintenance task 66).
		if ((int)($user['donation'] ?? 0) <= 0 && !($user['superuser'] & SU_EDIT_COMMENTS)) return translate_inline('See how to get in');
		// One who gets in and has no point left to spend is not told to spend them (maintenance task 87b).
		if ((int)($user['donation'] ?? 0) - (int)($user['donationspent'] ?? 0) <= 0) return translate_inline('See what points buy');
		break;
	}
	return translate_inline(RESURRECTION_MAP_PLACES[$link]);
}

/**
 * Words of the village's as output() would say them, translated in the current namespace, but in the page's text color and
 * without the empty lines around them. The translation is looked up first, so that a host's is found.
 *
 * $said is a text, or a text and its values as output() takes them. With $whole (the village's text) every color in it
 * goes, its values' too. Without it (the clock, the newest player, the line to the talk) the color the line begins with goes,
 * wherever it comes back, and a value keeps its own; a line that begins with none began, in 1.1.2, in the color the words
 * before it ended with, $color. $color is then what these end with.
 *
 * @param string|array<array-key, mixed> $said
 * @param list<mixed> $values
 * @return array{button: string, words: string} the translator's T link, and the words with their codes
 */
function resurrection_village_words(string|array $said, array $values, string &$color, bool $whole = false): array {
	if (is_array($said)) { $values = array_values($said); $said = array_shift($values); }
	if (is_bool($said)) {
		// output()'s other form: true, a namespace, the text, its values.
		$schema = (string)array_shift($values);
		$words = (string)translate(array_shift($values), $schema);
	} else $words = (string)translate($said);
	$button = (string)tlbutton_pop();
	$codes = '`([' . preg_quote(RESURRECTION_COLOR_CODES . '0', '/') . '])';
	preg_match('/\A(?:\s|`[^`])*/', $words, $start);
	$first = preg_match_all('/' . $codes . '/', $start[0], $found) > 0 ? end($found[1]) : $color;
	$all = preg_match_all('/``|' . $codes . '/', $words, $found) > 0 ? array_filter($found[1], static fn (string $code): bool => $code !== '') : [];
	$color = $all === [] ? $color : end($all);
	if (!$whole) {
		$rest = substr($words, strlen($start[0]));
		if ($first !== '' && $first !== '0') $rest = preg_replace_callback('/`(.)/s', static fn (array $code): string => $code[1] === $first ? '`0' : $code[0], $rest);
		$words = preg_replace('/' . $codes . '/', '', $start[0]) . $rest;
	}
	if ($values !== []) $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $values);
	if ($whole) $words = resurrection_village_plain($words);
	return ['button' => $button, 'words' => (string)preg_replace('/\A(?:`n|\s)+|(?:`n|\s)+\z/', '', $words)];
}

/** A text without its colors; its other codes, a line's end, the middle and bold, stay. */
function resurrection_village_plain(string $words): string {
	return (string)preg_replace_callback('/`(.)/s', static fn (array $code): string => strpos(RESURRECTION_COLOR_CODES . '0', $code[1]) === false ? $code[0] : '', $words);
}

/** The village's text without a first line of its own that is the page's title word for word. */
function resurrection_village_untitled(string $words, string $title): string {
	if (preg_match('/\A((?:`[bic]|\s)*)([^`]+)((?:`[bicn]|\s)+)(?=.)/s', $words, $line) !== 1 || trim($line[2]) !== trim(full_sanitize($title)) || trim($title) === '') return $words;
	// Only a line that ends what it began, or the rest of the text would lose the middle or its bold.
	foreach (['`b', '`i', '`c'] as $code) if (substr_count($line[1] . $line[3], $code) % 2 !== 0) return $words;
	return substr($words, strlen($line[0]));
}

/**
 * One of the village's lines, on the page: a block of its own, $more after its words.
 *
 * @param array{button: string, words: string} $said resurrection_village_words()'s
 */
function resurrection_village_line(array $said, string $more = ''): void {
	if ($said['words'] === '' && $more === '') return;
	rawoutput('<div class="rz-sight-line">' . $said['button'] . resurrection_nav_label(holidayize($said['words'], 'output')) . $more . '</div>');
}

/**
 * What the hooks $run runs print, kept out of the page for now, without the empty lines around it. Its colors stay, and one
 * it leaves open ends with it.
 */
function resurrection_village_heard(callable $run): string {
	global $output;
	output_notl('`0');
	$before = (string)$output;
	$run();
	output_notl('`0');
	if (!str_starts_with((string)$output, $before)) return '';
	$heard = substr((string)$output, strlen($before));
	$output = $before;
	return (string)preg_replace('/\A(?:\s|<br\s*\/?>)+|(?:\s|<br\s*\/?>)+\z/i', '', $heard);
}

/** What a hook printed, in its place among the village's lines. */
function resurrection_village_module(string $heard): void {
	if ($heard !== '') rawoutput('<div class="rz-sight-module">' . $heard . '</div>');
}

/**
 * A place's parting line (Maintenance task 67: Thornquill's Gallery's Odile; approved by Jim on 2026-12-22): leaving answers
 * with a redirect to the village, and the line stands over the village's map there, once. It is kept for the request right
 * after this one and no other, so a page that shows something else first (an event, a new day, death, another page) drops it.
 * The dead go to the Shades, with no line.
 *
 * $text is the line as output() takes it, in English, and $schema the namespace it is translated in, where it is shown.
 */
function resurrection_village_leave(string $text, string $schema): never {
	global $session;
	require_once __DIR__ . '/redirect.php';
	if (empty($session['user']['alive'])) redirect('shades.php');
	$_SESSION['village_parting'] = ['text' => $text, 'schema' => $schema, 'request' => (int)($session['counter'] ?? 0) + 1];
	redirect('village.php');
	exit; // redirect() always exits; this states it for the never return type.
}

/** The parting line kept for this request, in the page's text color, or nothing. It is forgotten as it is taken. */
function resurrection_village_parting(): string {
	global $session;
	$kept = $_SESSION['village_parting'] ?? null;
	unset($_SESSION['village_parting']);
	if (!is_array($kept) || ($kept['request'] ?? null) !== (int)($session['counter'] ?? 0)) return '';
	tlschema((string)$kept['schema']);
	$words = (string)translate((string)$kept['text']);
	$button = (string)tlbutton_pop();
	tlschema();
	return '<p class="rz-parting">' . $button . resurrection_appoencode_closed(holidayize(resurrection_village_plain($words), 'output')) . '</p>';
}
