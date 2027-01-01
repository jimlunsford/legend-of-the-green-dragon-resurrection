<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// addnews ready
// translator ready
// mail ready
// Opened from the feed (maintenance task 97, lib/feed.php) a player's page is a paper, as the feed is: outside forced navigation, and it changes nothing of the
// page the player left. Opened from anywhere else it is the game's page it was.
$resurrection_bio_paper = ($_GET['from'] ?? null) === 'feed';
if ($resurrection_bio_paper) define("OVERRIDE_FORCED_NAV",true);
require_once("common.php");
require_once("lib/sanitize.php");
require_once("lib/player_row.php");
require_once("lib/village_map.php");
require_once("lib/news_line.php");

tlschema("bio");

// A new day that is due begins on a page of the game, never on a paper.
if (!$resurrection_bio_paper) checkday();

require_once("lib/return_links.php");
$ret = httpget('ret');
$return = resurrection_bio_return($ret);
if ($resurrection_bio_paper) {
	// The way back is the feed, at the tab and the page the player left: the session has them, and no address names them.
	require_once("lib/feed.php");
	$return = resurrection_feed_left();
	resurrection_way_out($return, "The Crier's Board");
}
// Unblock, pressed here (maintenance task 96).
resurrection_bio_unblock($resurrection_bio_paper ? $return : null);

