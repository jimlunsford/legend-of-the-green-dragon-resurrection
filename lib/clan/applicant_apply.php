<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		require_once("lib/clan_authority.php");
		try { $to = \Resurrection\Http\Input::integer($_GET, 'to', 0, 0); }
		catch (InvalidArgumentException $error) { resurrection_clan_refuse(400, 'Invalid clan request.'); }
		$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
		if ($to>0){
			if ($post) resurrection_require_post();
			// Only a clan the application list offers, to a player in no clan; a GET only shows the lobby.
			if (!resurrection_clan_offered($to) || (int)$session['user']['clanid'] !== 0) resurrection_clan_refuse(409, 'That clan is not accepting your application.', ['Return to the clan list', 'clan.php?op=list']);
		}
		if ($to>0 && $post) {
			// The page's one token, bound to the player and to the clans it offered: the clan pressed has to be one of them.
			$listed = resurrection_clan_apply_listed();
			$actor = resurrection_clan_account((int)$session['user']['acctid']);
			if ($actor === null || !in_array($to, $listed, true)) resurrection_refuse_action(409, 'Expired or repeated action.');
			try {
				resurrection_clan_fields();
				resurrection_consume_action('clan-apply', resurrection_clan_apply_context($ranks, $actor, $listed), true);
				resurrection_clan_mutation(function () use ($to, $apply_subj) {
					global $session;
					db_query("SELECT clanid FROM " . db_prefix("clans") . " WHERE clanid=? FOR UPDATE", true, [$to]);
					if ((int)$session['user']['clanid'] !== 0 || (int)$session['user']['clanrank'] !== CLAN_APPLICANT || !resurrection_clan_offered($to)) throw new DomainException('Application unavailable.');
					$session['user']['clanid']=$to;
					$session['user']['clanrank']=CLAN_APPLICANT;
					$session['user']['clanjoindate']=date("Y-m-d H:i:s");
					resurrection_clan_delete_notices($apply_subj);
					$msg = array("`^You have a new clan applicant!  `&%s`^ has completed a membership application for your clan!",$session['user']['name']);
					resurrection_clan_notify_officers($to, (int)$session['user']['acctid'], $apply_subj, $msg);

					// send reminder mail if clan of choice has a description

					$row = db_query("SELECT * FROM " . db_prefix("clans") . " WHERE clanid=?", true, [$to])[0];

					// New clans store a NULL description; that means no reminder, not a fatal error.
					$clandesc = nltoappon((string)$row['clandesc']);
					if ( $clandesc != "" ) {

						$subject = "Clan Application Reminder";
						$mail = "`&Did you remember to read the description of the clan of your choice before applying?  Note that some clans may have requirements that you have to fulfill before you can become a member.  If you are not accepted into the clan of your choice anytime soon, it may be because you have not fulfilled these requirements.  For your convenience, the description of the clan you are applying to is reproduced below.`n`n`c`#%s`@ <`^%s`@>`0`c`n%s";

						systemmail($session['user']['acctid'],array($subject),array($mail, $row['clanname'], $row['clanshort'], $clandesc));
					}
				});
			} catch (Throwable $error) { resurrection_clan_failure($error); }
			$name = (string)(resurrection_clan_text_row($to)['clanname'] ?? '');
			page_header("Clan Halls");
			resurrection_clan_way(null);
			resurrection_clan_mark();
			resurrection_shop_answer(translate_inline("You Asked to Join"), [
				resurrection_shop_words("`%%s`7 accepts your application, files it in her out box, and folds her hands on the desk, staring at you.", [$registrar]),
				resurrection_shop_words("You stand there staring blankly back at her for a few minutes before she suggests that perhaps you'd like to take a seat in the waiting area."),
			]);
			$actor = resurrection_clan_account((int)$session['user']['acctid']);
			rawoutput(resurrection_clan_links([['clan.php?op=waiting', translate_inline('The Waiting Area')], ['clan.php?op=list', translate_inline('The Clans')]],
				'rz-also rz-clanlinks', $actor === null ? '' : resurrection_clan_take_back($ranks, $actor)));
			rawoutput('<p class="rz-hint rz-clanwait">' . resurrection_plain_text(resurrection_shop_format('An officer of %s says yes or no. You get a letter.', [full_sanitize($name)])) . '</p>');
			// The story of the application form, whole, as the form's two pages told it.
			rawoutput(resurrection_dead_story([
				resurrection_dead_line("`7You ask %s`7 for a clan membership application form.", [$registrar]),
				resurrection_dead_line("She opens a drawer in her desk and pulls out a form.  It contains only two lines: Name and Clan Name."),
				resurrection_dead_line("You furrow your brow, not sure if you really like having to deal with all this red tape, and get set to concentrate really hard in order to complete the form."),
				resurrection_dead_line("Noticing your attempt to write on the form with your %s, %s`7 claims the form back from you, writes %s`7 on the first line, and asks you the name of the clan that you'd like to join:`n`n", [$session['user']['weapon'], $registrar, $session['user']['name']]),
				resurrection_dead_line("`7You ask %s`7 for a membership application to %s`7.`n`n", [$registrar, $name]),
			], 'rz-shop-story'));
		}else{
			page_header("Clan Halls");
			resurrection_clan_way(null);
			resurrection_clan_mark();
			resurrection_clan_lobby($ranks, $claninfo);
		}
?>
