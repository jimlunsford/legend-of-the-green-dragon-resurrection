<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
function dag_run_private(){
	require_once("modules/dag/misc_functions.php");
	global $session;
    require_once 'modules/dag/security.php';
	// The staff's bounty lists, as they were.
	if (httpget('manage')=="true"){
		if (httpget('op') === 'finalize') resurrection_consume_action('dag-place', (string)$session['user']['acctid']);
		dag_manage();
	}
	// The players' page (maintenance task 59): one page at Dag's address, and a bounty's press.
	require_once 'modules/dag/table.php';
	dag_table();
}

/**
 * A refused bounty in the game's frame (Phase 6 task 28, no dead ends, part 2): the status and message, and one way out,
 * Dag Durnick's table (runmodule.php?module=dag), whose GET only shows it; the Shades for the dead.
 */
function dag_refuse(int $status, string $message): never {
    global $session;
    resurrection_refuse_page($status, $message, "Dag Durnick's Table", $message,
        !empty($session['user']['alive']) ? ['Talk to Dag Durnick', 'runmodule.php?module=dag'] : null);
}
?>
