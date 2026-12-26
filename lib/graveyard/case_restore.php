<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once("lib/restore_authority.php");
// Only the protected POST restores. GET (the mausoleum's quiet link, a restored page) shows the mausoleum, with why
// nothing can be restored on top.
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$price = resurrection_restore_price((int)$session['user']['level'], (int)$session['user']['soulpoints']);
$max = $price['max'];
$favortoheal = $price['cost'];
$soul = (int)$session['user']['soulpoints'];
if ($posted){
	try { resurrection_haunt_fields(); } catch (InvalidArgumentException $error) { resurrection_restore_failure($error); }
	resurrection_dead_consume('graveyard-restore', resurrection_restore_context(), array('Return to the Mausoleum', 'graveyard.php?op=enter'), 'The Graveyard', static function () use ($deathoverlord): ?string {
		global $session;
		$now = resurrection_restore_price((int)$session['user']['level'], (int)$session['user']['soulpoints']);
		if ((int)$session['user']['soulpoints'] >= $now['max']) return resurrection_restore_full($deathoverlord);
		if ((int)$session['user']['deathpower'] < $now['cost']) return resurrection_restore_cursed($deathoverlord);
		return null;
	});
	try { $outcome = resurrection_restore(); } catch (Throwable $error) { resurrection_restore_failure($error); }
}elseif ($session['user']['soulpoints']>=$max){
	$outcome = 'full';
}elseif ($session['user']['deathpower']>=$favortoheal){
	$outcome = 'ask';
}else{
	$outcome = 'cursed';
}
if ($outcome=='granted'){
	// What he said, and what it brought as numbers.
	$gains = array(array('soulpoints', '+' . number_format($max - $soul), translate_inline('soul points')));
	if ($favortoheal > 0) $gains[] = array('favor', "\u{2212}" . number_format($favortoheal), translate_inline('favor'));
	$words = resurrection_shop_words("`\$%s`) calls you weak for needing restoration, but as you have enough favor with him, he grants your request at the cost of `4%s`) favor.", array($deathoverlord, $favortoheal));
	$said = (string)tlbutton_clear() . resurrection_answer_html(array(array(translate_inline('Your Soul Is Restored'), array(resurrection_appoencode_closed($words)))), $gains);
	resurrection_answer_opens();
}elseif ($outcome=='cursed'){
	$said = resurrection_dead_story(array(resurrection_restore_cursed($deathoverlord)), 'rz-lead');
}elseif ($outcome=='full'){
	$said = resurrection_dead_story(array(resurrection_restore_full($deathoverlord)), 'rz-lead');
}else{
	$said = '';
}
resurrection_mausoleum_page($said);
?>
