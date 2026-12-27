<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		require_once("lib/clan_authority.php");
		resurrection_clan_way('clan.php', 'Clan Hall');
		$done = '';
		// The legacy setrank/whoacctid/remove GET links only display; changes are the protected POST below.
		if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
			try {
				resurrection_clan_fields(['clanaction', 'confirmed']);
				$target = \Resurrection\Http\Input::integer($_GET, 'member', 0, 1);
				$action = \Resurrection\Http\Input::choice($_POST, 'clanaction', ['promote','demote','stepdown','remove'], '');
				if ($target === 0 || $action === '') throw new InvalidArgumentException('Invalid member action.');
				$actor = resurrection_clan_account((int)$session['user']['acctid']);
				$member = resurrection_clan_account($target);
				if ($actor === null || $member === null) throw new DomainException('Member unavailable.');
				resurrection_consume_action('clan-member-'.$target, resurrection_clan_context($ranks, $actor, $member), true);
				if ($action === 'stepdown') {
					// Maintenance task 22: stepping down as founder is one-way. Only a founder can make a member founder,
					// so a clan's only founder who steps down can never be made founder again; it asks on a page from the
					// server first, as Remove does (1.1.2 asked nothing). The answer posts the same field back with the
					// same intent, issued again; Cancel returns to the membership list.
					$allowed = resurrection_clan_rank_actions($ranks, $actor, $member);
					if (!isset($allowed['stepdown'])) throw new DomainException('Not permitted.');
					require_once("lib/admin_table.php");
					$founders = (int)db_query('SELECT COUNT(*) AS n FROM ' . db_prefix('accounts') . ' WHERE clanid=? AND clanrank>=?', true,
						[(int)$actor['clanid'], CLAN_FOUNDER])[0]['n'];
					resurrection_staff_question("clan.php?op=membership&member=$target", 'Clan Halls', translate_inline('Step down as founder?'),
						full_sanitize((string)$member['name']), [
							sprintf_translate('Your rank becomes %s. You stay in the clan.', full_sanitize((string)($ranks[$allowed['stepdown']] ?? $allowed['stepdown']))),
							$founders > 1
								? translate_inline('Only a founder can make a member founder: another founder of this clan can make you founder again.')
								: translate_inline('This cannot be undone: only a founder can make a member founder, and you are this clan\'s only founder.'),
						], translate_inline('Step down as founder'), 'clan.php?op=membership',
						['clan-member-'.$target, resurrection_clan_context($ranks, $actor, $member)], ['clanaction' => 'stepdown']);
				}
				if ($action === 'remove') {
					// Maintenance task 21: removing a member cannot be undone (they must apply again), so it asks on a page
					// from the server first, naming the member (1.1.2 asked in the browser). The answer posts the same
					// field back with the same intent, issued again; Cancel returns to the membership list. Promote and Demote
					// can be set back and ask nothing; Step down as founder asks too since maintenance task 22 (above).
					if (!isset(resurrection_clan_rank_actions($ranks, $actor, $member)['remove'])) throw new DomainException('Not permitted.');
					require_once("lib/admin_table.php");
					// Turning down one who only asked has its own question (maintenance task 68).
					$asked = $member['clanrank'] <= CLAN_APPLICANT;
					resurrection_staff_question("clan.php?op=membership&member=$target", 'Clan Halls',
						translate_inline($asked ? 'Turn down this application?' : 'Remove this member from your clan?'),
						full_sanitize((string)$member['name']), $asked ? [
							translate_inline('They stay out of your clan. They can ask again.'),
							translate_inline('Their unread application notices to the officers are deleted.'),
						] : [
							translate_inline('They leave the clan at once and lose their rank. Their unread application notices to the officers are deleted.'),
							translate_inline('This cannot be undone: to come back they must apply again, and an officer must accept them.'),
						], translate_inline($asked ? 'Turn Down' : 'Remove From Clan'), 'clan.php?op=membership',
						['clan-member-'.$target, resurrection_clan_context($ranks, $actor, $member)], ['clanaction' => 'remove']);
				}
				$done = resurrection_clan_mutation(function () use ($target, $action, $ranks, $apply_short, $claninfo) {
					global $session;
					// Authority comes only from the locked actor and target rows.
					$actor = resurrection_clan_account((int)$session['user']['acctid'], true);
					$member = resurrection_clan_account($target, true);
					if ($actor === null || $member === null) throw new DomainException('Member unavailable.');
					$allowed = resurrection_clan_rank_actions($ranks, $actor, $member);
					if (!isset($allowed[$action])) throw new DomainException('Not permitted.');
					$setrank = $allowed[$action];
					$args = modulehook("clan-setrank", array("setrank"=>$setrank, "login"=>$member['login'], "name"=>$member['name'], "acctid"=>$target, "clanid"=>$actor['clanid'], "oldrank"=>$member['clanrank']));
					$asked = $member['clanrank'] <= CLAN_APPLICANT;
					// The letters to the player who asked or is taken out (maintenance task 68), in this transaction.
					$letter = static function (string $subject, string $body) use ($target, $actor): void {
						global $session;
						$clanname = (string)(resurrection_clan_text_row($actor['clanid'])['clanname'] ?? '');
						systemmail($target, array($subject), array($body, $session['user']['name'], $clanname));
					};
					$name = full_sanitize($member['name']);
					if ($action == 'remove') {
						db_query('UPDATE '.db_prefix('accounts').' SET clanrank=?,clanid=0,clanjoindate=NULL WHERE acctid=? AND clanid=? AND clanrank<=?', true,
							[CLAN_APPLICANT, $target, $actor['clanid'], $actor['clanrank']]);
						debuglog("Player {$session['user']['name']} removed player {$member['login']} from {$claninfo['clanname']}.", $target);
						//delete unread application emails from this user.
						//breaks if the applicant has had their name changed via
						//dragon kill, superuser edit, or lodge color change
						resurrection_clan_delete_notices(array($apply_short, $member['name']));
						if ($asked) $letter("Not This Time", "%s looked at your application to %s and said no. You can ask another clan, or start your own.");
						else $letter("Out of the Clan", "%s has taken you out of %s. To come back you have to ask again.");
						return resurrection_shop_format($asked ? '%s was turned down.' : '%s is out of the clan.', [$name]);
					} elseif (!(isset($args['handled']) && $args['handled'])) {
						if ($target === (int)$session['user']['acctid']) $session['user']['clanrank'] = $setrank;
						else db_query('UPDATE '.db_prefix('accounts').' SET clanrank=? WHERE acctid=? AND clanid=?', true, [$setrank, $target, $actor['clanid']]);
						debuglog("Player {$session['user']['name']} changed rank of {$member['name']} to {$setrank}.", $target);
						if ($asked) {
							$letter("You're In", "%s has let you into %s. Your clan's hall is open to you.");
							return resurrection_shop_format('%s is in the clan.', [$name]);
						}
						$rank = trim(full_sanitize(resurrection_clan_rank($ranks, $setrank)));
						return resurrection_shop_format(preg_match('/\A[AEIOU]/i', $rank) === 1 ? '%s is an %s now.' : '%s is a %s now.', [$name, $rank]);
					}
					// A module's clan-setrank took the change over.
					return '';
				}, [$target]);
			} catch (Throwable $error) { resurrection_clan_failure($error); }
		}
		resurrection_clan_mark();
		if ($done !== '') resurrection_done_note($done);
		$result = db_query("SELECT name,login,acctid,clanid,clanrank,laston,loggedin,clanjoindate,dragonkills,level,race FROM " . db_prefix("accounts") . " WHERE clanid=? ORDER BY clanrank DESC ,dragonkills DESC,level DESC,clanjoindate", true, [(int)$claninfo['clanid']]);
		$members = $asking = array();
		while ($row=db_fetch_assoc($result)){
			if ($row['clanrank'] > CLAN_APPLICANT) $members[] = $row;
			else $asking[] = $row;
		}
		// Who asked, first come first.
		usort($asking, static fn (array $a, array $b): int => [(string)$a['clanjoindate'], (int)$a['acctid']] <=> [(string)$b['clanjoindate'], (int)$b['acctid']]);
		$actor = resurrection_clan_account((int)$session['user']['acctid']);
		// What each may do to whom comes from resurrection_clan_rank_actions() alone, as under the lock.
		$may = static function (array $row) use ($ranks, $actor): array {
			if ($actor === null) return array();
			return resurrection_clan_rank_actions($ranks, $actor, ['acctid'=>(int)$row['acctid'], 'clanid'=>(int)$row['clanid'], 'clanrank'=>(int)$row['clanrank']]);
		};
		// One protected form for a member, bound to both ranks, its buttons the only ones allowed.
		$form = static function (array $row, string $buttons, string $class) use ($ranks, $actor): string {
			$member = ['acctid'=>(int)$row['acctid'], 'clanid'=>(int)$row['clanid'], 'clanrank'=>(int)$row['clanrank']];
			return resurrection_clan_post("clan.php?op=membership&member=".(int)$row['acctid'],
				resurrection_action_fields('clan-member-'.(int)$row['acctid'], resurrection_clan_context($ranks, $actor, $member)), $buttons, $class);
		};
		// A button for one of them: what it does, with the rank it gives in the rank's own colors, a host's among them.
		$press = static function (string $action, string $verb, ?int $rank, string $name, string $class = '') use ($ranks): string {
			$said = $rank === null ? (string)translate_inline($verb) : resurrection_shop_format($verb, [trim(full_sanitize(resurrection_clan_rank($ranks, $rank)))]);
			$face = $rank === null ? resurrection_plain_text($said) : resurrection_dead_html($verb, [resurrection_comment_markup(resurrection_clan_rank($ranks, $rank))]);
			return resurrection_clan_press($face, resurrection_shop_format('%s, %s', [$said, $name]), 'clanaction', $action, $class);
		};
		$total = 0;
		foreach ($members as $row) $total += (int)$row['dragonkills'];
		$count = count($members);
		$line = resurrection_clan_row_line($count, $total);
		rawoutput('<p class="rz-lead">' . resurrection_plain_text(resurrection_shop_format($count === 1 ? '%s.' : '%s between them.', [$line])) . '</p>');
		$person = static function (array $row, string $since, string $do) use ($ranks): string {
			return resurrection_clan_person($row, [resurrection_player_level($row['level']), resurrection_clan_kills((int)$row['dragonkills']),
				resurrection_clan_seen($row['laston'], $row['loggedin']), $since], resurrection_clan_rank($ranks, (int)$row['clanrank']), $do);
		};
		if ($asking !== array()) {
			$html = '';
			foreach ($asking as $row) {
				$allowed = $may($row);
				$name = trim(full_sanitize((string)$row['name']));
				$buttons = (isset($allowed['promote']) ? $press('promote', 'Accept', null, $name) : '')
					. (isset($allowed['remove']) ? $press('remove', 'Turn Down', null, $name, 'rz-button-danger') : '');
				$html .= $person($row, resurrection_clan_since($row['clanjoindate'], true), $buttons === '' ? '' : $form($row, $buttons, 'rz-clandecide'));
			}
			rawoutput('<h2 class="rz-wares-head rz-waiting" id="rz-waiting">' . resurrection_plain_text(translate_inline('Waiting to Join')) . '</h2>');
			rawoutput('<ul class="rz-people rz-people-one">' . $html . '</ul>');
			rawoutput(resurrection_shop_head(translate_inline('Members')));
		}
		$html = '';
		$stepdown = '';
		foreach ($members as $row) {
			$allowed = $may($row);
			$name = trim(full_sanitize((string)$row['name']));
			$do = '';
			if (isset($allowed['stepdown'])) {
				// A founder's own, under the list: the founder's row says "You".
				$stepdown = $form($row, resurrection_clan_press(resurrection_plain_text(translate_inline('Step Down as Founder')),
					translate_inline('Step Down as Founder'), 'clanaction', 'stepdown'), 'rz-stepdown');
			} elseif ($allowed !== array() && (int)$row['acctid'] !== (int)$session['user']['acctid']) {
				$buttons = (isset($allowed['promote']) ? $press('promote', 'Promote to %s', $allowed['promote'], $name) : '')
					. (isset($allowed['demote']) ? $press('demote', 'Demote to %s', $allowed['demote'], $name) : '')
					. (isset($allowed['remove']) ? $press('remove', 'Remove from Clan', null, $name, 'rz-button-danger') : '');
				if ($buttons !== '') {
					$manage = translate_inline('Manage');
					$do = '<details class="rz-manage"><summary class="' . resurrection_button_class() . '" aria-label="' . resurrection_plain_text(resurrection_shop_format('%s, %s', [$manage, $name])) . '">'
						. resurrection_plain_text($manage) . '</summary><div>' . $form($row, $buttons, 'rz-managed') . '</div></details>';
				}
			}
			$html .= $person($row, resurrection_clan_since($row['clanjoindate']), $do);
		}
		rawoutput('<ul class="rz-people rz-people-one">' . $html . '</ul>');
		rawoutput($stepdown);
?>
