<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** Return links taken from a request: only known on-site pages, never a value the request controls. */

/**
 * bio.php's return link. 1.1.2 cut `ret` after its last "/" and offered whatever was left as an allowed navigation, so a
 * crafted value (or a page with a crafted query, such as an always-reachable MOTD or mail page) could make any page,
 * op or a javascript: URL the next allowed move. Only the file name of a shipped page that links here with a return
 * is accepted; its query is kept only for the user editor's and the petition viewer's record pages, since maintenance task 57 for a page of
 * the Hall of Fame, and since maintenance task 76 for a page of the moderator's list. Anything else returns to the warrior list, as no `ret` always did. Maintenance task 41: a name on the Crier's Board opens its bio from
 * runmodule.php, so any address there with module=criersboard becomes the board's front page, exactly, never the address
 * it came from. Maintenance task 60: a name in Dag Durnick's list opens its bio the same way, so an address with module=dag
 * becomes Dag's page, exactly; every other runmodule.php address still returns to the warrior list, but the gallery's since
 * maintenance task 94: module=gallery becomes its front page as module=dag does. Task 94 also added the other plain pages that
 * are a page's way out, forest.php, graveyard.php, bank.php, stables.php, weapons.php, armor.php, mercenarycamp.php,
 * train.php, healer.php, news.php and about.php, for the way to the player's own page (resurrection_own_page_way(), lib/pageparts.php). Maintenance task 76: a name
 * in the moderator's list comes back to its place and its page of it (moderate.php refuses a place this staff member isn't
 * offered, whatever address leads there), and an account opened from a petition keeps the petition's number.
 */
function resurrection_bio_return(mixed $ret): string {
	$pages = ['village.php','inn.php','gardens.php','rock.php','shades.php','gypsy.php','lodge.php','superuser.php','moderate.php',
		'motd.php','viewpetition.php','clan.php','prefs.php','user.php','pvp.php','list.php','hof.php','forest.php','graveyard.php','bank.php','stables.php',
		'weapons.php','armor.php','mercenarycamp.php','train.php','healer.php','news.php','about.php'];
	$queries = ['user.php'=>'/\Aop=edit&userid=[0-9]{1,10}(?:&returnpetition=[0-9]{1,10})?\z/', 'moderate.php'=>'/\Aarea=[A-Za-z0-9_-]{0,20}&comscroll=[0-9]{1,9}\z/',
		'viewpetition.php'=>'/\Aop=view&id=[0-9]{1,10}\z/',
		'hof.php'=>'/\Aop=(?:kills|money|gems|charm|tough|resurrects|days)&subop=(?:most|least)&page=[1-9][0-9]{0,8}\z/'];
	if (!is_string($ret) || $ret === "") return "list.php";
	require_once __DIR__ . "/sanitize.php";
	$ret = cmd_sanitize($ret);
	$parts = explode("?", $ret, 2);
	if (!preg_match('#\A(?:(?:/[A-Za-z0-9_.-]+)*/)?([a-z_]+\.php)\z#', $parts[0], $match)) return "list.php";
	if ($match[1] === 'runmodule.php') {
		foreach (['criersboard', 'dag', 'gallery'] as $module) {
			if (preg_match('/(?:\A|&)module=' . $module . '(?:&|\z)/', $parts[1] ?? '') === 1) return 'runmodule.php?module=' . $module;
		}
		return 'list.php';
	}
	if (!in_array($match[1], $pages, true)) return "list.php";
	$page = $match[1];
	if (isset($parts[1], $queries[$page]) && preg_match($queries[$page], $parts[1])) return $page . "?" . $parts[1];
	return $page;
}

/**
 * The page the news delete returns to. 1.1.2 cut the request's `return` after its last "/" and redirected there; now
 * only the news page itself, with its integer day offset and page (and the nav link's comment counter, dropped), is
 * accepted. Anything else returns to news.php.
 */
function resurrection_news_return(mixed $return): string {
    if (!is_string($return) || !preg_match('#\A(?:(?:/[A-Za-z0-9_.-]+)*/)?news\.php(?:\?([A-Za-z0-9=&-]*))?\z#', $return, $match)) return 'news.php';
    $query = [];
    foreach (explode('&', $match[1] ?? '') as $part) {
        // The comment counter a nav link adds (c=N-HHMMSS) is dropped, as cmd_sanitize() drops it.
        if ($part === '' || preg_match('/\Ac=[0-9]+-[0-9]+\z/', $part)) continue;
        if (!preg_match('/\A(offset|page)=(-?[0-9]{1,9})\z/', $part, $pair)) return 'news.php';
        $query[$pair[1]] = (int)$pair[2];
    }
    return $query === [] ? 'news.php' : 'news.php?' . http_build_query($query);
}
