<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/graveyard_view.php';
require_once __DIR__ . '/shop_view.php';
/**
 * The Hunter's Lodge at its door and on its points (maintenance task 66, approved by Jim on 2026-12-22, the door on
 * 2026-12-25; docs/UI-DESIGN-SPEC.md, "The lodge's door and points"): how to get points, a row each; what points buy,
 * which the modules list; and 1.1.2's words about points that the rows do not say. Inviting friends counts points with the
 * same words. The markup is this file's, not the template's, so that a host's own copy of an older template has it too.
 */

/** "1 point" or "25 points", translated in the page's namespace. */
function resurrection_lodge_points(int $points): string {
    return $points === 1 ? (string)translate_inline('1 point') : resurrection_shop_format('%s points', [number_format($points)]);
}

/** What a slain dragon pays, by The Lodge's Book (modules/lodgebook.php, maintenance task 87): 0 while it is off or pays none. */
function resurrection_lodge_kill_points(): int {
    if (!is_module_active('lodgebook')) return 0;
    $points = get_module_setting('killpoints', 'lodgebook');
    return is_numeric($points) ? max(0, (int)$points) : 0;
}

/**
 * How to get points, a row each, in their order; a later task adds its own row here. A slain dragon is first, while The
 * Lodge's Book is on and pays for one (maintenance task 87). Inviting a friend is there while the
 * host pays for it (refereraward). The staff's row is the donator_point_messages hook's own default message: where a
 * module takes it out or puts another in its place, the row goes.
 *
 * @return list<string> resurrection_shop_row()'s
 */
function resurrection_lodge_ways(bool $staff): array {
    $rows = [];
    $kill = resurrection_lodge_kill_points();
    if ($kill > 0) {
        $rows[] = resurrection_shop_row([
            'name' => resurrection_plain_text((string)translate_inline('Slay the Green Dragon')),
            'line' => resurrection_plain_text(resurrection_shop_format('%s for each one.', [resurrection_lodge_points($kill)])),
            'side' => '',
        ]);
    }
    $reward = (int)getsetting('refereraward', 25);
    if ($reward > 0) {
        $line = resurrection_shop_format('%s when someone you invited reaches level %s.',
            [resurrection_lodge_points($reward), number_format((int)getsetting('referminlevel', 4))]);
        $name = (string)translate_inline('Invite a Friend');
        $rows[] = resurrection_shop_row([
            'name' => resurrection_plain_text($name),
            'line' => resurrection_plain_text($line),
            'side' => resurrection_shop_link('referral.php', resurrection_plain_text((string)translate_inline('Invite')), $name, 'rz-button-primary'),
        ]);
    }
    if ($staff) {
        $rows[] = resurrection_shop_row([
            'name' => resurrection_plain_text((string)translate_inline('From the Staff')),
            'line' => resurrection_plain_text((string)translate_inline('They give points when they see fit.')),
            'side' => '',
        ]);
    }
    return $rows;
}

/**
 * The two lists: "How to Get Points" and "What Points Buy". The hooks are 1.1.2's, with their arguments:
 * donator_point_messages, whose default message is the staff's row and whose other messages stand under the rows, and
 * pointsdesc, whose modules list what they sell.
 */
function resurrection_lodge_lists(): void {
    $default = tl("`7Contributor points are granted by this server's staff.");
    $points_messages = modulehook("donator_point_messages", array('messages'=>array('default'=>$default)));
    $messages = is_array($points_messages['messages'] ?? null) ? $points_messages['messages'] : [];
    $staff = ($messages['default'] ?? null) === $default;
    if ($staff) unset($messages['default']);
    $rows = resurrection_lodge_ways($staff);
    rawoutput(resurrection_shop_head((string)translate_inline('How to Get Points'))
        . ($rows === [] ? '' : '<ul class="rz-wares rz-howto">' . implode('', $rows) . '</ul>'));
    rawoutput(resurrection_dead_module(resurrection_village_heard(static function () use ($messages): void {
        foreach ($messages as $message) output_notl($message, true);
    })));
    rawoutput(resurrection_shop_head((string)translate_inline('What Points Buy')));
    $count = 0;
    $heard = resurrection_village_heard(static function () use (&$count): void {
        $args = modulehook("pointsdesc", array("format"=>"`#&#149;`7 %s`n", "count"=>0));
        $count = $args['count'] ?? 0;
    });
    rawoutput(resurrection_dead_module($heard));
    if ($count == 0) rawoutput(resurrection_shop_note(resurrection_plain_text((string)translate_inline("There's nothing to buy with points here yet.")), 'rz-nothing-yet'));
}

/**
 * 1.1.2's words about points that the rows do not say, whole, in the page's text color. Its line about who grants points is
 * the staff's row, and its line about what a referral is worth is the invite row; the two about referring are said while the
 * host pays for one.
 */
