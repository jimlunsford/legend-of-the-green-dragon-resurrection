<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function drinks_dohook_private($hookname,$args) {
	global $session;

	switch($hookname) {
	case "dragonkill":
		set_module_pref("drunkeness",0);
		break;
	case "ale":
		// The drinks as rows in the page (maintenance task 60); until then links of the menu, with a page that asked first.
		require_once("modules/drinks/misc_functions.php");
		drinks_bar(modulehook("drinks-text",drinks_gettexts()));
		break;
	case "newday":
		set_module_pref("harddrinks", 0);
		$drunk = get_module_pref("drunkeness");
		if ($drunk > 66) {
			output("`n`&Waking up in the gutter after your last little 'adventure with alcohol', you `\$lose 1`& turn crawling back to your normal lodging.`n");
			$args['turnstoday'] .= ", Hangover: -1";
			$session['user']['turns']--;
			// Sanity check
			if ($session['user']['turns'] < 0) $session['user']['turns'] = 0;
		}
		set_module_pref("drunkeness",0);
		break;
	case "header-graveyard":
		set_module_pref("drunkeness",0);
		break;
	case "soberup":
		$soberval = $args['soberval'];
		$sobermsg = $args['sobermsg'];
		$drunk = get_module_pref("drunkeness");
		if ($drunk > 0) {
			$drunk = round($drunk * $soberval, 0);
			set_module_pref("drunkeness", $drunk);
			if ($sobermsg) {
				if ($args['schema']) tlschema($args['schema']);
				output($sobermsg);
				if ($args['schema']) tlschema();
			}
		}
		break;
	case "commentary":
		if (($session['user']['superuser'] & SU_IS_GAMEMASTER) && substr($args['commentline'], 0, 5) == "/game") break;
		require_once("modules/drinks/drunkenize.php");
		$drunk = get_module_pref("drunkeness");
		if ($drunk > 50) {
			$args['commenttalk'] = "drunkenly {$args['commenttalk']}";
		}
		$commentline = $args['commentline'];
		if (substr($commentline, 0, 1) != ":" &&
				substr($commentline, 0, 2) != "::" &&
				substr($commentline, 0, 3) != "/me" &&
				$drunk > 0) {
			$args['commentline'] = drinks_drunkenize($commentline, $drunk);
		}
		break;
	case "superuser":
		if (($session['user']['superuser'] & SU_EDIT_USERS) || get_module_pref("canedit")) {
			addnav("Module Configurations");
			// Stick the admin=true on so that when we call runmodule it'll
			// work to let us edit drinks even when the module is deactivated.
			// Named as its page is (Maintenance task 13; "Drinks" since task 81): the staff shell lists it under World, Module editors.
			addnav("Drinks","runmodule.php?module=drinks&act=editor&admin=true");
		}
		break;
	}//end select
	return $args;
}//end function
?>
