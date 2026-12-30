<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready

// The front address (Maintenance task 88): the game's folder, and index.php itself, answer with the home page. home.php runs as
// home.php, so that its hooks, its texts and what it saves are the same at every address of it. Asked for anything else (a server
// that sends an address it does not know here), this page has no business showing the front: the redirect below, as before.
if ((static function (): bool {
	$script = $_SERVER['SCRIPT_NAME'] ?? null;
	$asked = $_SERVER['REQUEST_URI'] ?? null;
	if (!is_string($script) || !is_string($asked) || !str_ends_with($script, '/index.php')) return false;
	$folder = substr($script, 0, -strlen('index.php'));
	[$path, $query] = explode('?', $asked, 2) + [1 => null];
	if (!in_array(rawurldecode($path), [$folder, $script], true)) return false;
	$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $folder . 'home.php';
	$_SERVER['REQUEST_URI'] = $folder . 'home.php' . ($query === null ? '' : '?' . $query);
	$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/home.php';
	unset($_SERVER['PATH_INFO']);
	return true;
})()) {
	require __DIR__ . '/home.php';
	exit;
}

require_once __DIR__ . '/src/Http/SecurityHeaders.php';
\Resurrection\Http\SecurityHeaders::send();
// Maintenance task 22: an address with no query reads as an empty one. PHP's built-in server sets no QUERY_STRING then,
// and 1.1.2's line warned; Apache and nginx always set it. The redirect is 1.1.2's, home.php? and the query, to the game's
// folder since maintenance task 89: from index.php/more "home.php" is index.php/home.php, which is this page again.
$folder = is_string($_SERVER['SCRIPT_NAME'] ?? null) && str_ends_with($_SERVER['SCRIPT_NAME'], '/index.php') ? '/' . ltrim(substr($_SERVER['SCRIPT_NAME'], 0, -strlen('index.php')), '/') : '';
header("Location: ".$folder."home.php?".($_SERVER['QUERY_STRING'] ?? ''));
?>