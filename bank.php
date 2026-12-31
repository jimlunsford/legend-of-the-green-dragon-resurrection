<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// translator ready
// addnews ready
// mail ready
require_once("common.php");
require_once("lib/systemmail.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");
require_once("lib/villagenav.php");
require_once("lib/bank_authority.php");
require_once("lib/bank_page.php");

tlschema("bank");

$op = httpget('op');
// Only the protected POST of a press moves gold; a GET (a link, a reload, a restored page) shows the page. The pages for
// a deposit and a withdrawal are gone (maintenance task 59): their addresses show the bank.
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$display = array('depositfinish'=>'', 'depositall'=>'', 'withdrawfinish'=>'', 'transfer2'=>'transfer', 'transfer3'=>'transfer');
if (!$posted && isset($display[$op])) $op = $display[$op];
if ($op == 'deposit' || $op == 'withdraw') $op = '';
// 1.1.2 enforced these only by hiding the navigation.
if (in_array($op, array('transfer','transfer2','transfer3'), true) && !resurrection_bank_transfers_allowed()) {
	resurrection_bank_refuse(403, 'Transfers are not available.');
}
// Each page's title is set once what a press did is known, so that it names the page that shows: Send Gold, the loan or
// the bank. The way out leads to the village from the bank, and to the bank from the other two.
$inner = false;
$loantitle = static fn (): string => $session['user']['goldinbank'] < 0 ? "Borrow More" : "Take Out a Loan";
if ($op=="transfer"){
	$inner = true;
	page_header("Send Gold");
	resurrection_bank_send();
}elseif($op=="transfer2"){
	$inner = true;
	page_header("Send Gold");
	try {
		resurrection_bank_allow(array('to','amount'));
		$to = \Resurrection\Http\Input::string($_POST, 'to');
		$string = resurrection_bank_search_pattern($to);
		$amt = resurrection_bank_amount();
		$typed = \Resurrection\Http\Input::string($_POST, 'amount');
	} catch (InvalidArgumentException $error) { resurrection_bank_failure($error); }
	// What can be known before a name is looked for, in the order the locked accounts are checked.
	$maxout = $session['user']['level']*getsetting("maxtransferout",25);
	$said = '';
	if ($session['user']['goldinbank']<0) $said = resurrection_bank_indebt();
	elseif ($session['user']['gold']+$session['user']['goldinbank']<$amt) {
		$said = resurrection_shop_words("`@Elessa`6 stands up to her full, but still diminutive height and glares at you, \"`@How can you transfer `^%s`@ gold when you only possess `^%s`@?`6\"", [number_format($amt), number_format($session['user']['gold']+$session['user']['goldinbank'])]);
	} elseif ($session['user']['amountouttoday']+$amt > $maxout) {
		$said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; you are not allowed to transfer more than `^%s`@ gold total per day.`6\"", [number_format($maxout)]);
	} elseif ($amt<(int)$session['user']['level']) {
		$said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; you might want to send a worthwhile transfer, at least as much as your level.`6\"");
	}
	$found = array();
	if ($said === '') {
		// Bound; at most 101 rows are needed to tell "more than 100".
		$result = db_query("SELECT acctid,name,login,level,race,transferredtoday FROM " . db_prefix("accounts") . " WHERE name LIKE ? ESCAPE '|' AND locked=0 ORDER BY login=? DESC, name=? DESC, login LIMIT 101", true, [$string, $to, $to]);
		while ($row = db_fetch_assoc($result)) $found[] = $row;
		$others = array_values(array_filter($found, static fn (array $row): bool => (int)$row['acctid'] !== (int)$session['user']['acctid']));
		if (count($found)>100){
			$said = resurrection_shop_words("`@Elessa`6 looks at you disdainfully and coldly, but politely, suggests you try narrowing down the field of who you want to send money to just a little bit!`n`n");
		}elseif (!$found){
			$said = resurrection_shop_words("`@Elessa`6 blinks at you from behind her spectacles, \"`@I'm sorry, but I can find no one matching that name who does business with our bank!  Please try again.`6\"");
		}elseif (!$others){
			$said = resurrection_shop_words("`@Elessa`6 glares at you, her eyes flashing dangerously, \"`@You may not transfer money to yourself!  That makes no sense!`6\"");
		}
	}
	if ($said !== '') {
		resurrection_shop_answer((string)translate_inline('Gold Not Sent'), [$said], [], true);
		resurrection_bank_send($to, $typed);
	} else {
		resurrection_bank_who($others, $amt, $to);
	}
}elseif($op=="transfer3"){
	try {
		resurrection_bank_allow(array('to','amount'));
		$to = \Resurrection\Http\Input::string($_POST, 'to');
		$amt = resurrection_bank_amount();
		$typed = \Resurrection\Http\Input::string($_POST, 'amount');
	} catch (InvalidArgumentException $error) { resurrection_bank_failure($error); }
	resurrection_shop_consume('bank-transfer', resurrection_bank_context('bank-transfer', $amt), resurrection_bank_why('bank-transfer', $amt));
	// The recipient is found by login, then locked with the sender in ascending account order.
	$found = db_query("SELECT acctid FROM " . db_prefix("accounts") . " WHERE login=?", true, [$to]);
	$recipient = count($found) == 1 ? (int)$found[0]['acctid'] : 0;
	try {
		$transfer = resurrection_bank_mutation(function () use ($amt, $recipient) {
			global $session;
			if (!resurrection_bank_transfers_allowed()) throw new DomainException('Transfers unavailable.');
			if ($session['user']['goldinbank']<0) return array('refused'=>'debt');
			if ($session['user']['gold']+$session['user']['goldinbank']<$amt) return array('refused'=>'funds');
			$rows = $recipient > 0 ? db_query("SELECT name,acctid,level,goldinbank,transferredtoday,locked FROM " . db_prefix("accounts") . " WHERE acctid=? FOR UPDATE", true, [$recipient]) : array();
			// The search never offers a locked account; neither does completion.
			if (count($rows) != 1 || $rows[0]['locked']) return array('refused'=>'missing');
			$row = $rows[0];
			$maxout = $session['user']['level']*getsetting("maxtransferout",25);
			$maxtfer = $row['level']*getsetting("transferperlevel",25);
			if ($session['user']['amountouttoday']+$amt > $maxout) return array('refused'=>'maxout', 'limit'=>$maxout);
			if ($maxtfer<$amt) return array('refused'=>'maxtfer', 'name'=>$row['name'], 'limit'=>$maxtfer);
			if ($row['transferredtoday']>=getsetting("transferreceive",3)) return array('refused'=>'received', 'name'=>$row['name']);
			if ($amt<(int)$session['user']['level']) return array('refused'=>'small');
			if ($row['acctid']==$session['user']['acctid']) return array('refused'=>'self');
			resurrection_bank_holds((int)$row['goldinbank'], $amt);
			debuglog("transferred $amt gold to", $row['acctid']);
			$session['user']['gold']-=$amt;
			if ($session['user']['gold']<0){
				//withdraw in case they don't have enough on hand.
				$session['user']['goldinbank']+=$session['user']['gold'];
				$session['user']['gold']=0;
			}
			$session['user']['amountouttoday']+= $amt;
			db_query("UPDATE ". db_prefix("accounts") . " SET goldinbank=goldinbank+?,transferredtoday=transferredtoday+1 WHERE acctid=?", true, [$amt, (int)$row['acctid']]);
			$subj = array("`^You have received a money transfer!`0");
			$body = array("`&%s`6 has transferred `^%s`6 gold to your bank account!",$session['user']['name'],$amt);
			systemmail((int)$row['acctid'],$subj,$body);
			return array('to'=>$row['name']);
		}, $recipient > 0 ? array($recipient) : array());
	} catch (Throwable $error) { resurrection_bank_failure($error); }
	$said = '';
	switch ($transfer['refused'] ?? '') {
		case 'debt': $said = resurrection_bank_indebt(); break;
		case 'funds': $said = resurrection_shop_words("`@Elessa`6 stands up to her full, but still diminutive height and glares at you, \"`@How can you transfer `^%s`@ gold when you only possess `^%s`@?`6\"", [number_format($amt), number_format($session['user']['gold']+$session['user']['goldinbank'])]); break;
		case 'missing': $said = resurrection_shop_words("`@Elessa`6 looks up from her ledger with a bit of surprise on her face, \"`@I'm terribly sorry, but I seem to have run into an accounting error, would you please try telling me what you wish to transfer again?`6\""); break;
		case 'maxout': $said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; you are not allowed to transfer more than `^%s`@ gold total per day.`6\"", [number_format($transfer['limit'])]); break;
		case 'maxtfer': $said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; `&%s`@ may only receive up to `^%s`@ gold per day.`6\"", [$transfer['name'], number_format($transfer['limit'])]); break;
		case 'received': $said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; `&%s`@ has received too many transfers today, you will have to wait until tomorrow.`6\"", [$transfer['name']]); break;
		case 'small': $said = resurrection_shop_words("`@Elessa`6 shakes her head, \"`@I'm sorry, but I cannot complete that transfer; you might want to send a worthwhile transfer, at least as much as your level.`6\""); break;
		case 'self': $said = resurrection_shop_words("`@Elessa`6 glares at you, her eyes flashing dangerously, \"`@You may not transfer money to yourself!  That makes no sense!`6\""); break;
	}
	if ($said !== '') {
		$inner = true;
		page_header("Send Gold");
		resurrection_shop_answer((string)translate_inline('Gold Not Sent'), [$said], [], true);
		resurrection_bank_send($to, $typed);
	} else {
		page_header("Ye Olde Bank");
		resurrection_shop_answer(resurrection_shop_format('%s Gold Sent to %s', [number_format($amt), trim(full_sanitize((string)$transfer['to']))]),
			[resurrection_shop_words("`@Elessa`6 smiles, \"`@The transfer has been completed!`6\"")]);
		resurrection_bank_page();
	}
}elseif($op=="depositfinish" || $op=="depositall"){
	$all = $op == 'depositall';
	try {
		resurrection_bank_allow($all ? array() : array('amount'));
		$typed = $all ? '' : \Resurrection\Http\Input::string($_POST, 'amount');
		$amount = $all ? 0 : resurrection_bank_amount();
	} catch (InvalidArgumentException $error) { resurrection_bank_failure($error); }
	$scope = $all ? 'bank-all' : 'bank-box';
	resurrection_shop_consume($scope, resurrection_bank_context($scope), resurrection_bank_why($scope));
	try {
		$deposit = resurrection_bank_mutation(function () use ($amount, $all) {
			global $session;
			$before = (int)$session['user']['goldinbank'];
			// The gold button pays the debt off where the purse can, else takes it all.
			if ($all && $before < 0 && $session['user']['gold'] > -$before) $amount = -$before;
			if ($amount==0){
				$amount=(int)$session['user']['gold'];
			}
			if ($amount>$session['user']['gold']) return array('short'=>$amount);
			resurrection_bank_holds($before, $amount);
			debuglog("deposited " . $amount . " gold in the bank");
			$session['user']['goldinbank']+=$amount;
			$session['user']['gold']-=$amount;
			return array('deposited'=>$amount, 'before'=>$before);
		});
	} catch (Throwable $error) { resurrection_bank_failure($error); }
	page_header("Ye Olde Bank");
	if (isset($deposit['short'])){
		$notenough = "`\$ERROR: Not enough gold in hand to deposit.`n`n`^You plunk your `&%s`^ gold on the counter and declare that you would like to deposit all `&%s`^ gold of it.`n`n`@Elessa`6 stares blandly at you for a few seconds until you become self conscious and recount your money, realizing your mistake.";
		resurrection_shop_answer((string)translate_inline('Not Enough on You'), [
			resurrection_shop_words($notenough, [number_format($session['user']['gold']), number_format($deposit['short'])]),
			resurrection_bank_balance_line('deposit'),
		], [], true);
		resurrection_bank_page($typed);
	}else{
		$depositdebt = "`@Elessa`6 records your deposit of `^%s `6gold in her ledger. \"`@Thank you, `&%s`@.  You now have a debt of `\$%s`@ gold to the bank and `^%s`@ gold in hand.`6\"";
		$depositbalance = "`@Elessa`6 records your deposit of `^%s `6gold in her ledger. \"`@Thank you, `&%s`@.  You now have a balance of `^%s`@ gold in the bank and `^%s`@ gold in hand.`6\"";
		$gold = number_format($deposit['deposited']);
		if ($deposit['deposited'] == 0) $headline = (string)translate_inline('Nothing to Deposit');
		elseif ($deposit['before'] < 0 && $session['user']['goldinbank'] >= 0) $headline = (string)translate_inline('Your Debt Is Paid Off');
		elseif ($deposit['before'] < 0) $headline = resurrection_shop_format('%s Gold Paid on Your Debt', [$gold]);
		else $headline = resurrection_shop_format('%s Gold Is in the Bank', [$gold]);
		resurrection_shop_answer($headline, [resurrection_shop_words($session['user']['goldinbank']>=0?$depositbalance:$depositdebt,
			[$gold, $session['user']['name'], number_format(abs($session['user']['goldinbank'])), number_format($session['user']['gold'])])]);
		resurrection_bank_page();
	}
}elseif($op=="borrow"){
	$inner = true;
	page_header($loantitle());
	resurrection_bank_loan();
}elseif($op=="withdrawfinish"){
	try {
		resurrection_bank_allow(array('amount','borrow'));
		$amount = resurrection_bank_amount();
		$typed = \Resurrection\Http\Input::string($_POST, 'amount');
		$borrowing = \Resurrection\Http\Input::string($_POST, 'borrow') != "";
	} catch (InvalidArgumentException $error) { resurrection_bank_failure($error); }
	// The box cannot borrow; only the loan's own intent may.
	$scope = $borrowing ? 'bank-borrow' : 'bank-box';
	resurrection_shop_consume($scope, resurrection_bank_context($scope), resurrection_bank_why($scope));
	try {
		$w = resurrection_bank_mutation(function () use ($amount, $borrowing) {
			global $session;
			$maxborrow = $session['user']['level']*getsetting("borrowperlevel",20);
			$w = resurrection_bank_withdrawal((int)$session['user']['gold'], (int)$session['user']['goldinbank'], $amount, $borrowing, (int)$maxborrow);
			$w['before'] = (int)$session['user']['goldinbank'];
			$w['maxborrow'] = $maxborrow;
			if ($w['outcome']=='short' || $w['outcome']=='limit') return $w;
			resurrection_bank_carries($w['gold']);
			if ($w['withdrew'] > 0 || $w['outcome']=='withdraw') debuglog("withdrew {$w['amount']} gold from the bank");
			if ($w['outcome']=='borrow') debuglog("borrows {$w['borrowed']} gold from the bank");
			$session['user']['gold'] = $w['gold'];
			$session['user']['goldinbank'] = $w['bank'];
			return $w;
		});
	} catch (Throwable $error) { resurrection_bank_failure($error); }
	page_header($w['outcome']=='limit' ? $loantitle() : "Ye Olde Bank");
	$recorded = static fn (string $words): string => resurrection_shop_words($words,
		[number_format($w['amount']), $session['user']['name'], number_format(abs($session['user']['goldinbank'])), number_format($session['user']['gold'])]);
	if ($w['outcome']=='short') {
		resurrection_shop_answer((string)translate_inline('Not Enough in the Bank'), [
			resurrection_shop_words("`\$ERROR: Not enough gold in the bank to withdraw.`^`n`n"),
			resurrection_shop_words("`6Having been informed that you have `^%s`6 gold in your account, you declare that you would like to withdraw all `^%s`6 of it.`n`n", [number_format($w['before']), number_format($w['amount'])]),
			resurrection_shop_words("`@Elessa`6 looks at you for a few moments without blinking, then advises you to take basic arithmetic.  You realize your folly and think you should try again."),
			resurrection_bank_balance_line('withdraw'),
		], [], true);
		resurrection_bank_page($typed);
	}else if($w['outcome']=='limit'){
		$inner = true;
		resurrection_shop_answer((string)translate_inline('Not Lent'), [resurrection_shop_words("`6Considering the `^%s`6 gold in your account, you ask to borrow `^%s`6. `@Elessa`6 peers through her ledger, runs a few calculations and then informs you that, at your level, you may only borrow up to a total of `^%s`6 gold.", [number_format($w['before']), number_format($w['amount']-$w['before']), number_format($w['maxborrow'])])], [], true);
		resurrection_bank_loan($typed);
	}else if($w['outcome']=='withdraw'){
		$headline = $w['amount'] == 0 ? (string)translate_inline('Nothing to Withdraw') : resurrection_shop_format('%s Gold Is on You', [number_format($w['amount'])]);
		resurrection_shop_answer($headline, [$recorded("`@Elessa`6 records your withdrawal of `^%s `6gold in her ledger. \"`@Thank you, `&%s`@.  You now have a balance of `^%s`@ gold in the bank and `^%s`@ gold in hand.`6\"")]);
		resurrection_bank_page();
	}else{
		$lines = array();
		if ($w['withdrew'] > 0) $lines[] = resurrection_shop_words("`6You withdraw your remaining `^%s`6 gold.", [number_format($w['withdrew'])]);
		if ($w['outcome']=='refused'){
			// Unreachable: the same inequality as the 'limit' refusal (1.1.2 printed the undefined $leftoborrow here).
			$lines[] = resurrection_shop_words($w['withdrew'] > 0 ? "`6Additionally, you ask to borrow `^%s`6 gold." : "`6You ask to borrow `^%s`6 gold.", [number_format($w['borrowed'])]);
			$lines[] = resurrection_shop_words("`@Elessa`6 looks up your account and informs you that you may only borrow up to `^%s`6 gold.", [number_format($w['maxborrow'])]);
			resurrection_shop_answer((string)translate_inline('Not Lent'), $lines, [], true);
		}else{
			$lines[] = resurrection_shop_words($w['withdrew'] > 0 ? "`6Additionally, you borrow `^%s`6 gold." : "`6You borrow `^%s`6 gold.", [number_format($w['borrowed'])]);
			$lines[] = $recorded("`@Elessa`6 records your withdrawal of `^%s `6gold in her ledger. \"`@Thank you, `&%s`@.  You now have a debt of `\$%s`@ gold to the bank and `^%s`@ gold in hand.`6\"");
			resurrection_shop_answer(resurrection_shop_format('%s Gold Borrowed', [number_format($w['borrowed'])]), $lines);
		}
		resurrection_bank_page();
	}
}else{
	page_header("Ye Olde Bank");
	checkday();
	resurrection_bank_page('', true);
}
if ($inner) resurrection_way_out('bank.php', 'The Bank');
else villagenav();

page_footer();

?>
