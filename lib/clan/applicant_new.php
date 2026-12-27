<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		$apply = httpget('apply');
		$typed = ['clanname' => '', 'clanshort' => ''];
		$why = [];
		$said = '';
		if ($apply==1 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'){
			require_once("lib/clan_authority.php");
			try {
				resurrection_clan_fields(['clanname','clanshort']);
				$ocn = \Resurrection\Http\Input::string($_POST, 'clanname');
				$ocs = \Resurrection\Http\Input::string($_POST, 'clanshort');
			} catch (InvalidArgumentException $error) { resurrection_clan_refuse(400, 'Invalid clan request.'); }
			resurrection_require_post();
			$typed = ['clanname' => $ocn, 'clanshort' => $ocs];
			// 1.1.2 compared an addslashes() copy with magic-quoted input; names are compared and bound raw now.
			$clanname = full_sanitize($ocn);
			$clanname = preg_replace("'[^[:alpha:] \\'-]'","",$clanname);
			httppostset('clanname', $clanname);
			$clanshort = full_sanitize($ocs);
			$clanshort = preg_replace("'[^[:alpha:]]'","",$clanshort);
			httppostset('clanshort', $clanshort);
			$e = array ("%s`7 looks over your form but informs you that your clan name must consist only of letters, spaces, apostrophes, or dashes.  Also, your short name can consist only of letters. She hands you a blank form.",
				"%s`7 looks over your form but informs you that you must have at least 5 and no more than 50 characters in your clan's name (and they must consist only of letters, spaces, apostrophes, or dashes), then hands you a blank form.",
				"%s`7 looks over your form but informs you that you must have at least 2 and no more than 5 characters in your clan's short name (and they must all be letters), then hands you a blank form.",
				"%s`7 looks over your form but informs you that the clan name %s is already taken, and hands you a blank form.",
				"%s`7 looks over your form but informs you that the short name %s is already taken, and hands you a blank form.",
				"%s`7 asks for the %s gold to start the clan, but you seem to be unable to produce the fees.",
				"%s`7 asks for the %s gold and %s gems to start the clan, but you seem to be unable to produce the fees.",
				"%s`7 asks for the %s gems to start the clan, but you seem to be unable to produce the fees.",
				"She takes your application, and stamps it \"`\$DENIED`7\".",
			);
			$reason = static fn (int $rule, array $values): string => (string)full_sanitize(resurrection_shop_words($e[$rule], $values));
			$created = null;
			if ($clanname!=$ocn || $clanshort!=$ocs){
				$why[$clanname!=$ocn ? 'clanname' : 'clanshort'] = $reason(0, [$registrar]);
			}elseif (strlen($clanname)<5 || strlen($clanname)>50){
				$why['clanname'] = $reason(1, [$registrar]);
			}elseif (strlen($clanshort)<2 || strlen($clanshort)>5){
				$why['clanshort'] = $reason(2, [$registrar]);
			}else{
				// Uniqueness, the fees, the clan row and the founder's membership are one locked transaction.
				try {
					resurrection_consume_action('clan-new', resurrection_clan_new_context(), true);
					$created = resurrection_clan_mutation(function () use ($ocn, $ocs, $clanname, $clanshort, $gold, $gems) {
						global $session;
						if ((int)$session['user']['clanid'] !== 0 || (int)$session['user']['clanrank'] !== CLAN_APPLICANT) throw new DomainException('Already in a clan.');
						if (db_query("SELECT clanid FROM " . db_prefix("clans") . " WHERE clanname=? FOR UPDATE", true, [$clanname])) return ['error'=>3];
						if (db_query("SELECT clanid FROM " . db_prefix("clans") . " WHERE clanshort=? FOR UPDATE", true, [$clanshort])) return ['error'=>4];
						if ($session['user']['gold']<$gold || $session['user']['gems']<$gems) return ['error'=>'fees'];
/*//*/					$args = array("ocn"=>$ocn, "ocs"=>$ocs, "clanname"=>$clanname, "clanshort"=>$clanshort);
/*//*/					$args = modulehook("process-createclan", $args);
/*//*/					if (isset($args['blocked']) && $args['blocked']) return ['blocked'=>$args['blockmsg']];
						db_query("INSERT INTO " . db_prefix("clans") . " (clanname,clanshort) VALUES (?,?)", true, [$clanname, $clanshort]);
						$id = db_insert_id();
						$session['user']['clanid'] = $id;
						$session['user']['clanrank']=CLAN_LEADER+1; //+1 because he is the founder
						$session['user']['clanjoindate']=date("Y-m-d H:i:s");
						$session['user']['gold']-=$gold;
						$session['user']['gems']-=$gems;
						debuglog("has started a new clan (<$clanshort> $clanname) for $gold gold and $gems gems.");
						return ['created'=>$id];
					});
				} catch (Throwable $error) { resurrection_clan_failure($error); }
				if (isset($created['created'])) {
					invalidatedatacache("clandata-{$created['created']}");
				} elseif (isset($created['blocked'])) {
/*//*/				$said = '<p class="rz-clanchanged" id="' . RESURRECTION_CLAN_WHY . '">' . resurrection_appoencode_closed((string)sprintf_translate($created['blocked'])) . '</p>';
				} elseif ($created['error'] === 'fees') {
					if ($gold>0 && $gems<=0) $line = resurrection_shop_words($e[5], [$registrar, number_format($gold)]);
					elseif ($gems>0 && $gold<=0) $line = resurrection_shop_words($e[7], [$registrar, number_format($gems)]);
					else $line = resurrection_shop_words($e[6], [$registrar, number_format($gold), number_format($gems)]);
					$said = resurrection_dead_story([$line . '`n`n', resurrection_shop_words($e[8])], 'rz-clansaid');
				} else {
					$why[$created['error'] === 3 ? 'clanname' : 'clanshort'] = $reason($created['error'], [$registrar, $created['error'] === 3 ? $clanname : $clanshort]);
				}
			}
		}
		if (isset($created['created'])) {
			page_header('%s', full_sanitize($clanname));
			resurrection_clan_way(null);
			resurrection_clan_mark('hall');
			$gains = [];
			if ($gold > 0) $gains[] = ['gold', '−' . number_format($gold), translate_inline('gold')];
			if ($gems > 0) $gains[] = ['gems', '−' . number_format($gems), translate_inline((int)$gems === 1 ? 'gem' : 'gems')];
			resurrection_shop_answer(resurrection_shop_format('%s Is Yours', [full_sanitize($clanname)]), [
				resurrection_shop_words("%s`7 looks over your form, and finding that everything seems to be in order, she takes your fees, stamps the form \"`\$APPROVED`7\" and files it in a drawer.`n`n", [$registrar]),
				resurrection_shop_words("Congratulations, you've created a new clan named %s!", [$clanname]),
			], $gains);
			$claninfo = resurrection_clan_text_row((int)$created['created']) ?? [];
			resurrection_clan_hall($claninfo);
		} else {
			// A name the rules or the clans refuse is the page at 400, what was typed still in its boxes.
			if ($why !== []) http_response_code(400);
			page_header("Start a Clan");
			resurrection_clan_way('clan.php', 'Clan Halls');
			resurrection_clan_start_page((int)$gold, (int)$gems, $typed, $why, $said);
		}
?>
