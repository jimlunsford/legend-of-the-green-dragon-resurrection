<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/shop_view.php';
require_once __DIR__ . '/player_row.php';
require_once __DIR__ . '/forest_combat.php';
require_once __DIR__ . '/saveuser.php';
require_once __DIR__ . '/restore_authority.php';
require_once __DIR__ . '/haunt_authority.php';
require_once __DIR__ . '/../src/Compatibility/LegacySprintf.php';
require_once __DIR__ . '/../src/Ui/Art.php';
/**
 * The pages of the dead (Maintenance task 62, approved by Jim on 2026-12-22 and 2026-12-23; docs/UI-DESIGN-SPEC.md, "The
 * pages of the dead"): what the Shades, the graveyard, a torment, the mausoleum and the haunting share, and their pages.
 * The handlers (shades.php, graveyard.php, lib/graveyard/) decide and write as they did; this draws. The markup is this
 * file's, not the template's, so that a host's own copy of an older template has it too.
 */

/** The favor Ramius asks for a resurrection, 1.1.2's. */
const RESURRECTION_DEAD_RETURN_COST = 100;

/** A page whose picture and spaces close up where the window is low (assets/ui/resurrection.css). */
const RESURRECTION_DEAD_TIGHT = '<span class="rz-tight" hidden></span>';

/** The lord of the dead's name, as the host has it, with its codes. */
function resurrection_dead_lord(): string {
    return (string)getsetting('deathoverlord', '`$Ramius');
}

/** The name in its own colors, its HTML escaped, closed. */
function resurrection_dead_named(): string {
    return resurrection_appoencode_closed(resurrection_dead_lord());
}

/**
 * A line of the game's story as output() would say it, translated in the current namespace, without its colors: a story
 * stands in the page's text color. A value keeps its own color, which ends with it (the lord of the dead's name).
 *
 * @param list<mixed> $values
 */
function resurrection_dead_line(string $said, array $values = []): string {
    $words = resurrection_village_plain((string)translate($said));
    if ($values !== []) {
        $values = array_map(static fn (mixed $value): string => (string)$value . '`0', $values);
        $words = (string)\Resurrection\Compatibility\LegacySprintf::format(str_replace('`%', '`%%', $words), $values);
    }
    return holidayize($words, 'output');
}

/**
 * Story lines as one block, after what the translator adds; nothing with no words.
 *
 * @param list<string> $lines resurrection_dead_line()'s
 */
function resurrection_dead_story(array $lines, string $class = 'rz-daystory'): string {
    $buttons = (string)tlbutton_clear();
    $words = resurrection_shop_trim(implode("\n", $lines));
    return $words === '' ? '' : '<div class="' . $class . '">' . $buttons . resurrection_appoencode_closed($words) . '</div>';
}

/** What a hook printed, in its own place with its own colors, or nothing. */
function resurrection_dead_module(string $heard): string {
    return $heard === '' ? '' : '<div class="rz-shop-module">' . $heard . '</div>';
}

/**
 * A new text with HTML values: translated in the current namespace, its codes dropped, escaped, then the values put in.
 *
 * @param list<mixed> $values HTML
 */
function resurrection_dead_html(string $text, array $values): string {
    $format = htmlspecialchars(full_sanitize((string)translate_inline($text)), ENT_QUOTES, 'UTF-8');
    return (string)\Resurrection\Compatibility\LegacySprintf::format($format, $values);
}

/** The time to the next game day, "1h 5m", or "5m" in the last hour: the time the page's footer shows. */
function resurrection_dead_left(): string {
    [$hours, $minutes] = resurrection_newday_left();
    return $hours > 0 ? resurrection_shop_format('%sh %sm', [$hours, $minutes]) : resurrection_shop_format('%sm', [$minutes]);
}

/** How many torments are left today, in words; $earns adds what one is for. */
function resurrection_dead_torments(int $left, bool $earns = false): string {
    if ($left <= 0) return translate_inline('No torments left today');
    if ($left === 1) return translate_inline($earns ? '1 torment left. Each one you win earns favor' : '1 torment left');
    return resurrection_shop_format($earns ? '%s torments left. Each one you win earns favor' : '%s torments left', [number_format($left)]);
}

/** What a button says to a screen reader: what it does and what it costs. Plain text. */
function resurrection_dead_label(string $verb, string $price): string {
    return trim(full_sanitize($verb)) . ', ' . trim(full_sanitize($price));
}

/** A nav's words as the menu shows them, from the text addnav() takes, so that a host's translation of it holds here too. */
function resurrection_dead_words(string $nav): string {
    return resurrection_nav_words([$nav, '']);
}

