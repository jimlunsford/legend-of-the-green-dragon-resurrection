<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// What a search engine and a shared link get of the game (Maintenance task 88): the list of the public pages, and the head of
// a visitor's page. sitemap.php reads the list with no common.php, so this file loads nothing and needs nothing to load.

/**
 * The public pages: each page's one address, from the game's folder, and its description. The front is the folder itself; its
 * description is home's own first lines (RESURRECTION_FIRST_LINES, lib/getting_in.php). Which page a request shows
 * is resurrection_public_page()'s to say.
 */
const RESURRECTION_PUBLIC_PAGES = [
	'' => null,
	'create.php' => 'Pick a name and a password, and start playing Legend of the Green Dragon: Resurrection, a free fantasy game in your browser.',
	'news.php' => 'What happened in the realm today: who beat their master, who fell in the forest, and who slew the Green Dragon.',
	'list.php' => 'The warriors of the realm: who is playing right now, their level, their race and where they are.',
	'about.php' => "What Resurrection is, who made it, and the original game in its authors' own words.",
	'about.php?op=setup' => 'How this game is set: forest fights, game days, fights between players, the bank, the mail and how long things are kept.',
	'about.php?op=listmodules' => 'Every module this game runs, with its version and its author.',
	'about.php?op=license' => "The licenses the game is under today, and the 1.1.2 authors' own explanation of theirs.",
	'petition.php?op=faq' => 'Help for new players: a primer, questions and answers, and the way to ask the staff.',
	'petition.php?op=primer' => 'Your first day in the game: the village square, the forest, your master, dying and coming back.',
	'petition.php?op=faq1' => 'Questions and answers about playing: the Green Dragon, levels, turns, new days, emotes and colors in your name.',
	'petition.php?op=faq3' => 'Answers about cookies, errors, and being attacked while you were away.',
];

/** The picture a shared link shows: Jim's own (assets/README.md). */
const RESURRECTION_PUBLIC_PICTURE = ['file' => 'assets/brand/social-preview.png', 'width' => 1280, 'height' => 640,
	'alt' => 'The Green Dragon on her hoard.'];

/**
 * The addresses of the pages on the list; the sign-up's only while characters can be made.
 *
 * @return list<string>
 */
function resurrection_public_addresses(bool $signup): array {
	return array_values(array_filter(array_keys(RESURRECTION_PUBLIC_PAGES), static fn (string $page): bool => $signup || $page !== 'create.php'));
}

/**
 * Whether this request's page is a visitor's: nobody is signed in, and the game runs. The operator's pages (not installed, a
 * configuration that cannot be used, a database that is behind or not this version's) are none, and stay as they were: a search
 * engine that comes by during an upgrade must not be told to forget the page.
 */
function resurrection_visitor_page(): bool {
	global $session;
	return empty($session['loggedin']) && empty($session['user']['loggedin']) && !resurrection_operator_frame_active()
		&& ($GLOBALS['resurrection_database_state'] ?? null) === 'current';
}

/** A text of this file's, translated, as plain text. It prints nothing: the page may be made already. */
function resurrection_public_words(string $text, string $schema): string {
	$words = (string)translate($text, $schema);
	tlbutton_clear();
	return trim(full_sanitize($words));
}

/** The game's name, as home's title has it: what a host has translated there stands everywhere. */
function resurrection_game_name(): string {
	return resurrection_public_words('Legend of the Green Dragon: Resurrection', 'home');
}

/** The title of a visitor's page: its own first, then the game's name; once, where the page's own is that name (home). */
function resurrection_visitor_title(string $own): string {
	$own = trim(full_sanitize($own));
	$game = resurrection_game_name();
	return $own === '' || $own === $game ? $game : $own . ' | ' . $game;
}

/**
 * Text for the head: escaped, with no brace that page_footer() could take for a tag of the template's (a player's name may
 * hold one).
 */