$char = httpget('char');
// The value is bound as plain text: 1.1.2 pasted it into the SQL. A missing or non-text char finds nobody, as 1.1.2's
// empty login did; a numeric one is compared with acctid, as 1.1.2's unquoted number was.
if (!is_string($char)) $char = "";
//Legacy support
if (is_numeric($char)){
	$where = "acctid = ?";
} else {
	$where = "login = ?";
}
$sql = "SELECT login, name, level, sex, title, specialty, hashorse, acctid, resurrections, bio, dragonkills, race, clanname, clanshort, clanrank, ".db_prefix("accounts").".clanid, laston, loggedin FROM " . db_prefix("accounts") . " LEFT JOIN " . db_prefix("clans") . " ON " . db_prefix("accounts") . ".clanid = " . db_prefix("clans") . ".clanid WHERE $where";
$result = db_query($sql, true, [$char]);
if ($target = db_fetch_assoc($result)) {
  $target['login'] = rawurlencode($target['login']);
  $id = $target['acctid'];
  $target['return_link']=$return;

  // The page is the player's (maintenance task 57, approved by Jim on 2026-12-22; docs/UI-DESIGN-SPEC.md, "A player's page"):
  // their name is its title, and their portrait leads it, so it has no picture.
  $name = full_sanitize($target['name']);
  $mine = resurrection_player_is_me((int)$id);
  // On their own page their portrait and name in the frame are no link (maintenance task 94).
  $GLOBALS['resurrection_on_own_page'] = $mine;
  if ($resurrection_bio_paper) paper_header("%s", $name);
  else page_header("%s", $name);
  resurrection_page_without_picture();

  tlschema("nav");
  addnav("Return");
  tlschema();

  if ($session['user']['superuser'] & SU_EDIT_USERS){
	  addnav("Superuser");
	  addnav("Edit User","user.php?op=edit&userid=$id");
  }

  // What a module prints here leads into the game where the game allows it: a paper has its words, without its links and its buttons to a page of the game's.
  $heard = static function (callable $hook) use ($resurrection_bio_paper): string {
	  $html = resurrection_village_heard($hook);
	  return $resurrection_bio_paper ? resurrection_paper_words($html) : $html;
  };
  $top = static function () use ($target): void { modulehook("biotop", $target); };
  if ($resurrection_bio_paper) rawoutput($heard($top));
  else $top();

  $clan = "";
  if ($target['clanname']>"" && getsetting("allowclans",false)){
	  $ranks = array(CLAN_APPLICANT=>"`!Applicant`0",CLAN_MEMBER=>"`#Member`0",CLAN_OFFICER=>"`^Officer`0",CLAN_LEADER=>"`&Leader`0", CLAN_FOUNDER=>"`\$Founder");
	  $ranks = modulehook("clanranks", array("ranks"=>$ranks, "clanid"=>$target['clanid']));
	  tlschema("clans"); //just to be in the right schema
	  array_push($ranks['ranks'],"`\$Founder");
	  $ranks = translate_inline($ranks['ranks']);
	  tlschema();
	  $clan = resurrection_comment_markup((string)$target['clanname']);
	  // The clan's page is for the living, as the warrior list's Clan Hall is; and with Multiple Cities on, where that list offers
	  // it: the module blocks the halls away from the capital and home as villagenav() asks it, which this page does not call.
	  $link = "clan.php?detail=".(int)$target['clanid'];
	  modulehook("villagenav", array(), false, "cities");
	  // On a paper, which allows no link of the game's, the clan's name is text.
	  if (!$resurrection_bio_paper && $session['user']['alive'] && !is_blocked("clan.php") && !is_blocked($link)) {
		  addnav("", $link);
		  $clan = "<a href='".htmlspecialchars($link, ENT_QUOTES, 'UTF-8')."'>$clan</a>";
	  }
	  // The words round the clan's name are text; the name is markup already.
	  $rank = sprintf_translate($target['clanrank'] == CLAN_APPLICANT ? "%s to" : "%s in", $ranks[$target['clanrank']] ?? "");
	  $clan = "<p class='rz-person-line'>".resurrection_plain_text($rank)." $clan</p>";
  }

  $loggedin = false;
  if ($target['loggedin'] &&
		  (date("U") - strtotime($target['laston']) <
			getsetting("LOGINTIMEOUT", 900))) {
	  $loggedin = true;
  }

  $genders = array("Male","Female");
  $genders = translate_inline($genders);

  $specialties = modulehook("specialtynames",
		  array(""=>translate_inline("Unspecified")));
  $who = resurrection_player_level($target['level'], $target['race']);
  if ($target['specialty'] != "" && isset($specialties[$target['specialty']])) {
		$who .= ", ".$specialties[$target['specialty']];
  }
  $sql = "SELECT * FROM " . db_prefix("mounts") . " WHERE mountid=?";
  $result = db_query_cached($sql, "mountdata-{$target['hashorse']}", 3600, [(int)$target['hashorse']]);
  $mount = db_fetch_assoc($result);
  // Without a mount there is no row. PHP 5 turned the false into an array on the next line; PHP 8 refuses to.
  if (!is_array($mount)) $mount = array();

  $mount['acctid']=$target['acctid'];
  $mount = modulehook("bio-mount",$mount);
  if (!isset($mount['mountname']) || $mount['mountname']=="")
		  $mount['mountname'] = translate_inline("`iNone`i");

  // A module gives its numbers to the page (resurrection_bio_number()); what one prints stands under them as it is, and what
  // bioinfo prints under the player's own words.
  $GLOBALS['resurrection_bio_numbers'] = array();
  $lines = $heard(static function () use ($target): void { modulehook("biostat", $target); });
  $numbers = $GLOBALS['resurrection_bio_numbers'];
  $GLOBALS['resurrection_bio_numbers'] = null;
  $more = $heard(static function () use ($target): void { modulehook("bioinfo", $target); });

  $art = resurrection_comment_portrait((int)$id, (string)$target['race']);
  // Without a race the unknown portrait, as the character panel has it.
  if ($art === null) $art = \Resurrection\Ui\Art::portrait('', $name);
  rawoutput("<div class='rz-person'>".($art === null ? "" : "<img src='".htmlspecialchars($art['src'], ENT_QUOTES, 'UTF-8')."' alt='".htmlspecialchars($art['alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."' width='{$art['width']}' height='{$art['height']}'>")
	  ."<div><p class='rz-person-line'>".resurrection_plain_text($who)."</p>$clan<p class='rz-person-status".($loggedin ? " rz-person-online" : "")."'>".resurrection_plain_text(translate_inline($loggedin ? "Online now" : "Offline"))."</p>"
	  .($target['bio']>"" ? "<blockquote>".resurrection_nav_label(holidayize(soap($target['bio']),'output'))."</blockquote>" : "")
	  .($more !== "" ? "<div class='rz-person-more'>$more</div>" : "")."</div></div>");

  // What to do: a letter, then what a module offers (the Crier's Board's Follow and Block). Nothing of the game's own on one's own page.
  $send = $mine ? "" : "<a href='mail.php?op=write&amp;to={$target['login']}' class='".resurrection_button_class(true)."'>".resurrection_plain_text(translate_inline("Send Mail"))."</a>";
  $acts = $heard(static function () use ($target): void { modulehook("bioactions", $target); });
  if ($send.$acts !== "") rawoutput("<div class='rz-person-acts'>$send$acts</div>");
  // That the player blocks them, with Unblock: theirs alone, and there, with nothing in it, on every page but their own (maintenance task 96).
  if (!$mine) resurrection_bio_block($target, $return, $resurrection_bio_paper);

  // The numbers: the game's, a module's, then the rest of the game's. The title is one only when the name does not begin with it.
  $facts = array(array(translate_inline("Dragon kills"), number_format((int)$target['dragonkills'])));
  foreach ($numbers as $number) $facts[] = array($number['label'], $number['value']);
  $facts[] = array(translate_inline("Resurrections"), number_format((int)$target['resurrections']));
  $facts[] = array(translate_inline("Mount"), $mount['mountname']);
  $facts[] = array(translate_inline("Gender"), $genders[$target['sex']]);
  $title = trim(full_sanitize((string)$target['title']));
  if ($title !== "" && !str_starts_with($name." ", $title." ")) $facts[] = array(translate_inline("Title"), $title);
  $html = "";
  foreach ($facts as list($label, $value)) $html .= "<div><dt>".resurrection_plain_text($label)."</dt><dd>".resurrection_plain_text($value)."</dd></div>";
  rawoutput("<dl class='rz-facts'>$html</dl>");
  if ($lines !== "") rawoutput("<div class='rz-person-lines'>$lines</div>");

  rawoutput("<h2>".resurrection_plain_text(sprintf_translate("Recent Accomplishments (and Defeats) of %s", $name))."</h2>");
  $result = db_query("SELECT * FROM " . db_prefix("news") . " WHERE accountid=? ORDER BY newsdate DESC,newsid ASC LIMIT 100", true, [(int)$target['acctid']]);

  $odate="";
  $html = "";
  // The two days with a name, in relativedate()'s words.
  $days = array(date("Y-m-d")=>translate_inline("Today", "datetime"), date("Y-m-d", strtotime("-1 day"))=>translate_inline("Yesterday", "datetime"));
  tlschema("news");
  while ($row = db_fetch_assoc($result)) {
	  // A stored line whose arguments fail the schema is skipped; any other is the Daily News' own (maintenance task 71, lib/news_line.php).
	  $line = resurrection_news_line($row);
	  if ($line === null) continue;
	  $day = "";
	  if ($odate!=$row['newsdate']){
		  $day = $days[date("Y-m-d", strtotime($row['newsdate']))] ?? date("D, M d", strtotime($row['newsdate']));
		  $odate=$row['newsdate'];
	  }
	  $html .= "<li><span class='rz-lately-day'>".resurrection_plain_text($day)."</span><div class='rz-newswords'>".$line['html']."</div></li>";
  }
  tlschema();
  rawoutput($html === "" ? "<p class='rz-people-note'>".resurrection_plain_text(translate_inline("Nothing yet."))."</p>" : "<ol class='rz-lately'>$html</ol>");

  tlschema("nav");
  addnav("Return");
  if ($return=="list.php") {
	  addnav("Return to the warrior list",$return);
  } else {
	  addnav("Return whence you came",$return);
  }
  tlschema();

  $end = static function () use ($target): void { modulehook("bioend", $target); };
  if ($resurrection_bio_paper) {
	  rawoutput($heard($end));
	  paper_footer();
  }
  $end();
  page_footer();
} else {
	if ($resurrection_bio_paper) paper_header("Character has been deleted");
	else page_header("Character has been deleted");
	resurrection_small_page();
	output("This character is already deleted.");
  tlschema("nav");
  addnav("Return");
  if ($return=="list.php") {
	  addnav("Return to the warrior list",$return);
  } else {
	  addnav("Return whence you came",$return);
  }
  tlschema();
	if ($resurrection_bio_paper) paper_footer();
	page_footer();
}
?>