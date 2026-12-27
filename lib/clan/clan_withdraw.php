<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		require_once("lib/clan_authority.php");
		require_once("lib/admin_table.php");
		// Leaving asks first, on a page from the server (maintenance task 68); only its answer withdraws, with succession or
		// deletion, in one transaction.
		$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
		if ($post) resurrection_require_post();
		$clanid = (int)$session['user']['clanid'];
		$actor = resurrection_clan_account((int)$session['user']['acctid']);
		if ($actor === null) resurrection_clan_failure(new DomainException('Member unavailable.'));
		if (!$post || !array_key_exists('confirmed', $_POST)) {
			resurrection_clan_way('clan.php', 'Clan Hall');
			resurrection_clan_mark();
		}
		$leaving = resurrection_clan_leaving($actor);
		$clanname = full_sanitize((string)$claninfo['clanname']);
		$lines = array(sprintf_translate('You lose your rank of %s.', trim(full_sanitize(resurrection_clan_rank($ranks, $actor['clanrank'])))));
		if ($leaving['successor'] !== null) $lines[] = sprintf_translate('%s becomes leader.', trim(full_sanitize($leaving['successor'])));
		if ($leaving['alone']) {
			$lines[] = sprintf_translate('You are its last member, so %s is deleted for good.', $clanname);
			$fees = resurrection_shop_amounts((int)$gold, (int)$gems);
			$lines[] = $fees === '' ? translate_inline('Starting another clan costs nothing.') : sprintf_translate('Starting another clan costs %s.', $fees);
		}
		resurrection_staff_question('clan.php?op=withdraw', 'Clan Halls', translate_inline('Are you sure you want to withdraw from your clan?'),
			$clanname, $lines, translate_inline('Leave the Clan'), 'clan.php',
			['clan-withdraw', resurrection_clan_leaving_context($ranks, $actor, $leaving)]);
		// Only the answer comes back from the question.
		try {
			resurrection_clan_fields(['confirmed']);
			resurrection_consume_action('clan-withdraw', resurrection_clan_leaving_context($ranks, $actor, $leaving), true);
			// What the hooks and the leaving say is kept for the answer over the lobby.
			$withdrawn = 0;
			$heard = resurrection_village_heard(function () use ($ranks, $actor, $leaving, &$withdrawn) {
				$withdrawn = resurrection_clan_mutation(function () use ($ranks, $actor, $leaving) {
					global $session;
					$clanid = (int)$session['user']['clanid'];
					if ($clanid < 1 || $session['user']['clanrank'] <= CLAN_APPLICANT) throw new DomainException('Not a clan member.');
					// Lock every member so succession and deletion see one consistent clan.
					db_query('SELECT acctid FROM '.db_prefix('accounts').' WHERE clanid=? ORDER BY acctid FOR UPDATE', true, [$clanid]);
					db_query('SELECT clanid FROM '.db_prefix('clans').' WHERE clanid=? FOR UPDATE', true, [$clanid]);
					if (resurrection_clan_leaving_context($ranks, $actor, resurrection_clan_leaving($actor)) !== resurrection_clan_leaving_context($ranks, $actor, $leaving)) {
						throw new DomainException('The clan changed since the question.');
					}
					modulehook("clan-withdraw", array('clanid'=>$session['user']['clanid'], 'clanrank'=>$session['user']['clanrank'], 'acctid'=>$session['user']['acctid']));
					if ($session['user']['clanrank']>=CLAN_LEADER){
						//first test to see if we were the leader.
						$row = db_query("SELECT count(*) AS c FROM " . db_prefix("accounts") . " WHERE clanid=? AND clanrank>=? AND acctid<>?", true, [$clanid, CLAN_LEADER, (int)$session['user']['acctid']])[0];
						if ($row['c']==0){
							//we were the solitary leader.
							$rows = db_query("SELECT name,acctid,clanrank FROM " . db_prefix("accounts") . " WHERE clanid=? AND clanrank > ? AND acctid<>? ORDER BY clanrank DESC, clanjoindate, acctid LIMIT 1", true, [$clanid, CLAN_APPLICANT, (int)$session['user']['acctid']]);
							if ($rows){
								//there is no alternate leader, let's promote the
								//highest ranking member (or oldest member in the
								//event of a tie).  This will capture even people
								//who applied for membership.
								db_query("UPDATE " . db_prefix("accounts") . " SET clanrank=? WHERE acctid=?", true, [CLAN_LEADER, (int)$rows[0]['acctid']]);
								output("`^Promoting %s`^ to leader as they are the highest ranking member (or oldest member in the event of a tie).`n`n",$rows[0]['name']);
							}else{
								//There are no other members, we need to delete the clan.
								// Those who only asked to join it get a letter (maintenance task 69), in this transaction.
								$asked = db_query("SELECT acctid FROM " . db_prefix("accounts") . " WHERE clanid=? AND acctid<>? ORDER BY acctid", true, [$clanid, (int)$session['user']['acctid']]);
								$gone = (string)(resurrection_clan_text_row($clanid)['clanname'] ?? '');
								modulehook("clan-delete", array("clanid"=>$clanid));
								db_query("DELETE FROM " . db_prefix("clans") . " WHERE clanid=?", true, [$clanid]);
								foreach ($asked as $applicant) systemmail((int)$applicant['acctid'], array("The Clan Is Gone"),
									array("The last member of %s has left, and the clan is gone. You can ask another clan, or start your own.", $gone));
								//just in case we goofed, we don't want to have to worry
								//about people being associated with a deleted clan.
								db_query("UPDATE " . db_prefix("accounts") . " SET clanid=0,clanrank=?,clanjoindate=NULL WHERE clanid=? AND acctid<>?", true, [CLAN_APPLICANT, $clanid, (int)$session['user']['acctid']]);
								output("`^As you were the last member of this clan, it has been deleted.");
							}
						}else{
							//we don't have to do anything special with this clan as
							//although we were leader, there is another leader already
							//to take our place.
						}
					}else{
						//we don't have to do anything special with this clan as we were
						//not the leader, and so there should still be other members.
					}
					$withdraw_subj = array("`\$Clan Withdraw: `&%s`0",$session['user']['name']);
					$msg = array("`^One of your clan members has resigned their membership.  `&%s`^ has surrendered their position within your clan!",$session['user']['name']);
					resurrection_clan_delete_notices($withdraw_subj);
					resurrection_clan_notify_officers($clanid, (int)$session['user']['acctid'], $withdraw_subj, $msg);
					$session['user']['clanid']=0;
					$session['user']['clanrank']=CLAN_APPLICANT;
					$session['user']['clanjoindate']=null;
					return $clanid;
				});
			});
		} catch (Throwable $error) { resurrection_clan_failure($error); }
		invalidatedatacache("clandata-$withdrawn");
		page_header("Clan Halls");
		resurrection_clan_way(null);
		resurrection_clan_mark();
		resurrection_shop_answer(resurrection_shop_format('You Left %s', [$clanname]), [resurrection_shop_words("`&You have withdrawn from your clan.")], [], false, $heard);
		$claninfo = array();
		resurrection_clan_lobby($claninfo);
?>
