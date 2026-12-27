<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
	require_once("lib/clan_view.php");
	page_header("The Clans");
	$registrar=getsetting('clanregistrar','`%Karissa');
	$mine = (int)$session['user']['clanrank'] > CLAN_APPLICANT ? (int)$session['user']['clanid'] : 0;
	resurrection_clan_way('clan.php', $mine > 0 ? 'Clan Hall' : 'Clan Halls');
	addnav("Clan Options");
	$sql = "SELECT MAX(" . db_prefix("clans") . ".clanid) AS clanid, MAX(clanshort) AS clanshort, MAX(clanname) AS clanname,count(" . db_prefix("accounts") . ".acctid) AS c FROM " . db_prefix("clans") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("clans") . ".clanid=" . db_prefix("accounts") . ".clanid AND clanrank>".CLAN_APPLICANT." GROUP BY " . db_prefix("clans") . ".clanid ORDER BY c DESC";
	$result = db_query($sql);
	$clans = array();
	while ($row = db_fetch_assoc($result)){
		if ($row['c']==0){
			// Historical housekeeping on view: a clan with no member above applicant is removed. It takes
			// no request input; the recheck under lock keeps it from racing a new member.
			$clanid = (int)$row['clanid'];
			$db = $GLOBALS['dbinfo']['connection'];
			$db->beginTransaction();
			try {
				db_query("SELECT clanid FROM " . db_prefix("clans") . " WHERE clanid=? FOR UPDATE", true, [$clanid]);
				$members = db_query("SELECT count(*) AS c FROM " . db_prefix("accounts") . " WHERE clanid=? AND clanrank>? FOR UPDATE", true, [$clanid, CLAN_APPLICANT]);
				if ((int)$members[0]['c'] === 0) db_query("DELETE FROM " . db_prefix("clans") . " WHERE clanid=?", true, [$clanid]);
				$db->commit();
			} catch (Throwable $error) {
				if ($db->inTransaction()) $db->rollBack();
				throw $error;
			}
			invalidatedatacache("clandata-$clanid");
		}else{
			$clans[] = $row;
		}
	}
	// For a player in no clan, "Ask to Join" on each row a module does not hide from the applications, with the page's one
	// token (maintenance task 68).
	$asks = array();
	$heard = array();
	if ((int)$session['user']['clanid'] === 0) {
		foreach ($clans as $at => $row) {
			[$asked, $heard[$at]] = resurrection_clan_asked_hook(array('clanid'=>$row['clanid'], 'clanname'=>$row['clanname'], 'c'=>$row['c']));
			if (empty($asked['handled'])) $asks[$at] = (int)$row['clanid'];
		}
	}
	$fields = resurrection_clan_apply_fields($ranks, array_values($asks));
	$figures = resurrection_clan_figures();
	resurrection_clan_mark();
	if ($clans !== array()){
		$html = '';
		foreach ($clans as $at => $row) {
			if (($heard[$at] ?? '') !== '') $html .= '<li class="rz-clanheard">' . $heard[$at] . '</li>';
			$id = (int)$row['clanid'];
			$html .= resurrection_clan_row($id, (string)$row['clanname'], (string)$row['clanshort'],
				resurrection_clan_row_line((int)$row['c'], $figures['kills'][$id] ?? 0, $id === $mine),
				isset($asks[$at]) ? resurrection_clan_ask($id, (string)$row['clanname'], $fields) : '');
		}
		rawoutput('<ul class="rz-people rz-people-one rz-clans">' . $html . '</ul>');
		rawoutput(resurrection_dead_story([
			resurrection_dead_line("`7You ask %s`7 for the clan listings.  She points you toward a marquee board near the entrance of the lobby that lists the clans.`0`n`n", [$registrar]),
		], 'rz-shop-story'));
	}else{
		rawoutput(resurrection_dead_story([
			resurrection_dead_line("`7You ask %s`7 for the clan listings.  She stares at you blankly for a few moments, then says, \"`5Sorry pal, no one has had enough gumption to start up a clan yet.  Maybe that should be you, eh?`7\"", [$registrar]),
		], 'rz-clansaid'));
		if ((int)$session['user']['clanid'] === 0) rawoutput(resurrection_clan_start_link(true));
	}

	page_footer();
?>
