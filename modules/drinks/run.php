<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function drinks_run_private(){
	require_once("modules/drinks/misc_functions.php");
	require_once("lib/partner.php");

	global $session;
	$partner = get_partner();
	$act = httpget('act');
	if ($act=="editor"){
		drinks_editor();
	}elseif ($act=="buy"){
        require_once 'modules/drinks/security.php';
        require_once 'lib/shop_view.php';
        try { $id = \Resurrection\Http\Input::integer($_GET,'id',0,1); }
        catch (InvalidArgumentException $error) { drinks_refuse(400, 'Invalid drink ID. Nothing was changed.'); }
        $post = $_SERVER['REQUEST_METHOD']==='POST';
        // A form sent again gets the page its first press gave (maintenance task 60).
        if ($post) resurrection_fight_form_again();
        $rows=db_query('SELECT * FROM ' . db_prefix('drinks') . ' WHERE drinkid=? AND active=1',true,[$id]);
        if (count($rows)!==1) drinks_refuse(404, 'Drink unavailable. Nothing was changed.');
        $row=$rows[0];
        $drinktext=modulehook('drinks-text',drinks_gettexts());
        $result=null;
        if ($post) {
            // A scope of its own for each drink, bound to the price its button says, which the purchase checks again.
            $price = (string)((int)$session['user']['level']*(int)$row['costperlevel']);
            resurrection_shop_consume('drinks-buy-'.$id, drinks_bar_context($id, $price), static function () use ($id, $drinktext): void { drinks_reason($id, $drinktext); });
            try { $result=drinks_purchase($id, $price); }
            catch (DomainException $error) {
                drinks_reason($id, $drinktext, true);
                drinks_refuse(400, 'Drink unavailable, limit reached, or insufficient funds. Nothing was changed.');
            }
            $row=$result['drink'];
        }
        // The bar's page (maintenance task 60): the answer, the drinks as they are now, and the way back. The inn's bar
        // is the barkeep's; a module's (a return link among its texts) has its own title, words and picture.
        $own = ($drinktext['return'] ?? '') > '' && is_string($drinktext['returnlink'] ?? null);
        if ($own || $drinktext['title'] !== getsetting('innname', LOCATION_INN)) {
            // The title is a value of the header's, so that a % in it is a letter (maintenance task 91; until then the page had no title).
            $title = drinks_title($drinktext);
            tlschema('notranslate');
            page_header('%s', $title);
            tlschema();
        } else {
            tlschema('inn');
            page_header("%s the Barkeep", sanitize($drinktext['barkeep']));
            tlschema();
        }
        if ($own) {
            require_once 'src/Ui/Art.php';
            resurrection_page_scene(\Resurrection\Ui\Art::FALLBACK, trim(full_sanitize((string)$drinktext['title'])));
        }
        if ($result!==null) {
            // 1.1.2's words: what you demand, then what he pours, and who hears of it.
            $remark=str_replace(['{lover}','{barkeep}'],[$partner.'`0',$drinktext['barkeep'].'`0'],$row['remarks']);
            if (count($drinktext['drinksubs'])>0) $remark=preg_replace(array_keys($drinktext['drinksubs']),array_values($drinktext['drinksubs']),$remark);
            $lines = [drinks_words($drinktext, 'demand').'.', resurrection_shop_words($remark)];
            $gains = [];
            foreach (['turns' => ['`&You feel vigorous!`n', '`&You feel lethargic!`n'], 'hp' => ['`&You feel healthy!`n', '`&You feel sick!`n']] as $what => [$up, $down]) {
                $change = (int)$result[$what];
                if ($change === 0) continue;
                $gains[] = [$what === 'hp' ? 'hitpoints' : 'turns', ($change > 0 ? '+' : '-').number_format(abs($change)),
                    trim(full_sanitize((string)translate_inline($change > 0 ? $up : $down)))];
            }
            $lost = $gains !== [] && max((int)$result['turns'], (int)$result['hp']) <= 0;
            resurrection_shop_answer(trim(full_sanitize((string)$row['name'])), $lines, $gains, $lost);
        } elseif ((int)$session['user']['level']*(int)$row['costperlevel'] > (int)$session['user']['gold']
                && !drinks_too_drunk() && !($row['harddrink'] && drinks_hard_done())) {
            // The answer to the quiet link: 1.1.2's line, which the port had lost.
            $row['allowdrink'] = 1;
            if (!empty(modulehook('drinks-check', $row)['allowdrink'])) {
                resurrection_shop_answer((string)translate_inline('Not Enough Gold'), drinks_nomoney_words($drinktext, (string)$row['name']), [], true);
            }
        }
        drinks_bar($drinktext);
		if ($own){
			tlschema($drinktext['schemas']['return']);
			$words = (string)translate_inline($drinktext['return']);
			tlschema();
			$key = '';
			if (substr($words, 1, 1) === '?') { $key = strtoupper($words[0]); $words = substr($words, 2); }
			rawoutput(drinks_back_link($drinktext['returnlink'], $key, $words));
			require_once("lib/villagenav.php");
			villagenav();
		}else{
			tlschema($drinktext['schemas']['return']);
			$words = resurrection_shop_format('Go Back to Talking to %s', [trim(full_sanitize((string)getsetting("barkeep", "`tCedrik")))]);
			rawoutput(drinks_back_link('inn.php?op=bartender', 'G', $words));
			addnav("I?Return to the Inn","inn.php");
			tlschema();
		}
		page_footer();
	}
}

/**
 * A bar's title, translated in its own namespace; its T, if there is one, waits for the heading it goes into.
 * @param array<string, mixed> $drinktext drinks_gettexts() through drinks-text
 */
function drinks_title(array $drinktext): string {
    $schema = (string)($drinktext['schemas']['title'] ?? '');
    return (string)translate((string)$drinktext['title'], $schema !== '' ? $schema : 'module-drinks');
}

/**
 * A refused drink in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * the bar the drink was ordered at: the page the drinks' texts name for a bar of a module's own (the dwarves' Great
 * Kegs of Ale), else the inn's bartender, whose GET only shows the drinks; the Shades for the dead.
 */
function drinks_refuse(int $status, string $message): never {
    global $session;
    require_once 'modules/drinks/misc_functions.php';
    require_once 'lib/inn_economy.php';
    $texts = modulehook('drinks-text', drinks_gettexts());
    $own = ($texts['return'] ?? '') > '' && is_string($texts['returnlink'] ?? null);
    // The refusal's title is a text of its own, so a % of the bar's is written as such a text has it.
    $title = $own && is_string($texts['title'] ?? null) ? drinks_title($texts) : (is_string($texts['title'] ?? null) ? $texts['title'] : getsetting('innname', LOCATION_INN));
    resurrection_refuse_page($status, $message, str_replace('%', '%%', sanitize($title)), $message,
        !empty($session['user']['alive']) ? ($own ? ['Return to the bar', $texts['returnlink']] : RESURRECTION_INN_BARTENDER_WAY) : null);
}
?>
