<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
	$registrar=getsetting('clanregistrar','`%Karissa');
	addnav("Clan Options");
	if ($op=="apply"){
		require_once("lib/clan/applicant_apply.php");
	}elseif ($op=="new"){
		require_once("lib/clan/applicant_new.php");
	}elseif ($op=="withdraw" && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($claninfo['clanid']) && $claninfo['clanid']>0){
		// "Take It Back" is one press; a GET of the address shows the lobby.
		require_once("lib/clan_authority.php");
		try {
			resurrection_clan_fields();
			$actor = resurrection_clan_account((int)$session['user']['acctid']);
			if ($actor === null) throw new DomainException('Applicant unavailable.');
			resurrection_consume_action('clan-unapply', resurrection_clan_context($ranks, $actor), true);
			resurrection_clan_mutation(function () use ($apply_subj) {
				global $session;
				if ((int)$session['user']['clanid'] < 1 || (int)$session['user']['clanrank'] !== CLAN_APPLICANT) throw new DomainException('No application.');
				$session['user']['clanid']=0;
				$session['user']['clanrank']=CLAN_APPLICANT;
				$session['user']['clanjoindate']=null;
				resurrection_clan_delete_notices($apply_subj);
			});
		} catch (Throwable $error) { resurrection_clan_failure($error); }
		page_header("Clan Halls");
		resurrection_clan_way(null);
		resurrection_clan_mark();
		resurrection_shop_answer(translate_inline("You Took It Back"), [
			resurrection_shop_words("`7You tell `%%s`7 that you're no longer interested in joining %s.", [$registrar, $claninfo['clanname']]),
			resurrection_shop_words("She reaches into her desk, withdraws your application, and tears it up.  \"`5You wouldn't have been happy there anyhow, I don't think,`7\" as she tosses the shreds in her trash can."),
		]);
		$claninfo = array();
		resurrection_clan_lobby($ranks, $claninfo);
	}else{
		page_header("Clan Halls");
		resurrection_clan_way(null);
		resurrection_clan_mark();
		resurrection_clan_lobby($ranks, $claninfo);
	}
?>
