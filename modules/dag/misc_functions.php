<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// The staff's page is bounty_pages.php's since maintenance task 82b, and the players' table.php's.

function dag_pvpwin($args){
	global $session;
    if (!is_array($args['badguy'] ?? null) || !isset($args['badguy']['acctid'])) throw new DomainException('Missing defeated PvP target.');
    $badguy = $args['badguy'];
	// ***ADDED***
	// By Andrew Senger
	// Added for Bounty Code
	// Bounty Check - Andrew Senger
	// Check for Bounty
    $totgoodamt = 0;
    $totbadamt = 0;
    $result = db_query('SELECT bountyid,amount,setter FROM ' . db_prefix('bounty') . ' WHERE status=0 AND setdate<=? AND target=?', true, [date('Y-m-d H:i:s'), (int)$badguy['acctid']]);
	if (db_num_rows($result) > 0) {
		$totgoodamt = 0;
		$totbadamt = 0;
        require_once 'modules/dag/security.php';
        [$totgoodamt,$totbadamt] = dag_claim_bounties((int)$badguy['acctid']);
		if ($totgoodamt > 0) {
			output("`@When you turn around, Dag Durnick is standing there.");
			output("\"%s`# had a bounty of `^%s`# on th' head`@\", he says as he tosses you a leather purse which clinks with the sounds of your new fortune.`n`n", $badguy['creaturename'], $totgoodamt);
		}
		if ($totbadamt > 0) {
			output("\"`#I'm keeping `^%s`# of the total bounty on this soul's head, as ye' be the one that set it.`@\"", $totbadamt);
		}
	}
	// End Check for Bounty
	// Add Bounty Gold
	if ($totgoodamt > 0) {
        // Credit already committed atomically with bounty closure.
		debuglog("gained ".$totgoodamt." gold bounty for killing ", $badguy['acctid']);
	}
	// End Add Bounty Gold
	// Add Bounty Kill to News
	if ($totgoodamt > 0) {
		addnews("`4%s`3 collected `4%s`3 gold bounty by turning in `4%s`3's head!",$session['user']['name'],$totgoodamt,$badguy['creaturename']);
	}
	// End Add Bounty Kill to News
	// End Bounty Check - Andrew
	// ***END ADD***
	if ($totgoodamt > 0) {
		$args['pvpmessageadd'] .= sprintf_translate("`nThey also received `^%s`2 in bounty gold.`n", $totgoodamt);
		resurrection_translator_loose();
	}
	return $args;
}
?>
