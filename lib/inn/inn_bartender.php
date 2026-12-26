<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../inn_economy.php';
require_once __DIR__ . '/../inn_view.php';
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($act==""){
	// His drinks, how drunk you are, what else he has, then his talk (maintenance task 60).
	addnav_notl(sanitize($barkeep));
	addnav("B?Bribe Him to Talk","inn.php?op=bartender&act=bribe");
	addnav("Drinks");
	modulehook("ale", array());
	rawoutput(resurrection_inn_else((string)$barkeep));
	resurrection_inn_talk((string)$barkeep);
}elseif ($act=="bribe"){
	// A bribe (maintenance task 61): six offers, one press each. What it costs, its odds and every check are as they were.
	$type = '';
	$amt = 0;
	try {
		// Only the tiers offered for this level, by type; the server knows the amount.
		$type = \Resurrection\Http\Input::choice($_GET, 'type', ['', 'gem', 'gold'], '');
		$amt = $type === '' ? 0 : \Resurrection\Http\Input::integer($_GET, 'amt', 0, 1);
		if ($type !== '' && !in_array($amt, resurrection_inn_bribe_tiers((int)$session['user']['level'])[$type], true)) {
			throw new InvalidArgumentException('Bribe not offered.');
		}
	} catch (InvalidArgumentException $error) {
		// The amount this session's own button said, gone with a level: the same refusal, saying so.
		resurrection_inn_refuse(400, $post && resurrection_inn_own_token("inn-bribe-$type-$amt") ? 'Your situation changed. Return to the bartender and try again.' : 'Invalid bribe.', RESURRECTION_INN_BRIBE_WAY);
	}
	if ($type=="" || !$post){
		// GET only displays: the offers, and for one the purse is short of, what he says to it.
		if ($type !== '' && $session['user'][$type == "gem" ? 'gems' : 'gold'] < $amt) {
			resurrection_shop_answer((string)translate_inline($type == "gem" ? 'Not Enough Gems' : 'Not Enough Gold'), [implode('`n`n', array_map('resurrection_shop_trim', resurrection_inn_bribe_short($type, $amt, (string)$barkeep)))], [], true);
			resurrection_inn_bribe_page((string)$barkeep, false);
		} else {
			resurrection_inn_bribe_page((string)$barkeep, true);
		}
	}else{
		try {
			resurrection_inn_fields();
			// A scope of its own for each offer, bound to the amount its button says.
			resurrection_shop_consume("inn-bribe-$type-$amt", resurrection_inn_bribe_bound($type, $amt), resurrection_inn_bribe_why($type, $amt, (string)$barkeep));
			$bribe = resurrection_player_mutation(function () use ($type, $amt, $barkeep) {
				global $session;
				if (!in_array($amt, resurrection_inn_bribe_tiers((int)$session['user']['level'])[$type], true)) throw new DomainException('Bribe not offered.');
				$field = $type == "gem" ? 'gems' : 'gold';
				// Funds are checked on the locked account; a short purse costs nothing, as in 1.1.2.
				if ($session['user'][$field] < $amt) return ['try'=>false];
				$session['user'][$field] -= $amt;
				debuglog($type == "gem" ? "spent $amt gems on bribing $barkeep" : "spent $amt gold bribing $barkeep");
				$chance = resurrection_inn_bribe_chance($type, $amt, (int)$session['user']['level']);
				return ['try'=>true, 'success'=>e_rand(0,100) < $chance];
			});
		} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid bribe.', RESURRECTION_INN_BRIBE_WAY);
		} catch (DomainException $error) { resurrection_inn_refuse(409, 'Your situation changed. Return to the bartender and try again.', RESURRECTION_INN_BRIBE_WAY);
		} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_inn_refuse(500, 'Nothing was paid. Return to the bartender and try again.', RESURRECTION_INN_BRIBE_WAY); }
		if (!$bribe['try']){
			resurrection_shop_answer((string)translate_inline($type == "gem" ? 'Not Enough Gems' : 'Not Enough Gold'), [implode('`n`n', array_map('resurrection_shop_trim', resurrection_inn_bribe_short($type, $amt, (string)$barkeep)))], [], true);
			resurrection_inn_bribe_page((string)$barkeep, false);
		}elseif ($bribe['success']){
			// The answer is server state, used by the service it unlocks.
			$_SESSION['inn_bribe'] = (int)$session['user']['acctid'];
			// The title says what the bribe did.
			// Not as an array, which page_header() would format twice and lose a "%" in his name.
			page_header("%s Will Talk", sanitize($barkeep));
			resurrection_shop_answer((string)translate_inline('It Worked'), [resurrection_shop_words("%s`0 leans over the counter toward you.  \"`%What can I do for you, kid?`0\" he asks.", [$barkeep])]);
			// What he offers today, under the heading in the page: each the link it was, with its key and a line.
			addnav("What Do You Want?");
			if (getsetting("pvp",1)) {
				addnav("Who's Upstairs?","inn.php?op=bartender&act=listupstairs");
			}
			addnav("Tell Me About Colors","inn.php?op=bartender&act=colors");
			if (getsetting("allowspecialswitch", true))
				addnav("Switch Specialty","inn.php?op=bartender&act=specialty");
			// What a module adds after this is the menu's, not the page's.
			addnav("Other");
			rawoutput(resurrection_shop_head((string)translate_inline('What Do You Want?')));
			rawoutput(resurrection_inn_choices('What Do You Want?', [
				'inn.php?op=bartender&act=listupstairs' => (string)translate_inline('Who sleeps here, and which key'),
				'inn.php?op=bartender&act=colors' => (string)translate_inline('For what you say and your name'),
				'inn.php?op=bartender&act=specialty' => (string)translate_inline('Choose another, today'),
			]));
			rawoutput('<p class="rz-hint">' . resurrection_plain_text(translate_inline('He answers one question.')) . '</p>');
		}else{
			$lines = [resurrection_shop_words("%s`0 begins to wipe down the counter top, an act that really needed doing a long time ago.", [$barkeep])];
			if ($type == "gem") {
				if ($amt == 1) {
					$headline = 'Your Gem Is Gone';
					$lines[] = resurrection_shop_words("When he's finished, your gem is gone.");
				} else{
					$headline = 'Your Gems Are Gone';
					$lines[] = resurrection_shop_words("When he's finished, your gems are gone.");
				}
			} else {
				$headline = 'Your Gold Is Gone';
				$lines[] = resurrection_shop_words("When he's finished, your gold is gone.");
			}
			$lines[] = resurrection_shop_words("You inquire about the loss, and he stares blankly back at you.");
			resurrection_shop_answer((string)translate_inline($headline), [implode("\n", $lines)], [], true);
			resurrection_inn_bribe_page((string)$barkeep, false);
		}
	}
}else if ($act=="listupstairs"){
	if (!resurrection_inn_bribed() || !getsetting("pvp",1)) resurrection_inn_refuse(403, 'The bartender has nothing to tell you.', RESURRECTION_INN_BARTENDER_WAY);
	// The list as the fields have it (maintenance task 57), and its refresh as a link in the page.
	resurrection_inn_story([resurrection_shop_words("%s`0 lays out a set of keys on the counter top, and tells you which key opens whose room.  The choice is yours, you may sneak in and attack any one of them.", [$barkeep])]);
	pvplist($iname,"pvp.php", "?act=attack&inn=1");
	addnav("Upstairs");
	addnav("Refresh the List","inn.php?op=bartender&act=listupstairs");
	addnav("Other");
	rawoutput(resurrection_inn_quiet('Upstairs'));
}else if($act=="colors"){
	// What to do, the colors, the box, then his lesson whole.
	rawoutput('<p class="rz-lead">' . resurrection_plain_text(translate_inline('Put a mark before your words and they take its color. It works wherever you talk.')) . '</p>');
	rawoutput(resurrection_inn_color_tiles());
	rawoutput('<p class="rz-hint rz-inn-phone">' . resurrection_plain_text(translate_inline("On a phone it's among the symbols. On an iPhone, hold the apostrophe key.")) . '</p>');
	$testtext = httppost('testtext');
	// The request URI is attacker-influenced; it is escaped as an attribute.
	rawoutput(resurrection_inn_color_box((string)$REQUEST_URI, is_string($testtext) ? $testtext : ''));
	rawoutput(resurrection_focus_marker('input'));
	addnav("",$REQUEST_URI);
	resurrection_inn_story([
		resurrection_shop_words("%s`0 leans on the bar.  \"`%So you want to know about colors, do you?`0\" he asks.", [$barkeep]),
		resurrection_shop_words("You are about to answer when you realize the question was posed in the rhetoric."),
		resurrection_shop_words("%s`0 continues, \"`%To do colors, here's what you need to do.", [$barkeep]),
		[resurrection_shop_words(" First, you use a &#0096; mark (found right above the tab key) followed by 1, 2, 3, 4, 5, 6, 7, !, @, #, $, %, ^, &."), 'html'],
		resurrection_shop_words("Each of those corresponds with a color to look like this:"),
		["`n`1&#0096;1 `2&#0096;2 `3&#0096;3 `4&#0096;4 `5&#0096;5 `6&#0096;6 `7&#0096;7 ", 'samples'],
		["`n`!&#0096;! `@&#0096;@ `#&#0096;# `\$&#0096;\$ `%&#0096;% `^&#0096;^ `&&#0096;& `n", 'samples'],
		resurrection_shop_words("`% Got it?`0\""),
		resurrection_shop_words("`0`n`nThese colors can be used in your name, and in any conversations you have."),
	]);
}else if($act=="specialty"){
	// The switch requires a successful bribe, is allowed by the server setting, and only offers active bundled specialties.
	if (!resurrection_inn_bribed() || !getsetting("allowspecialswitch", true)) resurrection_inn_refuse(403, 'The bartender has nothing to tell you.', RESURRECTION_INN_BARTENDER_WAY);
	$choices = resurrection_specialty_choices();
	$specialtyurl = "inn.php?op=bartender&act=specialty";
	if (!$post){
		// His question, a button for each specialty but the player's own, then the story (maintenance task 61).
		rawoutput('<p class="rz-lead">' . resurrection_plain_text(resurrection_shop_words("`0\"`3What new specialty did you have in mind?`0\"")) . '</p>');
		$own = (string)$session['user']['specialty'];
		$buttons = '';
		foreach (modulehook("specialtynames") as $key=>$name) {
			if (!isset($choices[$key]) || $key === $own) continue;
			$buttons .= resurrection_inn_specialty_button($specialtyurl, (string)$key, (string)$name, $choices);
		}
		if ($buttons === '') rawoutput('<p class="rz-inn-ask">' . resurrection_plain_text(translate_inline("There's no other specialty for you to choose.")) . '</p>');
		else rawoutput('<div class="rz-inn-choices">' . resurrection_template_part('next', ['ways' => $buttons]) . '</div>');
		resurrection_inn_story([
			resurrection_shop_words("\"`2I want to change my specialty,`0\" you announce to %s`0.`n`n", [$barkeep]),
			resurrection_shop_words("With out a word, %s`0 grabs you by the shirt, pulls you over the counter, and behind the barrels behind him.", [$barkeep]),
			resurrection_shop_words("There, he rotates the tap on a small keg labeled \"Fine Swill XXX\"`n`n"),
			resurrection_shop_words("You look around for the secret door that you know must be opening nearby when %s`0 rotates the tap back, and lifts up a freshly filled foamy mug of what is apparently his fine swill, blue-green tint and all.`n`n", [$barkeep]),
			resurrection_shop_words("\"`3What?  Were you expecting a secret room?`0\" he asks.  \"`3Now then, you must be more careful about how loudly you say that you want to change your specialty, not everyone looks favorably on that sort of thing.`n`n"),
		]);
	}else{
		try {
			resurrection_inn_fields(['specialty']);
			$specialty = \Resurrection\Http\Input::choice($_POST, 'specialty', array_keys($choices), '');
			if ($specialty === '') throw new InvalidArgumentException('Specialty required.');
			// A scope of its own for each specialty's button.
			resurrection_shop_consume('inn-specialty-' . $specialty, resurrection_inn_specialty_bound($specialty, $choices), resurrection_inn_specialty_why($specialty));
			resurrection_player_mutation(function () use ($specialty, $choices) {
				global $session;
				$locked = resurrection_specialty_choices(true);
				if ($locked !== $choices || !isset($locked[$specialty])) throw new DomainException('Specialty state changed.');
				// The player's own is not one to change to: it would use the answer for nothing.
				if ((string)$session['user']['specialty'] === $specialty) throw new DomainException('Specialty already chosen.');
				// Only the selection changes: each specialty keeps its stored skill and uses, as the bartender says.
				$session['user']['specialty'] = $specialty;
			});
		} catch (InvalidArgumentException $error) { resurrection_inn_refuse(400, 'Invalid specialty.', RESURRECTION_INN_SPECIALTY_WAY);
		} catch (DomainException $error) { resurrection_inn_refuse(409, 'Your situation changed. Return to the bartender and try again.', RESURRECTION_INN_SPECIALTY_WAY);
		} catch (Throwable $error) { \Resurrection\Http\FailureLog::record($error); resurrection_inn_refuse(500, 'Your specialty was not changed. Return to the bartender and try again.', RESURRECTION_INN_SPECIALTY_WAY); }
		unset($_SESSION['inn_bribe']);
		$names = modulehook("specialtynames");
		resurrection_shop_answer(resurrection_shop_format('Your New Specialty: %s', [trim((string)full_sanitize((string)($names[$specialty] ?? $specialty)))]), [implode("\n", [
			resurrection_shop_words("\"`3Ok then,`0\" %s`0 says, \"`3You're all set.`0\"`n`n\"`2That's it?`0\" you ask him.`n`n", [$barkeep]),
			resurrection_shop_words("\"`3Yep.  What'd you expect, some sort of fancy arcane ritual???`0\"  %s`0 begins laughing loudly.", [$barkeep]),
			resurrection_shop_words("\"`3You're all right, kid... just don't ever play poker, eh?`0`n`n"),
			resurrection_shop_words("\"`3Oh, one more thing.  Your old use points and skill level still apply to that skill, you'll have to build up some points in this one to be very good at it.`0\""),
		])]);
		addnav("Back");
		addnav(array("Go Back to Talking to %s`0", $barkeep), "inn.php?op=bartender");
		addnav("Other");
		rawoutput(resurrection_inn_quiet('Back'));
	}
}
?>
