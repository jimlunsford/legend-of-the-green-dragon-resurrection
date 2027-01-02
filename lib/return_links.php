<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/** Return links taken from a request: only known on-site pages, never a value the request controls. */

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
