<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The first day's and every new day's pages (Maintenance task 51; docs/UI-DESIGN-SPEC.md, "The first day and every new
 * day"): Choose Your Race, Choose Your Specialty, Your First Day, A New Day Awaits, A New Day and the small page after
 * them. newday.php's handlers (lib/race_onboarding.php, lib/specialty_onboarding.php, lib/newday_daily.php) decide and
 * write, and load this file only to draw (resurrection_newday_show()). What a choice or a day printed comes from the
 * session (resurrection_day_kept()); a page without it still works.
 */
require_once __DIR__ . '/newday_daily.php';
require_once __DIR__ . '/pageparts.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../src/Ui/Art.php';
require_once __DIR__ . '/../src/Ui/SafeFrame.php';
use Resurrection\Ui\Art;

/** What each race gives: its icon and its words. The Human's number is the module's setting (resurrection_day_race_gives()). */
const RESURRECTION_DAY_RACES = [
    'Dwarf' => ['gold', 'More gold from forest fights'],
    'Elf' => ['defense', 'Extra defense'],
    'Human' => ['turns', '%s more forest fights a day'],
    'Troll' => ['attack', 'Extra attack'],
];

/** Each specialty: its name, its icon, and its four abilities as the fight's buttons name them. */
const RESURRECTION_DAY_SPECIALTIES = [
    'DA' => ['Dark Arts', 'torments', [
        'Skeleton Crew' => 'The dead fight beside you',
        'Voodoo' => 'One heavy strike',
        'Curse Spirit' => 'Halves the damage you take',
        'Wither Soul' => "Your foe can't attack or defend",
    ]],
    'MP' => ['Mystical Powers', 'buffs', [
        'Regeneration' => 'Heals you every round',
        'Earth Fist' => 'The ground strikes too',
        'Siphon Life' => 'Your hits heal you',
        'Lightning Aura' => "Your foe's hits hurt your foe",
    ]],
    'TS' => ['Thieving Skills', 'gems', [
        'Insult' => "Halves your foe's attack",
        'Poison Blade' => 'Doubles your attack',
        'Hidden Attack' => "Your foe can't attack",
        'Backstab' => 'Triples attack and defense',
    ]],
];

/**
 * The parts of a day's forest fights the page knows, by their label in turnstoday, in the order the page says them: what
 * is said for fights gained, and for fights lost. A %s after the first is a name.
 */
const RESURRECTION_DAY_REASONS = [
    'Base' => ['%s for the day', '%s for the day'],
    'Race (human)' => ['%s for being human', '%s lost to being human'],
    'Spirits' => ['%s for high spirits', '%s lost to low spirits'],
    'Mount' => ['%s for %s', '%s lost to %s'],
    'DK' => ['%s from dragon points', '%s lost to dragon points'],
    'Haunted' => ['%s from a haunting', '%s lost to a haunting'],
    'Hangover' => ["%s from last night's drinks", "%s lost to last night's drinks"],
];

/** How many letters "While You Slept" names. */
const RESURRECTION_DAY_LETTERS = 5;

// ---------------------------------------------------------------------------------------------------------------------
// The template's parts.
// ---------------------------------------------------------------------------------------------------------------------

/**
 * One of the template's parts for these pages, filled in one pass, so that a value is never read as a tag. A host's own
 * copy of an older template lacks them: each one it lacks is the safe frame's, and the page is whole.
 *
 * @param array<string, string> $values HTML
 */
function resurrection_day_part(string $name, array $values): string {
    global $template;
    $part = $template[$name] ?? \Resurrection\Ui\SafeFrame::parts()[$name];
    $tags = [];
    foreach ($values as $key => $value) $tags['{' . $key . '}'] = $value;
    return rtrim(strtr($part, $tags), "\n");
}

/** A text for the page: translated, its names put in as values, plain and escaped. */
function resurrection_day_text(string $text, string|int ...$values): string {
    return trim(resurrection_plain_text($values === [] ? translate_inline($text) : sprintf_translate($text, ...$values)));
}

function resurrection_day_icon(string $name, int $size): string {
    $icon = Art::icon($name);
    return $icon === null ? '' : resurrection_day_part('dayicon', ['src' => htmlspecialchars($icon['src'], ENT_QUOTES, 'UTF-8'), 'size' => (string)$size]);
}

/** A race's portrait beside its name or its words, the unknown one for a race without its own. */
function resurrection_day_race_art(string $race): string {
    $art = Art::portrait($race, $race) ?? Art::portrait(Art::UNKNOWN, Art::UNKNOWN);
    return $art === null ? '' : resurrection_day_part('choiceart', ['src' => htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8'),
        'width' => (string)$art['width'], 'height' => (string)$art['height']]);
}

/** One wide gold button that posts a form of newday.php; $button is HTML. */
function resurrection_day_form(string $fields, string $button): string {
    global $resline;
    return resurrection_day_part('dayform', ['action' => htmlspecialchars('newday.php?continue=1' . $resline, ENT_QUOTES, 'UTF-8'),
        'fields' => $fields, 'button' => $button]);
}

// ---------------------------------------------------------------------------------------------------------------------
// The two questions.
// ---------------------------------------------------------------------------------------------------------------------

/** What the last choice printed, in a box beside the race's portrait or the specialty's icon; nothing when nothing is kept. */
function resurrection_day_choice_html(): string {
    $choice = resurrection_day_choice();
    return $choice === null ? '' : resurrection_day_words($choice);
}

/** @param array{question: string, value: string, words: string} $choice */
function resurrection_day_words(array $choice): string {
    $art = $choice['question'] === 'race' ? resurrection_day_race_art($choice['value'])
        : resurrection_day_icon(RESURRECTION_DAY_SPECIALTIES[$choice['value']][1] ?? '', 44);
    return resurrection_day_part('choicewords', ['art' => $art, 'words' => $choice['words']]);
}

/** @return array{0: string, 1: string} the icon and the words of what a race gives */
function resurrection_day_race_gives(string $race): array {
    [$icon, $text] = RESURRECTION_DAY_RACES[$race];
    if ($race !== 'Human') return [$icon, resurrection_day_text($text)];
    $bonus = (int)get_module_setting('bonus', 'racehuman');
    return [$icon, $bonus === 1 ? resurrection_day_text('1 more forest fight a day') : resurrection_day_text($text, $bonus)];
}

/**
 * A card of a choice: its hook's own words, what it gives, and its own button.
 *
 * @param callable(): mixed $tell runs the choice's hook, which prints its story
 * @param string $name the choice's name, already translated
 * @param string $fields its form's fields
 */
function resurrection_day_card(callable $tell, string $name, string $art, string $gives, string $skills, string $fields): string {
    global $resline;
    $story = resurrection_day_trim(resurrection_day_printed($tell));
    return resurrection_day_part('choice', ['art' => $art, 'name' => resurrection_plain_text($name), 'gives' => $gives, 'story' => $story, 'skills' => $skills,
        'action' => htmlspecialchars('newday.php?continue=1' . $resline, ENT_QUOTES, 'UTF-8'), 'fields' => $fields,
        'button' => resurrection_day_text('Choose %s', $name)]);
}

/**
 * Choose Your Race.
 *
 * @param array<string, string> $choices race => module
 * @param callable(string): string $fields the form's fields for a choice
 */
function resurrection_day_race_page(array $choices, callable $fields): never {
    page_header('Choose Your Race');
    resurrection_day_stay();
    rawoutput(resurrection_day_choice_html());
    if ($choices === []) {
        rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_text("No races were installed in this game. So we'll call you a 'human' and get on with it.")]));
        rawoutput(resurrection_day_form($fields(RESURRECTION_RACE_FALLBACK), resurrection_day_text('Continue')));
        page_footer();
        exit;
    }
    rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_text('Where do you recall growing up?')]));
    $cards = '';
    foreach ($choices as $race => $module) {
        [$icon, $gives] = resurrection_day_race_gives($race);
        $cards .= resurrection_day_card(static fn () => modulehook('chooserace', [], false, $module), translate_inline($race, 'module-' . $module), resurrection_day_race_art($race),
            resurrection_day_part('choicegives', ['icon' => resurrection_day_icon($icon, 20), 'text' => $gives]), '', $fields($race));
    }
    rawoutput(resurrection_day_part('choices', ['three' => '', 'cards' => $cards]));
    page_footer();
    exit;
}

