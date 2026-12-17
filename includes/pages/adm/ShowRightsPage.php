<?php

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

// Staff roles are reserved to administrators. Access follows the role only (see StaffRoles).
if (!StaffRoles::isAdmin((int) $USER['authlevel'])) throw new Exception("Permission error!");

function ShowRightsPage()
{
	global $LNG, $USER;

	// The old per-page rights grid (mode=rights) is retired: every link lands on the roles screen.
	if (HTTP::_GP('mode', '') !== 'users' || HTTP::_GP('sid', '') !== session_id()) {
		HTTP::redirectTo('admin.php?page=rights&mode=users&sid='.session_id());
	}

	$template	= new template();
	$template->loadscript('filterlist.js');
	$backUrl	= '?page=rights&mode=users&sid='.session_id();

	if ($_POST)
	{
		$id			= HTTP::_GP('id_1', 0);
		$authlevel	= HTTP::_GP('authlevel', -1);

		if (!StaffRoles::isAssignable($authlevel)) {
			$template->message($LNG['ad_authlevel_error_invalid'], $backUrl);
			exit;
		}

		if ($id == ROOT_USER) {
			$template->message($LNG['ad_authlevel_error_3'], $backUrl);
			exit;
		}

		if ($id == $USER['id']) {
			$template->message($LNG['ad_authlevel_error_self'], $backUrl);
			exit;
		}

		$target	= $GLOBALS['DATABASE']->getFirstRow("SELECT `id`, `authlevel` FROM ".USERS." WHERE `id` = ".((int) $id)." AND `universe` = ".((int) Universe::getEmulated()).";");
		if (empty($target)) {
			$template->message($LNG['ad_authlevel_error_notfound'], $backUrl);
			exit;
		}

		$GLOBALS['DATABASE']->query("UPDATE ".USERS." SET `authlevel` = ".((int) $authlevel).", `rights` = NULL WHERE `id` = ".((int) $id).";");

		$LOG = new Log(1);
		$LOG->target = (int) $id;
		$LOG->old = array('ad_authlevel_auth' => $LNG['rank_'.StaffRoles::normalize((int) $target['authlevel'])]);
		$LOG->new = array('ad_authlevel_auth' => $LNG['rank_'.$authlevel]);
		$LOG->save();

		$template->message($LNG['ad_authlevel_succes'], $backUrl);
		exit;
	}

	$universe	= (int) Universe::getEmulated();
	$getMode	= HTTP::_GP('get', '');
	$filters	= array('' => $LNG['ad_authlevel_tt'], 'mod' => $LNG['ad_authlevel_mm'], 'adm' => $LNG['ad_authlevel_aa'], 'pla' => $LNG['ad_authlevel_jj']);
	$where		= array('adm' => ' AND `authlevel` >= '.AUTH_ADM, 'mod' => ' AND `authlevel` IN ('.AUTH_MOD.', '.AUTH_OPS.')',
		'pla' => ' AND `authlevel` = '.AUTH_USR)[$getMode] ?? '';

	$users	= $GLOBALS['DATABASE']->query("SELECT `id`, `username`, `authlevel` FROM ".USERS." WHERE `universe` = ".$universe.$where." ORDER BY `username` ASC;");
	$UserList	= '';
	$team		= array();
	while ($row = $GLOBALS['DATABASE']->fetch_array($users)) {
		$role		= $LNG['rank_'.StaffRoles::normalize((int) $row['authlevel'])];
		$UserList	.= '<option value="'.((int) $row['id']).'">'.htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8').'&nbsp;&nbsp;('.$role.')</option>';
	}
	foreach (Database::get()->select('SELECT username, authlevel FROM %%USERS%% WHERE universe = :universe AND authlevel > :player
		ORDER BY authlevel DESC, username ASC;', [':universe' => $universe, ':player' => AUTH_USR]) as $row) {
		$team[] = array('name' => $row['username'], 'role' => $LNG['rank_'.StaffRoles::normalize((int) $row['authlevel'])]);
	}

	// What each grade may open, from the sidebar and StaffRoles; what a page keeps from the Staff grade (roles_limits).
	require_once 'includes/classes/AdminNav.class.php';
	$grid = AdminNav::grid(session_id());
	foreach ($grid as &$group) {
		foreach ($group['rows'] as &$row) {
			$row['staffLimit']	= $row['staff'] ? ($LNG['roles_limits'][$row['page']] ?? '') : '';
			$row['adminLimit']	= $row['founder'] ? $LNG['roles_founder'] : '';
		}
	}
	unset($group, $row);

	$Selector	= array();
	foreach (StaffRoles::ASSIGNABLE as $rank) {
		$Selector[$rank]	= $LNG['rank_'.$rank];
	}

	$template->assign_vars(array(
		'Selector'	=> $Selector,
		'UserList'	=> $UserList,
		'filters'	=> $filters,
		'filter'	=> $getMode,
		'team'		=> $team,
		'grid'		=> $grid,
		'sid'		=> session_id(),
	));

	$template->show('ModerrationUsersPage.tpl');
}