/**
 * The favor bar: what the player has with the lord of the dead and what more a resurrection takes, in words; the bar under
 * them is only a picture of them, full at 100.
 */
function resurrection_dead_favor(): string {
    global $session;
    $favor = (int)$session['user']['deathpower'];
    $have = '<b>' . resurrection_dead_html('%s favor', [number_format($favor)]) . '</b>';
    $name = resurrection_dead_named();
    $said = $favor >= RESURRECTION_DEAD_RETURN_COST
        ? resurrection_dead_html('%s with %s. He can bring you back to life now.', [$have, $name])
        : resurrection_dead_html("%s with %s. %s more and he'll bring you back to life.", [$have, $name, number_format(RESURRECTION_DEAD_RETURN_COST - $favor)]);
    $icon = \Resurrection\Ui\Art::icon('favor');
    $art = $icon === null ? '' : '<img src="' . htmlspecialchars($icon['src'], ENT_QUOTES, 'UTF-8') . '" alt="" width="36" height="36">';
    return '<div class="rz-favor">' . $art . '<div><p>' . $said . '</p><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-'
        . resurrection_fill_percent(min(RESURRECTION_DEAD_RETURN_COST, $favor)) . '"></div></div></div></div>';
}

/**
 * A link of the page's own, made last, with its key: the page allows it, a key that a link already has stays the link's,
 * and a blocked one is not there.
 *
 * @param callable(string, string, string): string $html the link's HTML, from its address (escaped), its key's attributes
 *        and its key's badge
 */
function resurrection_dead_place(string $link, string $key, callable $html): string {
    return resurrection_made_last(static function () use ($link, $key): void {
        global $accesskeys, $quickkeys;
        if (is_blocked($link)) return;
        addnav('', $link);
        if ($key === '' || !empty($accesskeys[strtolower($key)])) return;
        $accesskeys[strtolower($key)] = 1;
        $quickkeys[$key] = ['go', $link];
    }, static function () use ($link, $key, $html): string {
        global $quickkeys, $session;
        if (is_blocked($link) || empty($session['allowednavs'][$link])) return '';
        $mine = $key !== '' && ($quickkeys[$key] ?? null) === ['go', $link];
        return $html(htmlspecialchars($link, ENT_QUOTES, 'UTF-8'), $mine ? ' accesskey="' . $key . '" aria-keyshortcuts="' . $key . '"' : '',
            $mine ? resurrection_template_part('nextkey', ['key' => $key]) : '');
    });
}

/**
 * The quiet links at the Shades' foot, made last: each [address, key, the game's own words for it, the page's words, whether
 * it opens a window]. The page allows each, a key a link has stays the link's, and a blocked one is not there. Where a host
 * has translated the old words and not yet the new, the old ones show.
 *
 * @param list<array{0: string, 1: string, 2: string, 3: string, 4: bool}> $links
 */
