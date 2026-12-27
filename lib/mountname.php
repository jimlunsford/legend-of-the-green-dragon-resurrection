<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// translator ready
// addnews ready
// mail ready
function getmountname()
{
	global $playermount;
	tlschema("mountname");
	$name = '';
	$lcname = '';
	if (isset($playermount['mountname'])) {
		$name = sprintf_translate("Your %s", $playermount['mountname']);
		$lcname = sprintf_translate("your %s", $playermount['mountname']);
	}
	tlschema();
	if (isset($playermount['newname']) && $playermount['newname'] != "") {
		$name = $playermount['newname'];
		$lcname = $playermount['newname'];
	}
	return array($name, $lcname);
}

/**
 * A mount row with a name of its own (maintenance task 87): newname is what a sentence calls the animal in place of "your
 * Pony" (getmountname()), basename the word Merick puts after "yer" (stables.php), and mountname, which the character panel
 * and the bio page print, both together. The row keeps what the stables call it as mountkind. Without a name, or a mount,
 * the row is as it was. Nothing of this is stored in the mounts table.
 *
 * @param mixed $mount a row of the mounts table, $playermount as getmount() gives it
 * @return mixed
 */
function resurrection_mount_named($mount, string $name)
{
	if ($name === '' || !is_array($mount) || !isset($mount['mountname'])) return $mount;
	if (!isset($mount['mountkind'])) $mount['mountkind'] = $mount['mountname'];
	tlschema("mountname");
	$mount['mountname'] = sprintf_translate("%s the %s", $name, $mount['mountkind']);
	tlschema();
	$mount['newname'] = $name;
	$mount['basename'] = $name;
	return $mount;
}

/**
 * The name a module gave the player's mount on this page (newname, basename and the mountname with it), put on the same
 * mount's row where the new day has read it again from the database (maintenance task 87). $had is the row before.
 *
 * @param array<string, mixed> $mount
 * @param mixed $had
 * @return array<string, mixed>
 */
function resurrection_mount_name_kept(array $mount, $had): array
{
	if ($mount === array() || !is_array($had) || (int)($had['mountid'] ?? 0) !== (int)$mount['mountid']) return $mount;
	if (($had['newname'] ?? '') === '' && ($had['basename'] ?? '') === '') return $mount;
	return array_replace($mount, array_intersect_key($had, array('newname'=>1, 'basename'=>1, 'mountname'=>1, 'mountkind'=>1)));
}
?>