/**
 * Choose Your Specialty.
 *
 * @param array<string, string> $choices specialty => module
 * @param callable(string): string $fields the form's fields for a choice
 */
function resurrection_day_specialty_page(array $choices, callable $fields): never {
    page_header('Choose Your Specialty');
    resurrection_day_stay();
    rawoutput(resurrection_day_choice_html());
    if ($choices === []) {
        rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_text("Since there are no suitable specialties available, we'll make you a student of the mystical powers and get on with it.")]));
        rawoutput(resurrection_day_form($fields(RESURRECTION_SPECIALTY_FALLBACK), resurrection_day_text('Continue')));
        page_footer();
        exit;
    }
    rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_text('What do you recall doing as a child?')]));
    $cards = '';
    foreach ($choices as $specialty => $module) {
        [$name, $icon, $abilities] = RESURRECTION_DAY_SPECIALTIES[$specialty];
        $skills = '';
        foreach ($abilities as $ability => $does) {
            $skills .= resurrection_day_part('choiceskill', ['name' => resurrection_day_text($ability), 'text' => resurrection_day_text($does)]);
        }
        $cards .= resurrection_day_card(static fn () => modulehook('choose-specialty', [], false, $module), translate_inline($name, 'module-' . $module),
            resurrection_day_icon($icon, 44), '',
            resurrection_day_part('choiceskills', ['skills' => $skills]), $fields($specialty));
    }
    rawoutput(resurrection_day_part('choices', ['three' => ' rz-choices-three', 'cards' => $cards]));
    page_footer();
    exit;
}