function resurrection_head_text(string $text): string {
	return str_replace(['{', '}'], ['&#123;', '&#125;'], htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

/**
 * The page of the list this request shows, or null: judged by what the page itself read and worked out (its script's own
 * variables), never by the address alone. news.php says which day and page it shows, list.php which view, about.php and
 * petition.php which part.
 */
function resurrection_public_page(): ?string {
	if (!in_array(http_response_code(), [200, false], true)) return null;
	$script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
	// More path after the script's name (home.php/more) is no address of the page's.
	if ($script !== ($GLOBALS['SCRIPT_NAME'] ?? null)) return null;
	$op = $GLOBALS['op'] ?? null;
	$page = $GLOBALS['page'] ?? null;
	switch ($script) {
		case 'home.php': return '';
		case 'create.php': return $op === '' && resurrection_public_signup() ? $script : null;
		case 'news.php': return ($GLOBALS['offset'] ?? null) === 0 && $page === 1 ? $script : null;
		case 'list.php': return $op === '' && $page === '' ? $script : null;
		case 'about.php':
			$part = is_string($op) ? $script . '?op=' . $op : $script;
			return isset(RESURRECTION_PUBLIC_PAGES[$part]) ? $part : $script;
		case 'petition.php':
			$part = is_string($op) ? $script . '?op=' . $op : $script;
			return isset(RESURRECTION_PUBLIC_PAGES[$part]) ? $part : null;
	}
	return null;
}

/** Whether characters can be made, as create.php reads it (1 with no row). Read only: getsetting() would save the default. */
function resurrection_public_signup(): bool {
	global $settings;
	loadsettings();
	return (bool)($settings['allowcreation'] ?? 1);
}

/**
 * The Game address, or null when it is not set or not valid: resurrection_server_url()'s, which would save a missing slash at
 * its end. A visitor's page saves no setting.
 */
function resurrection_public_base(): ?string {
	global $settings;
	require_once __DIR__ . '/server_url.php';
	loadsettings();
	return resurrection_valid_server_url((string)($settings['serverurl'] ?? ''));
}

/**
 * What the head of a visitor's page says to a search engine and to whoever shows a shared link, a line each; nothing for any
 * other page. page_footer() puts it after the icons' links, so every frame has it, an older template and the safe frame too.
 *
 * On the list: the description, the page's one address and its preview. Off the list: noindex, and nothing else. An invitation
 * (referral.php) is the front's, with its own title and its own address in the preview. Every address is made from the Game
 * address alone; with none, the lines that need one are left out.
 */
function resurrection_visitor_head(): string {
	if (!resurrection_visitor_page()) return '';
	$invitation = resurrection_public_invitation();
	$page = $invitation === null ? resurrection_public_page() : '';
	if ($page === null) return "\n<meta name=\"robots\" content=\"noindex\">\n";
	if ($page === '') {
		require_once __DIR__ . '/getting_in.php';
		$description = resurrection_head_text(resurrection_public_words(RESURRECTION_FIRST_LINES, 'home'));
	} else {
		$description = resurrection_head_text(resurrection_public_words(RESURRECTION_PUBLIC_PAGES[$page], 'publicpages'));
	}
	$base = resurrection_public_base();
	$meta = static fn (string $name, string $content, string $kind = 'property'): string => "<meta $kind=\"$name\" content=\"$content\">\n";

	$head = "\n" . $meta('description', $description, 'name');
	if ($base !== null) $head .= '<link rel="canonical" href="' . resurrection_head_text($base . $page) . "\">\n";
	$head .= $meta('og:type', 'website') . $meta('og:site_name', resurrection_head_text(resurrection_game_name()))
		. $meta('og:title', resurrection_head_text((string)($GLOBALS['resurrection_visitor_title'] ?? ''))) . $meta('og:description', $description);
	if ($base !== null) {
		$picture = RESURRECTION_PUBLIC_PICTURE;
		$head .= $meta('og:url', resurrection_head_text($base . ($invitation ?? $page)))
			. $meta('og:image', resurrection_head_text($base . \Resurrection\Ui\AssetUrl::versioned($picture['file'])))
			. $meta('og:image:width', (string)$picture['width']) . $meta('og:image:height', (string)$picture['height'])
			. $meta('og:image:alt', resurrection_head_text(resurrection_public_words($picture['alt'], 'publicpages')));
	}
	return $head . $meta('twitter:card', 'summary_large_image', 'name');
}

/**
 * The invitation's own address, or null on any other page. It names the player only when referral.php found one, by the login
 * that is stored, not the one that was sent.
 */
function resurrection_public_invitation(): ?string {
	if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'referral.php' || ($GLOBALS['SCRIPT_NAME'] ?? null) !== 'referral.php'
		|| !in_array(http_response_code(), [200, false], true)) return null;
	$friend = $GLOBALS['friend'] ?? null;
	if (!is_array($friend)) return 'referral.php';
	$login = (string)(db_query('SELECT login FROM ' . db_prefix('accounts') . ' WHERE acctid=?', true, [(int)$friend['acctid']])[0]['login'] ?? '');
	return $login === '' ? 'referral.php' : 'referral.php?r=' . rawurlencode($login);
}