function resurrection_lodge_words(): void {
    $lines = [
        resurrection_dead_line("\"`&But what are points,`7\" you ask?"),
        resurrection_dead_line("Points can be redeemed for various advantages in the game."),
        resurrection_dead_line("You'll find access to these advantages in the Hunter's Lodge."),
        resurrection_dead_line("As time goes on, more advantages will likely be added, which can be purchased when they are made available.`n`n"),
        resurrection_dead_line("Even one contributor point will gain you a membership card to the Hunter's Lodge, an area reserved exclusively for contributors.`n`n"),
    ];
    // yes, "referer" is misspelt here, but the game setting was also misspelt
    if (getsetting("refereraward", 25)) {
        $lines[] = resurrection_dead_line("There is another way that you can obtain points: by referring other people to our site!");
        $lines[] = resurrection_dead_line("Even one person making it to level %s will gain you access to the Hunter's Lodge.`n`n", [getsetting("referminlevel", 4)]);
    }
    $lines[] = resurrection_dead_line("You can also gain contributor points for contributing in other ways that the administration may specify.`n`n");
    rawoutput(resurrection_dead_story($lines, 'rz-shop-story rz-story-after'));
}

/**
 * The guard at the door (a player with no point), as the page and the Points page of one show it: who may go in, the two
 * lists, the guard's story, whole, and the words about points.
 */
function resurrection_lodge_door(): void {
    rawoutput('<p class="rz-lead">' . resurrection_dead_html('A guard stops you at the door. The lodge is for members, and %s makes you a member. You have none yet.',
        ['<b>' . resurrection_plain_text((string)translate_inline('one point')) . '</b>']) . '</p>');
    resurrection_lodge_lists();
    $iname = getsetting("innname", LOCATION_INN);
    rawoutput(resurrection_dead_story([
        resurrection_dead_line("`7You follow a narrow path away from the stables and come across a rustic Hunter's Lodge."),
        resurrection_dead_line("A guard stops you at the door and asks to see your membership card.`n`n"),
        resurrection_dead_line("You pull out your Frequent Boozer Card from %s, with 9 out of the 10 slots punched out with a small profile of %s`0's Head.`n`n",
            [$iname, getsetting('barkeep', '`tCedrik')]),
        resurrection_dead_line("The guard glances at it, advises you not to drink so much, and directs you down the path."),
    ], 'rz-shop-story rz-story-after'));
    resurrection_lodge_words();
}

/** A member's points: what there is to spend, and what was earned when that is more; then the two lists and the words. */
function resurrection_lodge_member_points(int $available, int $earned): void {
    $have = $available === 0 ? (string)translate_inline('no points') : resurrection_lodge_points($available);
    $line = resurrection_dead_html('You have %s to spend.', ['<b>' . resurrection_plain_text($have) . '</b>']);
    if ($earned !== $available) $line .= ' ' . resurrection_dead_html('You have earned %s in all.', [resurrection_plain_text(resurrection_lodge_points($earned))]);
    rawoutput('<p class="rz-lead">' . $line . '</p>');
    resurrection_lodge_lists();
    resurrection_lodge_words();
}

// ---------------------------------------------------------------------------------------------------------------------
// Inside, while The Lodge's Book sells there (maintenance task 87).
// ---------------------------------------------------------------------------------------------------------------------

/**
 * What the lodge pays points for, in one line that says only what is paid, a number each where the two differ, then two
 * links: inviting friends, and the Points page.
 */
function resurrection_lodge_pays(): string {
    $kill = resurrection_lodge_kill_points();
    $friend = max(0, (int)getsetting('refereraward', 25));
    $level = number_format((int)getsetting('referminlevel', 4));
    if ($kill > 0 && $friend === $kill) $line = resurrection_shop_format('You get %s for each dragon you slay, and for each friend you invite who reaches level %s.', [resurrection_lodge_points($kill), $level]);
    elseif ($kill > 0 && $friend > 0) $line = resurrection_shop_format('You get %s for each dragon you slay, and %s for each friend you invite who reaches level %s.', [resurrection_lodge_points($kill), resurrection_lodge_points($friend), $level]);
    elseif ($kill > 0) $line = resurrection_shop_format('You get %s for each dragon you slay.', [resurrection_lodge_points($kill)]);
    elseif ($friend > 0) $line = resurrection_shop_format('You get %s for each friend you invite who reaches level %s.', [resurrection_lodge_points($friend), $level]);
    else $line = '';
    $links = '';
    foreach (['referral.php' => 'Invite Friends', 'lodge.php?op=points' => 'Points'] as $link => $label) {
        if (is_blocked($link)) continue;
        addnav('', $link);
        $links .= ' <a href="' . $link . '">' . resurrection_plain_text((string)translate_inline($label)) . '</a>';
    }
    return resurrection_shop_note(($line === '' ? '' : '<span>' . resurrection_plain_text($line) . '</span>') . $links, 'rz-banknote rz-lodge-pays');
}