// ---------------------------------------------------------------------------------------------------------------------
// The day.
// ---------------------------------------------------------------------------------------------------------------------

/** Where today goes on: the page the new day interrupted, or the village. */
function resurrection_day_route(): string {
    global $session;
    $route = cmd_sanitize((string)$session['user']['restorepage']);
    if ($route === '' || preg_match('/^(?:newday|badnav|graveyard)\.php/', $route)) $route = 'village.php';
    return $route;
}

function resurrection_day_route_is_village(): bool {
    return preg_match('/^village\.php(?:\?|$)/', resurrection_day_route()) === 1;
}

/** The village the player is in, as village.php finds it: their place, or the capital when that is no village. */
function resurrection_day_village(): string {
    global $session;
    $capital = getsetting('villagename', LOCATION_FIELDS);
    $places = modulehook('validlocation', [$capital => 'village']);
    $place = (string)$session['user']['location'];
    return trim(full_sanitize(isset($places[$place]) ? $place : (string)$capital));
}

/** Name the way on, for the page's one gold button: $to with the village's name in it, or "Go On" to anywhere else. */
function resurrection_day_way_on(string $to = 'Go On to %s'): void {
    addnav(resurrection_day_route_is_village() ? [$to, resurrection_day_village()] : 'Go On', resurrection_day_route());
}

/** The gold button of a day's page with a quiet link beside it, where page_footer() puts the way on. */
function resurrection_day_bar(string $more): string {
    return resurrection_placed_way(static fn (string $link, string $text, string $key): string => resurrection_day_part('daybar', [
        'button' => resurrection_day_part('dayway', ['link' => $link, 'accesskey' => $key, 'text' => resurrection_plain_text($text)]), 'more' => $more]));
}

/** A New Day Awaits: the form that begins it, and the letters that came meanwhile. $fields is the form's. */
function resurrection_day_waiting_page(string $fields): never {
    global $session;
    page_header('A New Day Awaits');
    resurrection_day_stay();
    rawoutput(resurrection_day_choice_html());
    rawoutput(resurrection_day_form($fields, resurrection_day_part('daytwo', ['text' => resurrection_day_text('Begin Your Day'),
        'note' => resurrection_day_text(empty($session['user']['alive']) ? 'You come back to life, with all your fights' : 'Your fights and hit points come back')])));
    rawoutput(resurrection_day_letters());
    page_footer();
    exit;
}