function resurrection_dead_quiet(array $links): string {
    $words = [];
    foreach ($links as $at => [, , $old, $new]) {
        $said = translate_inline($new);
        $had = resurrection_dead_words($old);
        $words[$at] = $said === $new && $had !== preg_replace('/\A.\?/', '', $old) ? $had : $said;
    }
    return resurrection_made_last(static function () use ($links): void {
        global $accesskeys, $quickkeys;
        foreach ($links as [$link, $key, , , $pop]) {
            if (is_blocked($link)) continue;
            addnav('', $link);
            if ($key === '' || !empty($accesskeys[strtolower($key)])) continue;
            $accesskeys[strtolower($key)] = 1;
            $quickkeys[$key] = $pop ? array_merge(['popup', $link], popup_window($link, '500x300')) : ['go', $link];
        }
    }, static function () use ($links, $words): string {
        global $quickkeys, $session;
        $html = '';
        foreach ($links as $at => [$link, $key, , , $pop]) {
            if (is_blocked($link) || empty($session['allowednavs'][$link])) continue;
            $mine = $key !== '' && ($quickkeys[$key][1] ?? null) === $link;
            $html .= '<li><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '"' . ($mine ? ' accesskey="' . $key . '" aria-keyshortcuts="' . $key . '"' : '')
                . ($pop ? ' target="_blank"' . resurrection_popup_attributes('500x300') : '') . '>' . resurrection_plain_text($words[$at]) . '</a></li>';
        }
        return $html === '' ? '' : '<ul class="rz-also rz-also-two rz-shades-quiet">' . $html . '</ul>';
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// The forms: made last, bound to the player as the page saves them.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * A dead player's numbers as the account's columns hold them, after resurrection_forest_as_saved(): after the buffs are put
 * back a dead player's hit points are 0.0, which a torment's check does not take.
 */
function resurrection_dead_numbers(): void {
    global $session;
    if (is_float($session['user']['hitpoints']) && $session['user']['hitpoints'] == 0) $session['user']['hitpoints'] = '0';
    foreach (['soulpoints', 'deathpower', 'gravefights', 'level'] as $key) {
        if (is_float($session['user'][$key])) $session['user'][$key] = (int)round($session['user'][$key]);
    }
}

/** A dead player's form bound by $bound to the player as this page saves them (resurrection_forest_as_saved()). */
function resurrection_dead_bound(callable $bound): string {
    resurrection_dead_numbers();
    return (string)$bound();
}

/**
 * Spend a dead player's one-use token, with the checks and statuses of resurrection_consume_action() for a fight's form:
 * the same form sent again gets the page its first press gave. A refused press leads back to $way, and says why where one
 * of the game's own lines is true now ($why returns it, already in its codes, or null).
 *
 * @param array{0: string, 1: string} $way [label, address]
 * @param (callable(): ?string)|null $why
 */
function resurrection_dead_consume(string $scope, string $context, array $way, string $title, ?callable $why = null): void {
    resurrection_require_post();
    resurrection_fight_form_again();
    try {
        \Resurrection\Security\ActionToken::consume($_SESSION, $scope, $context, $_POST['action_token'] ?? null);
    } catch (DomainException) {
        $line = $why === null ? null : $why();
        if ($line !== null) resurrection_dead_refuse($title, $line, $way);
        resurrection_refuse_action(409, 'Expired or repeated action.', $way);
    }
    resurrection_fight_form_used((string)$_POST['action_token']);
}

/**
 * A refused press's reason on the small page: status 409, nothing changed, the game's own line, and the way back.
 *
 * @param array{0: string, 1: string} $way [label, address]
 */
function resurrection_dead_refuse(string $title, string $words, array $way): never {
    $title = translate_inline($title);
    $way[0] = translate_inline($way[0]);
    // Everything here is translated by now, and is not looked up again.
    tlschema('notranslate');
    resurrection_refuse_page(409, full_sanitize($words), $title, $words, $way);
}

/**
 * The torment's context as the page saves the player (resurrection_graveyard_context()), worked out once a page. A page that
 * only shows a torment keeps the stored buffs (lib/saveuser.php), so they are what its forms are bound to.
 */
function resurrection_graveyard_saved_context(): string {
    global $session, $baseaccount;
    static $context = null;
    if ($context !== null) return $context;
    require_once __DIR__ . '/graveyard_combat.php';
    resurrection_forest_as_saved();
    resurrection_dead_numbers();
    $buffs = $session['bufflist'];
    if (defined('RESURRECTION_GRAVEYARD_READ_ONLY')) $session['bufflist'] = \Resurrection\Game\BuffState::read($baseaccount['bufflist'], $session['user']);
    try {
        $context = resurrection_graveyard_context();
    } finally {
        restore_buff_fields();
        $session['bufflist'] = $buffs;
    }
    return $context;
}

/**
 * A graveyard form, made last. In the battle screen it joins $group (the bar or a group under the lines), with the
 * markup it always had. Outside it, a button of two lines: the gold one across the width, or a plain one.
 */
function resurrection_graveyard_form(string $op, string $label, string $rounds = '', string $group = '', bool $primary = false, string $note = '', string $key = ''): string {
    $url = 'graveyard.php?op=' . $op;
    $said = translate_inline($label);
    if (is_blocked($url)) return '';
    addnav('', $url);
    $made = resurrection_made_last(static function () use ($key): void {
        if ($key !== '') resurrection_hold_key($key);
    }, static function () use ($op, $url, $said, $rounds, $group, $primary, $note, $key): string {
        try {
            $context = resurrection_graveyard_saved_context();
        } catch (Throwable $error) {
            // The rest of the page stands without it.
            \Resurrection\Http\FailureLog::record($error);
            return '';
        }
        $fields = resurrection_action_fields('graveyard-' . $op, $context);
        if ($rounds !== '') $fields .= '<input type="hidden" name="rounds" value="' . $rounds . '">';
        if ($group === '') {
            return resurrection_template_part('nextform', ['main' => ' rz-next-main', 'action' => $url, 'fields' => $fields,
                'class' => resurrection_button_class($primary), 'attributes' => resurrection_button_key($key) . resurrection_button_once(),
                'words' => resurrection_next_words($said, $note)]);
        }
        return '<form method="POST" action="' . $url . '">' . $fields . '<button class="' . resurrection_button_class($primary) . '"'
            . resurrection_battle_attributes($group, $op) . '>' . htmlspecialchars($said, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</button></form>';
    });
    if ($group !== '') resurrection_battle_action($group, $made);
    return $made;
}

/** The search's button, gold or plain, with how many torments are left. */
function resurrection_graveyard_search(bool $gold): string {
    global $session;
    return resurrection_graveyard_form('search', 'Look for Something to Torment', '', '', $gold,
        resurrection_dead_torments((int)$session['user']['gravefights']), 'L');
}

/** With no torments left: the game's line and when the next day begins. */
function resurrection_graveyard_spent(): string {
    return '<p class="rz-lead">' . resurrection_appoencode_closed(translate_inline('Your soul can bear no more torment in this afterlife.'))
        . ' ' . resurrection_dead_html('Your next day begins in %s.', [htmlspecialchars(resurrection_dead_left(), ENT_QUOTES, 'UTF-8')]) . '</p>';
}

/** "Enter the Mausoleum", the gold button or a plain one, with what it is for beside or under it. */
function resurrection_graveyard_tomb(bool $gold): string {
    $words = htmlspecialchars(resurrection_dead_words('M?Enter the Mausoleum'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $hint = resurrection_plain_text(translate_inline('Spend your favor.'));
    return resurrection_dead_place('graveyard.php?op=enter', 'M', static fn (string $link, string $attributes, string $badge): string =>
        '<div class="rz-daybar rz-tomb"><a class="' . resurrection_button_class($gold) . ' rz-button-big" href="' . $link . '"' . $attributes . '>'
        . $badge . $words . '</a><span class="rz-hint">' . $hint . '</span></div>');
}

/**
 * The next search and the mausoleum, under a win: the search is the gold one, and with a resurrection's favor the mausoleum,
 * with the search under it. With no torments left the game says so and the mausoleum is the gold one.
 */
function resurrection_graveyard_ways(): string {
    global $session;
    $favor = (int)$session['user']['deathpower'];
    $left = (int)$session['user']['gravefights'];
    $tombfirst = $left <= 0 || $favor >= RESURRECTION_DEAD_RETURN_COST;
    $tomb = resurrection_dead_place('graveyard.php?op=enter', 'M', static function (string $link, string $attributes, string $badge) use ($tombfirst): string {
        return resurrection_template_part('nextlink', ['main' => ' rz-next-main', 'class' => resurrection_button_class($tombfirst), 'link' => $link,
            'attributes' => $attributes, 'key' => $badge,
            'words' => resurrection_next_words(resurrection_dead_words('M?Enter the Mausoleum'), translate_inline('Spend your favor.'))]);
    });
    $search = $left > 0 ? resurrection_graveyard_search(!$tombfirst) : '';
    $ways = $tombfirst ? $tomb . $search : $search . $tomb;
    return ($left > 0 ? '' : resurrection_graveyard_spent()) . resurrection_template_part('next', ['ways' => $ways]);
}

/** The two places a torment's end leaves over a phone's tabs, where Torment and Flee stood: they cost nothing. */
function resurrection_graveyard_places(): void {
    resurrection_battle_places([['M?Enter the Mausoleum', 'graveyard.php?op=enter'], ['S?Return to the Shades', 'shades.php']]);
}

/**
 * The graveyard's page: the search, the favor, the mausoleum, then the story and what the graveyard's hooks print. $story
 * is false after an event that ended here, as it was.
 */
function resurrection_graveyard_page(bool $story): void {
    global $session;
    $left = (int)$session['user']['gravefights'];
    if ($left > 0) rawoutput(resurrection_template_part('next', ['ways' => resurrection_graveyard_search(true)]));
    else rawoutput(resurrection_graveyard_spent());
    rawoutput(resurrection_dead_favor());
    rawoutput(resurrection_graveyard_tomb($left <= 0));
    resurrection_graveyard_hooks($story, true);
    addnav('Places');
    addnav('S?Return to the Shades', 'shades.php');
}

/**
 * What the graveyard says and its hooks print: graveyard-desc with the story, and graveyard. $story false leaves both the
 * story and graveyard-desc out, as before; $told false leaves the words out and runs the hooks alone, as after a win or a
 * loss, which the story does not follow.
 */
function resurrection_graveyard_hooks(bool $story, bool $told): void {
    if ($story && $told) {
        rawoutput(resurrection_dead_story([
            resurrection_dead_line('Your spirit wanders into a lonely graveyard, overgrown with sickly weeds which seem to grab at your spirit as you float past them.'),
            resurrection_dead_line('Around you are the remains of many broken tombstones, some lying on their faces, some shattered to pieces.'),
            resurrection_dead_line('You can almost hear the wails of the souls trapped within each plot lamenting their fates.`n`n'),
            resurrection_dead_line('In the center of the graveyard is an ancient looking mausoleum which has been worn by the effects of untold years.'),
            resurrection_dead_line('A sinister looking gargoyle adorns the apex of its roof; its eyes seem to follow  you, and its mouth gapes with sharp stone teeth.'),
            resurrection_dead_line('The plaque above the door reads `$%s`), Overlord of Death`).', [resurrection_dead_lord()]),
        ]));
    }
    rawoutput(resurrection_dead_module(resurrection_village_heard(static function () use ($story): void {
        if ($story) modulehook('graveyard-desc');
        modulehook('graveyard');
    })));
}

// ---------------------------------------------------------------------------------------------------------------------
// The mausoleum.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * The account's row as this page's save writes it (lib/saveuser.php) and the next request reads it: strings, the lists
 * encoded. The new day's context is made of the stored row.
 *
 * @return array<string, mixed>
 */
function resurrection_dead_row(): array {
    global $session, $baseaccount, $companions;
    $row = $baseaccount;
    $values = $session['user'];
    $values['bufflist'] = \Resurrection\Game\BuffState::encode($session['bufflist'], $session['user']);
    if (array_key_exists('prefs', $values)) $values['prefs'] = \Resurrection\Security\PreferenceState::encode($values['prefs']);
    if (isset($companions) && is_array($companions)) $values['companions'] = \Resurrection\Game\CompanionState::encode($companions);
    if (array_key_exists('dragonpoints', $values)) $values['dragonpoints'] = \Resurrection\Game\DragonPointState::encode($values['dragonpoints']);
    foreach ($values as $key => $value) {
        if ($key === 'password' || !array_key_exists($key, $row) || in_array($key, RESURRECTION_SAVEUSER_NEVER, true) || is_array($value)) continue;
        if ($row[$key] == $value) continue;
        if (is_bool($value)) $value = (int)$value;
        if (is_float($value) && floor($value) === $value) $value = (int)$value;
        $row[$key] = $value === null ? null : (string)$value;
    }
    return $row;
}

/**
 * The whole new day's state a resurrection is bound to (resurrection_newday_context()), made of the row as this page saves
 * it: a page that writes only where the player may go (newday.php) leaves the stored row. The settings, the hooks' lists,
 * the module settings and preferences and the mount, which resurrection_ramius_sources() replaces, are put back.
 */
function resurrection_ramius_saved_context(): string {
    global $session, $baseaccount, $settings, $playermount;
    require_once __DIR__ . '/ramius_resurrection.php';
    $keep = [$settings, $baseaccount, $playermount];
    $globals = [];
    foreach (['modulehook_queries', 'injected_modules', 'module_settings', 'module_prefs'] as $name) {
        if (array_key_exists($name, $GLOBALS)) $globals[$name] = $GLOBALS[$name];
    }
    try {
        // The session's numbers as the check takes them (a dead player's 0.0 hit points), on every page.
        resurrection_forest_as_saved();
        resurrection_dead_numbers();
        if (!defined('RESURRECTION_NEWDAY_PRESENTATION')) $baseaccount = resurrection_dead_row();
        $sources = resurrection_ramius_sources();
        resurrection_ramius_validate();
        return resurrection_newday_context($sources);
    } finally {
        [$settings, $baseaccount, $playermount] = $keep;
        foreach (['modulehook_queries', 'injected_modules', 'module_settings', 'module_prefs'] as $name) {
            if (array_key_exists($name, $globals)) $GLOBALS[$name] = $globals[$name];
            else unset($GLOBALS[$name]);
        }
        restore_buff_fields();
    }
}

/** "with 6 fewer forest fights today": the forest fights a resurrection takes or gives this player, or nothing where the setting cannot be read. */
function resurrection_mausoleum_back(): string {
    global $session;
    require_once __DIR__ . '/../src/Game/RamiusState.php';
    try {
        $points = is_array($session['user']['dragonpoints']) ? $session['user']['dragonpoints'] : [];
        $pool = \Resurrection\Game\NewDayState::integer(getsetting('turns', 10)) + count(array_keys($points, 'ff', true));
        $change = \Resurrection\Game\RamiusState::adjustment(getsetting('resurrectionturns', -6), $pool);
    } catch (DomainException) {
        return translate_inline('Back to life now.');
    }
    if ($change === 0) return translate_inline('Back to life now, with all your forest fights.');
    if (abs($change) === 1) return translate_inline($change < 0 ? 'Back to life now, with 1 fewer forest fight today.' : 'Back to life now, with 1 more forest fight today.');
    return resurrection_shop_format($change < 0 ? 'Back to life now, with %s fewer forest fights today.' : 'Back to life now, with %s more forest fights today.', [number_format(abs($change))]);
}

/** The button that brings you back: one POST to newday.php?resurrection=true, made last (lib/ramius_resurrection.php). */
function resurrection_mausoleum_resurrection(): string {
    $url = 'newday.php?resurrection=true';
    $verb = translate_inline('Resurrection');
    $price = resurrection_shop_format('%s favor', [number_format(RESURRECTION_DEAD_RETURN_COST)]);
    if (is_blocked($url)) return '';
    addnav('', $url);
    return resurrection_made_last(static function (): void {}, static function () use ($verb, $price): string {
        try {
            $context = resurrection_ramius_saved_context();
        } catch (DomainException) {
            // A day that is due, an encounter or an unfinished character: there is nothing to press.
            return '';
        } catch (Throwable $error) {
            \Resurrection\Http\FailureLog::record($error);
            return '';
        }
        return resurrection_ramius_form_html($context, resurrection_shop_face($verb, resurrection_plain_text($price)),
            resurrection_dead_label($verb, $price));
    });
}

/** The row for bringing you back: its button, or its price and how short you are. */
function resurrection_mausoleum_return_row(): string {
    global $session;
    $favor = (int)$session['user']['deathpower'];
    $price = resurrection_shop_format('%s favor', [number_format(RESURRECTION_DEAD_RETURN_COST)]);
    $able = $favor >= RESURRECTION_DEAD_RETURN_COST;
    return resurrection_shop_row(['name' => resurrection_plain_text(translate_inline('Resurrection')),
        'line' => resurrection_plain_text(resurrection_mausoleum_back()), 'far' => !$able,
        'side' => $able ? resurrection_mausoleum_resurrection()
            : resurrection_shop_short(resurrection_plain_text($price), resurrection_shop_format('%s short', [number_format(RESURRECTION_DEAD_RETURN_COST - $favor)]))]);
}

/** The three things favor buys: a soul made whole, a haunting and a resurrection. */
function resurrection_mausoleum_rows(): string {
    global $session;
    $favor = (int)$session['user']['deathpower'];
    $soul = (int)$session['user']['soulpoints'];
    $price = resurrection_restore_price((int)$session['user']['level'], $soul);
    $full = $soul >= $price['max'];
    $rows = [];

    $verb = translate_inline('Restore Your Soul');
    $cost = $price['cost'] === 0 ? translate_inline('Free') : resurrection_shop_format('%s favor', [number_format($price['cost'])]);
    $able = !$full && $favor >= $price['cost'];
    if ($able) {
        $side = resurrection_shop_form('graveyard.php?op=restore', 'graveyard-restore', static fn (): string => resurrection_dead_bound('resurrection_restore_context'),
            resurrection_shop_face(translate_inline('Restore'), resurrection_plain_text($cost)), resurrection_dead_label($verb, $cost));
    } else {
        // A quiet link to the address that says why: his curse, or his sigh.
        $short = $full ? translate_inline('Whole') : resurrection_shop_format('%s short', [number_format($price['cost'] - $favor)]);
        $side = resurrection_shop_short($full ? '' : resurrection_plain_text($cost), $short, 'graveyard.php?op=restore',
            resurrection_dead_label($verb, ($full ? '' : $cost . ', ') . $short));
    }
    $line = resurrection_plain_text(resurrection_shop_format('Back to %s soul points, your health down here.', [number_format($price['max'])]));
    $more = (int)$session['user']['gravefights'] > 0 ? ''
        : resurrection_plain_text(translate_inline("You have no torments left today, so it won't help until your next day, which fills it for nothing."));
    $rows[] = resurrection_shop_row(['name' => resurrection_plain_text($verb), 'line' => $line, 'more' => $more, 'side' => $side, 'far' => !$able]);

    $verb = translate_inline('Haunt a Foe');
    $cost = resurrection_shop_format('%s favor', [number_format(RESURRECTION_HAUNT_COST)]);
    $able = $favor >= RESURRECTION_HAUNT_COST;
    $rows[] = resurrection_shop_row(['name' => resurrection_plain_text($verb),
        'line' => resurrection_plain_text(translate_inline('Try to haunt another player. If it works, they lose a forest fight.')), 'far' => !$able,
        'side' => $able ? resurrection_shop_link('graveyard.php?op=haunt', resurrection_shop_face(translate_inline('Haunt'), resurrection_plain_text($cost)),
                resurrection_dead_label($verb, $cost))
            : resurrection_shop_short(resurrection_plain_text($cost), resurrection_shop_format('%s short', [number_format(RESURRECTION_HAUNT_COST - $favor)]))]);

    $rows[] = resurrection_mausoleum_return_row();
    return resurrection_shop_rows($rows);
}

/** The heading over the rows: what the player has with the lord of the dead. */
function resurrection_mausoleum_head(): string {
    global $session;
    return '<h2 class="rz-wares-head">' . resurrection_dead_html('You Have %s Favor With %s',
        [number_format((int)$session['user']['deathpower']), resurrection_dead_named()]) . '</h2>';
}

/** His answer to your worth, one of 1.1.2's three by your favor (lib/graveyard/case_question.php), in its codes. */
function resurrection_mausoleum_answer(): string {
    global $session;
    // Shown where ramiusfavors never ran: a page of its own, protected, until this task.
    if (!defined('RESURRECTION_RAMIUS_PRESENTATION')) define('RESURRECTION_RAMIUS_PRESENTATION', true);
    $deathoverlord = resurrection_dead_lord();
    $worth = '';
    require __DIR__ . '/graveyard/case_question.php';
    return $worth;
}

/** His answer, at the top of the mausoleum. */
function resurrection_mausoleum_worth(): string {
    return resurrection_dead_story([resurrection_mausoleum_answer()], 'rz-lead');
}

/**
 * The mausoleum (one page since Maintenance task 62; until then the chamber, his question and a page for a restoration):
 * what he says, what favor buys, his greeting and the chamber, what the mausoleum hook prints.
 *
 * @param string $said HTML that stands on top: what a restoration brought, or his curse or his sigh
 */
function resurrection_mausoleum_page(string $said = ''): void {
    addnav('Places');
    addnav('G?Return to the Graveyard', 'graveyard.php');
    // The Shades stays an address the page allows, as its menu had it.
    addnav('', 'shades.php');
    rawoutput($said);
    rawoutput(resurrection_mausoleum_worth());
    rawoutput(resurrection_mausoleum_head());
    rawoutput(resurrection_mausoleum_rows());
    rawoutput(resurrection_dead_story([
        resurrection_dead_line('You enter the mausoleum and find yourself in a cold, stark marble chamber.'),
        resurrection_dead_line('The air around you carries the chill of death itself.'),
        resurrection_dead_line('From the darkness, two black eyes stare into your soul.'),
        resurrection_dead_line('A clammy grasp seems to clutch your mind, and fill it with the words of the Overlord of Death, `$%s`) himself.`n`n', [resurrection_dead_lord()]),
        resurrection_dead_line('"`7Your mortal coil has forsaken you.  Now you turn to me.  There are those within this land that have eluded my grasp and possess a life beyond life.  To prove your worth to me and earn my favor, go out and torment their souls.  Should you gain enough of my favor, I will reward you.`)"'),
    ], 'rz-shop-story'));
    rawoutput(resurrection_dead_module(resurrection_village_heard(static function (): void {
        modulehook('mausoleum');
    })));
}

// ---------------------------------------------------------------------------------------------------------------------
// The haunting.
// ---------------------------------------------------------------------------------------------------------------------

/** 1.1.2's two words for a target who cannot be haunted. */
function resurrection_haunt_lost(): string {
    return resurrection_dead_line('`$%s`) has lost their concentration on this person, you cannot haunt them now.', [resurrection_dead_lord()]);
}

function resurrection_haunt_done(): string {
    return resurrection_dead_line('That person has already been haunted, please select another target');
}

/** His words for too little favor. */
function resurrection_haunt_unmoved(): string {
    return resurrection_dead_line('`$%s`) speaks, "`7I am not yet impressed with your efforts.  Continue my work, and we may speak further.`)"', [resurrection_dead_lord()]);
}

/**
 * The rows of who was found, each with its Haunt, a scope of its own as an attack's has; one already haunted has none and
 * says so. The tokens of a list drawn before for someone who is not on this one go.
 *
 * @param list<array<string, mixed>> $found acctid, login, name, level, race, hauntedby
 */
function resurrection_haunt_rows(array $found): string {
    $ids = array_column($found, 'acctid', 'acctid');
    foreach (array_keys(is_array($_SESSION['actions'] ?? null) ? $_SESSION['actions'] : []) as $scope) {
        if (preg_match('/\Agraveyard-haunt-([0-9]+)\z/', (string)$scope, $old) === 1 && !isset($ids[(int)$old[1]])) unset($_SESSION['actions'][$scope]);
    }
    $verb = translate_inline('Haunt');
    $cost = resurrection_shop_format('%s favor', [number_format(RESURRECTION_HAUNT_COST)]);
    $rows = [];
    foreach ($found as $target) {
        $haunted = (string)$target['hauntedby'] !== '';
        $line = [resurrection_player_level($target['level'], $target['race'])];
        if ($haunted) $line[] = full_sanitize(resurrection_haunt_done());
        $do = $haunted ? '' : resurrection_shop_form('graveyard.php?op=haunt3&name=' . rawurlencode((string)$target['login']), 'graveyard-haunt-' . (int)$target['acctid'],
            static fn (): string => resurrection_dead_bound(static fn (): string => resurrection_haunt_context($target)),
            resurrection_shop_face($verb, resurrection_plain_text($cost)), resurrection_shop_label($verb, (string)$target['name'], $cost));
        $rows[] = resurrection_player_row(['acctid' => $target['acctid'], 'name' => $target['name'], 'race' => $target['race'], 'line' => $line, 'do' => $do]);
    }
    return resurrection_player_rows($rows);
}

/**
 * "Haunt a Foe": his line about the power, his question over a box and Find, the typed name kept in it, then who was found.
 *
 * @param list<array<string, mixed>> $found who was found, or none
 * @param string $typed what was searched for
 * @param string $answer HTML between the box and the rows: his words about who was found, or ''
 */
function resurrection_haunt_page(array $found, string $typed, string $answer = ''): void {
    addnav('Places');
    addnav('M?Return to the Mausoleum', 'graveyard.php?op=enter');
    addnav('', 'graveyard.php');
    addnav('', 'shades.php');
    addnav('', 'graveyard.php?op=haunt2');
    // The page is tight where the window is low: who is found stands on the first screen (assets/ui/resurrection.css).
    rawoutput(RESURRECTION_DEAD_TIGHT);
    rawoutput(resurrection_dead_story([resurrection_dead_line(
        '`$%s`) is impressed with your actions, and grants you the power to haunt a foe.`n`n', [resurrection_dead_lord()])], 'rz-lead'));
    $find = translate_inline('Find');
    $ask = rtrim(full_sanitize(translate_inline('Who would you like to haunt? ')));
    rawoutput('<form action="graveyard.php?op=haunt2" method="POST" class="rz-find"><div class="rz-field"><label for="name">' . resurrection_plain_text($ask)
        . '</label><input name="name" id="name" value="' . htmlspecialchars($typed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>'
        . '<input type="submit" class="button" value="' . resurrection_plain_text($find) . '"></form>');
    if ($typed === '' && $found === []) rawoutput(resurrection_focus_marker('name'));
    rawoutput($answer);
    if ($found !== []) {
        rawoutput(resurrection_haunt_rows($found));
        rawoutput('<p class="rz-hint rz-haunt-hint">' . resurrection_plain_text(translate_inline(
            "If it works they lose a forest fight on their next day. If it fails, the favor's gone. Either way, it's in the news.")) . '</p>');
    }
}

/** A line of the game's own about who was found, in the page's words. */
function resurrection_haunt_said(string $words): string {
    return '<p class="rz-people-note">' . (string)tlbutton_clear() . resurrection_appoencode_closed(resurrection_shop_trim($words)) . '</p>';
}

/**
 * After a haunting's press: what came of it, then "Haunt Someone Else" while you can pay for it, and the mausoleum.
 * $headline is '' where nothing was charged, and $line stands alone.
 */
function resurrection_haunt_result(string $headline, string $line, bool $lost): void {
    global $session;
    addnav('Places');
    addnav('G?Return to the Graveyard', 'graveyard.php');
    addnav('', 'shades.php');
    if ($headline === '') rawoutput('<p class="rz-lead">' . (string)tlbutton_clear() . resurrection_appoencode_closed($line) . '</p>');
    else {
        resurrection_answer($headline, [$line], [['favor', "\u{2212}" . number_format(RESURRECTION_HAUNT_COST), translate_inline('favor')]], $lost);
        resurrection_answer_opens();
    }
    $links = [];
    if ((int)$session['user']['deathpower'] >= RESURRECTION_HAUNT_COST) $links[] = ['graveyard.php?op=haunt', translate_inline('Haunt Someone Else')];
    $links[] = ['graveyard.php?op=enter', translate_inline('The Mausoleum')];
    rawoutput(resurrection_player_links($links));
}
