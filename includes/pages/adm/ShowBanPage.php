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

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

function ShowBanPage() 
{
	if ($_POST) {
		requireAdminToken(true);
	}

	global $LNG, $USER;
	
	$ORDER = HTTP::_GP('order', '') == 'id' ? "id" : "username";
	$WHEREBANA = HTTP::_GP('view', '') == 'bana' ? "AND `bana` = '1'" : "";

	// Moderators can only ban players; administrators can ban anyone but the root account.
	$isAdmin		= StaffRoles::isAdmin((int) $USER['authlevel']);
	$WHEREAUTH		= $isAdmin ? "" : "AND `authlevel` = '".AUTH_USR."' ";

	$UserList		= $GLOBALS['DATABASE']->query("SELECT `username`, `id`, `bana` FROM ".USERS." WHERE `id` != 1 ".$WHEREAUTH."AND `universe` = '".Universe::getEmulated()."' ".$WHEREBANA." ORDER BY ".$ORDER." ASC;");

	$UserSelect	= array('List' => '', 'ListBan' => '');
	
	$Users	=	0;
	while ($a = $GLOBALS['DATABASE']->fetch_array($UserList))
	{
		$UserSelect['List']	.=	'<option value="'.$a['username'].'">'.$a['username'].'&nbsp;&nbsp;(ID:&nbsp;'.$a['id'].')'.(($a['bana']	==	'1') ? $LNG['bo_characters_suus'] : '').'</option>';
		$Users++;
	}

	$GLOBALS['DATABASE']->free_result($UserList);
	
	$ORDER2 = HTTP::_GP('order2', '') == 'id' ? "id" : "username";
		
	$Banneds		=0;
	$UserListBan	= $GLOBALS['DATABASE']->query("SELECT `username`, `id` FROM ".USERS." WHERE `bana` = '1' AND `universe` = '".Universe::getEmulated()."' ORDER BY ".$ORDER2." ASC;");
	while ($b = $GLOBALS['DATABASE']->fetch_array($UserListBan))
	{
		$UserSelect['ListBan']	.=	'<option value="'.$b['username'].'">'.$b['username'].'&nbsp;&nbsp;(ID:&nbsp;'.$b['id'].')</option>';
		$Banneds++;
	}

	$GLOBALS['DATABASE']->free_result($UserListBan);

	$template	= new template();
	$template->loadscript('filterlist.js');


	$Name					= HTTP::_GP('ban_name', '', true);
	$BANUSER = PlayerUtil::banTarget(Universe::getEmulated(), $Name);

	if (isset($_POST['panel']) && !$BANUSER) {
		template::printMessage($LNG['ad_pla_error_user'], true, ['?page=bans', 3]);
	}
	if(isset($_POST['panel']))
	{
		if ($BANUSER['banaday'] <= TIMESTAMP)
		{
			$title			= $LNG['bo_bbb_title_1'];
			$changedate		= $LNG['bo_bbb_title_2'];
			$changedate_advert		= '';
			$reas					= '';
			$timesus				= '';
		}
		else
		{
			$title			= $LNG['bo_bbb_title_3'];
			$changedate		= $LNG['bo_bbb_title_6'];
			$changedate_advert	=	'<td class="c" width="18px"><img src="./styles/resource/images/admin/i.gif" class="tooltip" data-tooltip-content="'.$LNG['bo_bbb_title_4'].'"></td>';
				
			$reas			= $BANUSER['theme'] ?? '';
			$timesus		=	
				"<tr>
					<th>".$LNG['bo_bbb_title_5']."</th>
					<th height=25 colspan=2>"._date($LNG['php_tdformat'], $BANUSER['banaday'])."</th>
				</tr>";
		}
		
		
		$vacation	= ($BANUSER['urlaubs_modus'] == 1) ? true : false;
		
		$template->assign_vars(array(	
			'name'				=> $Name,
			'bantitle'			=> $title,
			'changedate'		=> $changedate,
			'reas'				=> $reas,
			'changedate_advert'	=> $changedate_advert,
			'timesus'			=> $timesus,
			'vacation'			=> $vacation,
		));
	} elseif (isset($_POST['bannow']) || isset($_POST['unban_name'])) {
		$ban = isset($_POST['bannow']);
		if (!$ban) {
			$Name = HTTP::_GP('unban_name', '', true);
		}
		$duration = HTTP::_GP('days', 0) * 86400 + HTTP::_GP('hour', 0) * 3600
			+ HTTP::_GP('mins', 0) * 60 + HTTP::_GP('secs', 0);
		$allowed = PlayerUtil::changeBan($USER, Universe::getEmulated(), $Name, $ban ? $duration : null,
			HTTP::_GP('why', '', true), isset($_POST['permanent']), isset($_POST['vacat']));
		$message = $ban ? $LNG['bo_the_player'].$Name.$LNG['bo_banned'] : $LNG['bo_the_player2'].$Name.$LNG['bo_unbanned'];
		$template->message($allowed ? $message : $LNG['bo_target_forbidden'], '?page=bans');
		exit;
	}

	$template->assign_vars(array(	
		'UserSelect'		=> $UserSelect,
		'usercount'			=> $Users,
		'bancount'			=> $Banneds,
	));
	
	$template->show('BanPage.tpl');
}