/** "While You Slept": the newest unread letters' subjects, as the inbox shows them, or nothing. Nothing is marked read. */
function resurrection_day_letters(): string {
    global $session;
    require_once __DIR__ . '/mail_view.php';
    require_once __DIR__ . '/../src/Security/MailContent.php';
    $acctid = (int)$session['user']['acctid'];
    $count = (int)db_query('SELECT COUNT(*) AS letters FROM ' . db_prefix('mail') . ' WHERE msgto=? AND seen=0', true, [$acctid])[0]['letters'];
    if ($count === 0) return '';
    $items = '';
    tlschema('mail');
    foreach (db_query('SELECT subject,msgfrom FROM ' . db_prefix('mail') . ' WHERE msgto=? AND seen=0 ORDER BY sent DESC, messageid DESC LIMIT ' . RESURRECTION_DAY_LETTERS, true, [$acctid]) as $row) {
        $subject = resurrection_mail_plain(resurrection_mail_row($row, ['subject'])['subject']);
        if (trim($subject) === '') $subject = resurrection_mail_plain(translate_inline('`i(No Subject)`i'));
        $items .= resurrection_day_part('daysleptitem', ['icon' => resurrection_day_icon('mail', 40), 'subject' => $subject]);
    }
    tlschema();
    if ($count > RESURRECTION_DAY_LETTERS) {
        $items .= resurrection_day_part('daysleptitem', ['icon' => '', 'subject' => resurrection_day_text('and %s more', $count - RESURRECTION_DAY_LETTERS)]);
    }
    return resurrection_day_part('dayslept', ['title' => resurrection_day_text('While You Slept'), 'items' => $items,
        'where' => resurrection_day_text('The letters are in your mail.')]);
}

/** The page of a day already begun: what was kept of it, or of the choice made on it, or the small page. */
function resurrection_day_begun_page(): never {
    $kept = resurrection_day_kept();
    if (isset($kept['turnstoday'])) {
        if ($kept['first']) resurrection_day_first_page($kept);
        resurrection_day_new_page($kept);
    }
    if (isset($kept['choice'])) resurrection_day_chosen_page($kept['choice']);
    page_header('A New Day');
    resurrection_day_stay();
    output_notl('%s`0', translate_inline('Your day has already begun.'));
    resurrection_small_page();
    resurrection_day_way_on();
    page_footer();
    exit;
}

/**
 * A choice made on a day already begun: its name, its words and the way on.
 *
 * @param array{question: string, value: string, words: string} $choice
 */
function resurrection_day_chosen_page(array $choice): never {
    [$module, $name] = $choice['question'] === 'race' ? ['race' . strtolower($choice['value']), $choice['value']]
        : [RESURRECTION_SPECIALTY_MODULES[$choice['value']], RESURRECTION_DAY_SPECIALTIES[$choice['value']][0]];
    tlschema('module-' . $module);
    page_header($name);
    tlschema();
    resurrection_day_stay();
    rawoutput(resurrection_day_part('daystory', ['words' => $choice['words']]));
    rawoutput(resurrection_placed_way('resurrection_big_link'));
    resurrection_day_way_on();
    page_footer();
    exit;
}

/**
 * Your First Day: what the character has, what to do first, and the whole story under it.
 *
 * @param array<string, mixed> $day what resurrection_day_keep() kept
 */
function resurrection_day_first_page(array $day): never {
    global $session;
    $user = $session['user'];
    page_header('Your First Day');
    resurrection_page_scene('village', resurrection_day_village());
    resurrection_day_stay();
    $fights = (int)$user['turns'];
    rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_text('You have %s, %s, %s gold and %s today.',
        $user['weapon'] === 'Fists' ? translate_inline('your fists') : sprintf_translate('your %s', $user['weapon']),
        $user['armor'] === 'T-Shirt' ? translate_inline('a T-shirt') : sprintf_translate('your %s', $user['armor']),
        number_format((int)$user['gold']), $fights === 1 ? translate_inline('1 forest fight') : sprintf_translate('%s forest fights', number_format($fights)))]));
    rawoutput(resurrection_day_first_things());
    // The primer is a popup page, as the header's Petition for Help: it opens beside the game and changes nothing in it.
    rawoutput(resurrection_day_bar(resurrection_day_part('daymore', ['link' => 'petition.php?op=primer',
        'attributes' => ' target="_blank" rel="noopener"' . resurrection_popup_attributes('550x300', true), 'text' => resurrection_day_text('Read the New Player Primer')])));
    resurrection_day_way_on('Enter %s');
    foreach ([$day['choice']['words'] ?? '', $day['before'], $day['opening'] . $day['story']] as $words) resurrection_day_story($words);
    page_footer();
    exit;
}