/**
 * The hunters' talk, 1.1.2's, on the lodge's own address wherever the page is shown: on the page a purchase gives, its box, its
 * pager and a moderator's buttons lead to lodge.php, not to the purchase.
 */
function resurrection_lodge_talk(): void {
    global $REQUEST_URI;
    $was = [$_SERVER['REQUEST_URI'] ?? null, $_SERVER['SCRIPT_NAME'] ?? null, $REQUEST_URI];
    $elsewhere = basename((string)$was[1]) !== 'lodge.php';
    if ($elsewhere) {
        $_SERVER['SCRIPT_NAME'] = preg_replace('#[^/]*\z#', 'lodge.php', (string)$was[1], 1);
        $_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'];
        $REQUEST_URI = 'lodge.php';
    }
    try {
        // 1.1.2's line over the talk stands under its box now, and ends with a period for its colon, as the village's does.
        resurrection_talk_place('Rugged Hunters', 'hunterlodge', 'Talk quietly', 25, 'says', 'Nearby some other rugged hunters talk.');
    } finally {
        if ($elsewhere) [$_SERVER['REQUEST_URI'], $_SERVER['SCRIPT_NAME'], $REQUEST_URI] = $was;
    }
}

/** 1.1.2's story of the lodge, whole, the guard's greeting with the points earned and left among it, one point read as one. */
function resurrection_lodge_story(int $available, int $earned): string {
    global $session;
    if ($earned === 1) $have = "You have earned `^%s`3 point and have `^%s`3 " . ($available === 1 ? 'point' : 'points') . " available to spend,\"`7 and admits you in.`n`n";
    elseif ($available === 1) $have = "You have earned `^%s`3 points and have `^%s`3 point available to spend,\"`7 and admits you in.`n`n";
    else $have = "You have earned `^%s`3 points and have `^%s`3 points available to spend,\"`7 and admits you in.`n`n";
    return resurrection_dead_story([
        resurrection_dead_line("`7You follow a narrow path away from the stables and come across a rustic Hunter's Lodge."),
        resurrection_dead_line("A guard stops you at the door and asks to see your membership card.`n`n"),
        resurrection_dead_line("Upon showing it to him, he says, `3\"Very good %s, welcome to the J. C. Petersen Hunting Lodge.", [translate_inline($session['user']['sex'] ? "ma'am" : "sir")]),
        resurrection_dead_line($have, [number_format($earned), number_format($available)]),
        resurrection_dead_line("You enter a room dominated by a large fireplace at the far end."),
        resurrection_dead_line("The wood-panelled walls are covered with weapons, shields, and mounted hunting trophies, including the heads of several dragons that seem to move in the flickering light.`n`n"),
        resurrection_dead_line("Many high-backed leather chairs fill the room."),
        resurrection_dead_line("In the chair closest to the fire sits J. C. Petersen, reading a heavy tome entitled \"Alchemy Today.\"`n`n"),
        resurrection_dead_line("As you approach, a large hunting dog at his feet raises her head and looks at you."),
        resurrection_dead_line("Sensing that you belong, she lays down and goes back to sleep.`n`n"),
    ], 'rz-shop-story rz-story-after');
}

/**
 * The lodge inside, under its title (approved by Jim on 2026-12-25; docs/UI-DESIGN-SPEC.md, "The lodge inside"): the points to
 * spend, what they buy ($rows, resurrection_shop_row()'s, The Lodge's Book's), what the lodge hook of a host's module prints
 * under the shelf, what pays points, the talk and the story. The page a purchase gives is the same, under its answer.
 *
 * @param list<string> $rows
 */
function resurrection_lodge_inside(array $rows): void {
    global $session;
    tlschema('lodge');
    $earned = (int)$session['user']['donation'];
    $available = max(0, $earned - (int)$session['user']['donationspent']);
    $have = $available === 0 ? (string)translate_inline('no points') : resurrection_lodge_points($available);
    rawoutput('<p class="rz-lead">' . resurrection_dead_html('You have %s to spend.', ['<b>' . resurrection_plain_text($have) . '</b>']) . '</p>'
        . resurrection_shop_head((string)translate_inline('What Points Buy'))
        . ($rows === [] ? resurrection_shop_note(resurrection_plain_text((string)translate_inline("There's nothing to buy with points here yet.")), 'rz-nothing-yet')
            : '<ul class="rz-wares rz-lodge-wares">' . implode('', $rows) . '</ul>'));
    addnav("Use Points");
    rawoutput(resurrection_dead_module(resurrection_village_heard(static function (): void { modulehook("lodge"); })) . resurrection_lodge_pays());
    resurrection_lodge_talk();
    rawoutput(resurrection_lodge_story($available, $earned));
    tlschema();
}
