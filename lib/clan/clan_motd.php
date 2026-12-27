<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
		page_header("The Clan's Words");
		require_once("lib/clan_authority.php");
		resurrection_clan_way('clan.php', 'Clan Hall');
		// The picture is left off, as drawn: the two texts are the first screen.
		resurrection_page_without_picture();
		// Authority is the actor's own clan and rank: read from the account row each request, rechecked under lock.
		$clanid = (int)$session['user']['clanid'];
		if ($session['user']['clanrank']>=CLAN_OFFICER){
			$leader = $session['user']['clanrank']>=CLAN_LEADER;
			// What the page says over the boxes, its status, and what was typed, kept in the boxes.
			$typed = array();
			$why = array();
			$saved = $changed = false;
			if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
				// One protected POST, bound to the clan's stored text; values are stored as entered and bound.
				try {
					resurrection_clan_fields(['clanmotd','clandesc', ...($leader ? ['customsay'] : [])]);
					$text = [];
					foreach (['clanmotd'=>PHP_INT_MAX, 'clandesc'=>PHP_INT_MAX, 'customsay'=>15] as $key=>$limit) {
						if (array_key_exists($key, $_POST)) $text[$key] = resurrection_clan_text(\Resurrection\Http\Input::string($_POST, $key), $limit, $key === 'customsay');
					}
				} catch (InvalidArgumentException $error) { resurrection_clan_failure($error); }
				resurrection_require_post();
				$stored = resurrection_clan_text_row($clanid);
				if ($stored === null) resurrection_clan_failure(new DomainException('Clan unavailable.'));
				$context = resurrection_clan_motd_context($stored, $session['user']);
				if (resurrection_clan_motd_overtaken($context)) {
					// Another officer saved while this one wrote: nothing is written, and this form's token is spent.
					resurrection_fight_form_used((string)$_POST['action_token']);
					unset($_SESSION['actions']['clan-motd']);
					$changed = true;
				} else {
					resurrection_consume_action('clan-motd', $context, true);
					// A text longer than its limit is refused whole (1.1.2 cut it off without a word).
					foreach (['clanmotd', 'clandesc'] as $key) {
						$length = isset($text[$key]) ? mb_strlen($text[$key], 'UTF-8') : 0;
						if ($length > RESURRECTION_CLAN_TEXT_LIMIT) {
							$why[$key] = resurrection_shop_format("That's %s letters, and %s fit.", [number_format($length), number_format(RESURRECTION_CLAN_TEXT_LIMIT)]);
						}
					}
					if ($why === []) {
						try {
							$updated = resurrection_clan_mutation(function () use ($clanid, $text, $stored) {
								global $session;
								if ((int)$session['user']['clanid'] !== $clanid || $session['user']['clanrank'] < CLAN_OFFICER) throw new DomainException('Not an officer of this clan.');
								$clan = resurrection_clan_text_row($clanid, true);
								if ($clan === null) throw new DomainException('Clan unavailable.');
								if (resurrection_clan_text_context($clan, $session['user']) !== resurrection_clan_text_context($stored, $session['user'])) return null;
								$actor = (int)$session['user']['acctid'];
								$updated = [];
								if (isset($text['clanmotd']) && $text['clanmotd'] !== (string)$clan['clanmotd']) {
									db_query("UPDATE " . db_prefix("clans") . " SET clanmotd=?,motdauthor=? WHERE clanid=?", true, [$text['clanmotd'], $actor, $clanid]);
									$updated[] = 'motd';
								}
								if (isset($text['clandesc'])) {
									// A blocked description stays blocked until a moderator unblocks it.
									if ((int)$clan['descauthor'] === RESURRECTION_CLAN_DESC_BLOCKED) throw new InvalidArgumentException('Description blocked.');
									if ($text['clandesc'] !== (string)$clan['clandesc']) {
										db_query("UPDATE " . db_prefix("clans") . " SET clandesc=?,descauthor=? WHERE clanid=?", true, [$text['clandesc'], $actor, $clanid]);
										$updated[] = 'desc';
									}
								}
								if (isset($text['customsay']) && $session['user']['clanrank'] >= CLAN_LEADER && $text['customsay'] !== (string)$clan['customsay']) {
									db_query("UPDATE " . db_prefix("clans") . " SET customsay=? WHERE clanid=?", true, [$text['customsay'], $clanid]);
									$updated[] = 'say';
								}
								return $updated;
							});
						} catch (Throwable $error) { resurrection_clan_failure($error); }
						if ($updated === null) $changed = true;
						else {
							invalidatedatacache("clandata-$clanid");
							$saved = true;
						}
					}
				}
				if (!$saved) {
					$typed = $text;
					http_response_code($changed ? 409 : 400);
				}
			}
			$claninfo = array_merge($claninfo, resurrection_clan_text_row($clanid) ?? []);
			resurrection_clan_mark();
			if ($saved) resurrection_done_note((string)translate_inline("The clan's words are saved."));
			if ($changed) {
				rawoutput('<p class="rz-clanchanged" id="' . RESURRECTION_CLAN_WHY . '" role="alert">' . resurrection_plain_text(translate_inline("Somebody changed the clan's words while you wrote. Theirs are in the hall now. Save puts yours in their place.")) . '</p>');
			}
			resurrection_clan_words_form($claninfo, $leader, $typed, $why);
		}else{
			if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') http_response_code(403);
			resurrection_clan_mark();
			output("You do not have authority to change your clan's motd or description.");
		}
?>