/** "Do These First". */
function resurrection_day_first_things(): string {
    require_once __DIR__ . '/service_authority.php';
    $price = resurrection_day_weapon_price();
    $things = [
        ['Buy a weapon.', $price === null ? '' : resurrection_day_text(resurrection_day_village() === trim(full_sanitize(getsetting('villagename', LOCATION_FIELDS)))
            ? "MightyE's sells one for %s gold." : 'The weapon shop sells one for %s gold.', number_format($price))],
        ['Go into the forest.', resurrection_day_text('Winning pays gold and experience.')],
        ['Get healed.', resurrection_day_text(resurrection_healer_cost() === 0 ? "The healer's in the forest, free at level 1." : "The healer's in the forest.")],
        // forestdefeat() (lib/forestoutcomes.php) takes all the gold a player carries.
        ['Bank your gold.', resurrection_day_text('Die and you lose what you carry.')],
    ];
    $items = '';
    foreach ($things as [$what, $why]) $items .= resurrection_day_part('dayfirstitem', ['what' => resurrection_day_text($what), 'why' => $why]);
    return resurrection_day_part('dayfirst', ['title' => resurrection_day_text('Do These First'), 'items' => $items]);
}

/** The cheapest weapon the shop lists for sale to this player (weapons.php), or null when it has none. */
function resurrection_day_weapon_price(): ?int {
    global $session;
    require_once __DIR__ . '/equipment_authority.php';
    $prices = [];
    $tier = resurrection_equipment_tier(resurrection_equipment_shop('weapon'), (int)$session['user']['dragonkills']);
    foreach (db_query('SELECT * FROM ' . db_prefix('weapons') . ' WHERE level=? ORDER BY damage ASC', true, [$tier]) as $row) {
        $row = modulehook('modify-weapon', $row);
        if (($row['skip'] ?? null) !== true && empty($row['unavailable'])) $prices[] = (int)$row['value'];
    }
    return $prices === [] ? null : min($prices);
}

/**
 * A New Day: its first lines, what it brought as a list, the way on, then the words of the choice that began it, if one
 * did, and every other line it printed.
 *
 * @param array<string, mixed> $day what resurrection_day_keep() kept
 */
function resurrection_day_new_page(array $day): never {
    page_header('A New Day');
    resurrection_page_scene('village', resurrection_day_village());
    resurrection_day_stay();
    rawoutput(resurrection_day_part('lead', ['text' => resurrection_day_trim($day['opening'])]));
    rawoutput(resurrection_day_list($day));
    $news = '';
    if (resurrection_day_route_is_village()) {
        addnav('', 'news.php');
        $news = resurrection_day_part('daymore', ['link' => 'news.php', 'attributes' => '', 'text' => resurrection_day_text('Read the Daily News')]);
    }
    rawoutput(resurrection_day_bar($news));
    resurrection_day_way_on();
    foreach ([$day['choice']['words'] ?? '', $day['before'], $day['story']] as $words) resurrection_day_story($words);
    page_footer();
    exit;
}

/** Lines the day printed, whole. */
function resurrection_day_story(string $words): void {
    $words = resurrection_day_trim($words);
    if ($words !== '') rawoutput(resurrection_day_part('daystory', ['words' => $words]));
}

/**
 * What a day brought, a row each with its icon. For the new day, and for any page that ends one the same way.
 *
 * - turns, turnstoday: the forest fights, and the text the day and its modules built of where they came from
 * - mount: the mount's name in a sentence ("your Pony"); spirits: from -2 to 2
 * - hitpoints, maxhitpoints
 * - bank: null with nothing in the bank, or before, change (gold), rate (percent) and none ('', 'work' or 'limit': the
 *   game's reason for no interest), limit
 * - uses: null, or the special ability uses; specialty
 *
 * @param array<string, mixed> $day
 */
function resurrection_day_list(array $day): string {
    $rows = resurrection_day_row('turns', number_format($day['turns']), $day['turns'] === 1 ? 'forest fight' : 'forest fights',
        resurrection_day_reasons($day['turnstoday'], $day['turns'], $day['mount'], $day['spirits']));
    $rows .= resurrection_day_row('hitpoints', number_format($day['hitpoints']), $day['hitpoints'] === 1 ? 'hit point' : 'hit points',
        $day['hitpoints'] >= $day['maxhitpoints'] ? resurrection_day_text('Fully healed') : '');
    $bank = $day['bank'];
    if ($bank !== null) {
        $debt = $bank['before'] < 0;
        $grew = $debt ? -$bank['change'] : $bank['change'];
        $rows .= resurrection_day_row('gold', ($grew < 0 ? '-' : '+') . number_format(abs($grew)), $debt ? 'gold owed to the bank' : 'gold in the bank',
            match ($bank['none']) {
                'work' => resurrection_day_text('No interest today. The bankers only pay those who work for it.'),
                'limit' => resurrection_day_text('No interest today. The bank pays none on %s gold or more.', number_format($bank['limit'])),
                default => resurrection_day_text('%s%% interest', (string)$bank['rate']),
            });
    }
    if ($day['uses'] !== null) {
        [$name, $icon] = RESURRECTION_DAY_SPECIALTIES[$day['specialty']];
        $rows .= resurrection_day_row($icon, number_format($day['uses']), $day['uses'] === 1 ? 'special ability use' : 'special ability uses',
            resurrection_plain_text(translate_inline($name, 'module-' . RESURRECTION_SPECIALTY_MODULES[$day['specialty']])));
    }
    return resurrection_day_part('daylist', ['rows' => $rows]);
}

/** One row of the list. $note is HTML. */
function resurrection_day_row(string $icon, string $number, string $words, string $note): string {
    return resurrection_day_part('dayrow', ['icon' => resurrection_day_icon($icon, 28), 'number' => htmlspecialchars($number, ENT_QUOTES, 'UTF-8'),
        'words' => resurrection_day_text($words), 'note' => $note]);
}

/**
 * Where a day's forest fights came from, in words, from the text the day and its modules built ("Base: 10, Spirits: 1").
 * A part the page does not know keeps the name its module gave it. Nothing, when the parts cannot all be read or do not
 * add up to $turns: then only the number stands.
 */
function resurrection_day_reasons(string $turnstoday, int $turns, string $mount, int $spirits): string {
    $parts = '/(?:\A|, )([^,:]+): ?([+-]?[0-9]{1,9})(?=, |\z)/';
    if (preg_match_all($parts, $turnstoday, $found, PREG_SET_ORDER) < 1 || implode('', array_column($found, 0)) !== $turnstoday) return '';
    if (array_sum(array_map(static fn (array $part): int => (int)$part[2], $found)) !== $turns) return '';
    $known = array_fill_keys(array_keys(RESURRECTION_DAY_REASONS), []);
    $others = [];
    foreach ($found as [, $label, $number]) {
        $number = (int)$number;
        if ($number === 0 && $label !== 'Base') continue;
        $words = RESURRECTION_DAY_REASONS[$label] ?? null;
        if ($label === 'Spirits' && abs($number) === 2 && $number === $spirits) $words = ['%s for very high spirits', '%s lost to very low spirits'];
        // A resurrection's spirits are its own, -6, and its part is what coming back costs or gives (maintenance task 62).
        if ($label === 'Spirits' && $spirits === -6) $words = ['%s for coming back', '%s lost to coming back'];
        $values = [number_format(abs($number))];
        if ($label === 'Mount') $values[] = $mount;
        if ($words === null) [$words, $values] = [['%s from %s', '%s lost to %s'], [...$values, $label]];
        $text = resurrection_day_text($words[$number < 0 ? 1 : 0], ...$values);
        if (isset($known[$label])) $known[$label][] = $text;
        else $others[] = $text;
    }
    return implode(', ', array_merge(...array_values($known), ...[$others]));
}
