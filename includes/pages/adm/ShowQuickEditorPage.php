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

// A Corsair cannot gain another main class. Levels it already holds may stay.
function quickEditorRaisesCorsairClass(array $user, $element, $level): bool
{
	global $resource, $locks;
	return !empty($user['class_corsair']) && isset($locks[667][$element]) && $level > $user[$resource[$element]];
}

function ShowQuickEditorPage()
{
	if ($_POST) {
		requireAdminToken(true);
	}

	global $USER, $LNG, $reslist, $resource, $locks;
	$action	= HTTP::_GP('action', '');
	$edit	= HTTP::_GP('edit', '');
	$id 	= HTTP::_GP('id', 0);

	if ($action === 'send' && !$_POST) {
		throw new Exception('Permission error!');
	}
	switch($edit)
	{
		case 'planet':
			$DataIDs	= array_merge($reslist['fleet'], $reslist['build'], $reslist['defense']);
			$SpecifyItemsPQ	= "";

			foreach($DataIDs as $ID)
			{
				$SpecifyItemsPQ	.= "`".$resource[$ID]."`,";
			}
			$PlanetData	= $GLOBALS['DATABASE']->getFirstRow("SELECT ".$SpecifyItemsPQ." image, `name`, `id_owner`, `planet_type`, `galaxy`, `system`, `planet`, `destruyed`, `diameter`, `field_current`, `field_max`, `temp_min`, `temp_max`, `metal`, `crystal`, `deuterium` FROM ".PLANETS." WHERE `id` = '".$id."' AND universe = ".(int) Universe::getEmulated());
			if (!$PlanetData) {
				exit($LNG['ad_pla_error_planets2']);
			}
						
			if($action == 'send'){
				$SQL	= "UPDATE ".PLANETS." SET ";
				$Fields	= $PlanetData['field_current'];
				$old = $new = [];
				foreach($DataIDs as $ID)
				{
					if (!isset($_POST[$resource[$ID]])) {
						continue;
					}
					$level	= AdminInput::number($resource[$ID], in_array($ID, $reslist['build']) ? 255 : PHP_INT_MAX);
				
					$old[$ID] = $PlanetData[$resource[$ID]];
					$new[$ID] = $level;
					if(in_array($ID, $reslist['allow'][$PlanetData['planet_type']]))
					{
						$Fields	+= $level - $PlanetData[$resource[$ID]];
					}
					
					$SQL	.= "`".$resource[$ID]."` = ".$level.", ";
				}
				
				foreach ($reslist['resstype'][1] as $ID) {
					$field = $resource[$ID];
					$old[$ID] = $PlanetData[$field];
					$new[$ID] = round(AdminInput::number($field, PHP_INT_MAX, 0, 6));
					$SQL .= "`".$field."` = ".$new[$ID].", ";
				}
				$old['field_max'] = $PlanetData['field_max'];
				$new['field_max'] = AdminInput::number('field_max', 65535);
				$old['name'] = $PlanetData['name'];
				$new['name'] = AdminInput::name('name', 20);
				if ($Fields < 0 || $Fields > 65535) {
					throw new AdminInputError($LNG['admin_invalid_number']);
				}
				$SQL	.= "`field_current` = '".$Fields."', ";
				$SQL	.= "`field_max` = '".$new['field_max']."', ";
				$SQL	.= "`name` = '".$GLOBALS['DATABASE']->sql_escape($new['name'])."', ";
				$SQL	.= "`eco_hash` = '' ";
				$SQL	.= "WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';";
					
				$GLOBALS['DATABASE']->query($SQL);
				
				$LOG = new Log(2);
				$LOG->target = $id;
				$LOG->old = $old;
				$LOG->new = $new;
				$LOG->save();
		
				exit(sprintf($LNG['qe_edit_planet_sucess'], $new['name'], $PlanetData['galaxy'], $PlanetData['system'], $PlanetData['planet']));
			}
			$UserInfo				= $GLOBALS['DATABASE']->getFirstRow("SELECT `username` FROM ".USERS." WHERE `id` = '".$PlanetData['id_owner']."' AND `universe` = '".Universe::getEmulated()."';");

			$build = $defense = $fleet	= array();
			
			foreach($reslist['allow'][$PlanetData['planet_type']] as $ID)
			{
				$build[$ID]	= array(
					'type'	=> $resource[$ID],
					'name'	=> $LNG['tech'][$ID],
					'count'	=> pretty_number($PlanetData[$resource[$ID]]),
					'input'	=> $PlanetData[$resource[$ID]]
				);
			}
			
			foreach($reslist['fleet'] as $ID)
			{
				$fleet[$ID]	= array(
					'type'	=> $resource[$ID],
					'name'	=> $LNG['tech'][$ID],
					'count'	=> pretty_number($PlanetData[$resource[$ID]]),
					'input'	=> $PlanetData[$resource[$ID]]
				);
			}
			
			foreach($reslist['defense'] as $ID)
			{
				$defense[$ID]	= array(
					'type'	=> $resource[$ID],
					'name'	=> $LNG['tech'][$ID],
					'count'	=> pretty_number($PlanetData[$resource[$ID]]),
					'input'	=> $PlanetData[$resource[$ID]]
				);
			}

			$template	= new template();
			$template->assign_vars(array(
				'bodyclass'	=> 'standalone',	
				'build'			=> $build,
				'fleet'			=> $fleet,
				'defense'		=> $defense,
				'id'			=> $id,
				'image' => $PlanetData['image'],
				'ownerid'		=> $PlanetData['id_owner'],
				'ownername'		=> $UserInfo['username'],
				'name'			=> html_entity_decode($PlanetData['name'], ENT_QUOTES, 'UTF-8'),
				'galaxy'		=> $PlanetData['galaxy'],
				'system'		=> $PlanetData['system'],
				'planet'		=> $PlanetData['planet'],
				'field_min'		=> $PlanetData['field_current'],
				'field_max'		=> $PlanetData['field_max'],
				'temp_min'		=> $PlanetData['temp_min'],
				'temp_max'		=> $PlanetData['temp_max'],
				'metal'			=> floatToString($PlanetData['metal']),
				'crystal'		=> floatToString($PlanetData['crystal']),
				'deuterium'		=> floatToString($PlanetData['deuterium']),
				'metal_c'		=> pretty_number($PlanetData['metal']),
				'crystal_c'		=> pretty_number($PlanetData['crystal']),
				'deuterium_c'	=> pretty_number($PlanetData['deuterium']),
			));
			$template->show('QuickEditorPlanet.tpl');
		break;
		case 'player':
			$officers = array_diff($reslist['officier'], array(667));
			$DataIDs	= array_merge($reslist['tech'], $officers);
			$SpecifyItemsPQ	= "";

			foreach($DataIDs as $ID)
			{
				$SpecifyItemsPQ	.= "`".$resource[$ID]."`,";
			}
			$db = $GLOBALS['DATABASE'];
			if ($action == 'send') {
				$levels = [];
				foreach ($DataIDs as $ID) {
					$levels[$ID] = AdminInput::number($resource[$ID], 255);
				}
				$darkmatter = AdminInput::number('darkmatter', PHP_INT_MAX);
				$multi = isset($_POST['multi']) ? AdminInput::number('multi', 1) : null;
				$db->begin_transaction();
			}
			$lock = $action == 'send' ? ' FOR UPDATE' : '';
			$UserData	= $db->getFirstRow("SELECT ".$SpecifyItemsPQ." `class_corsair`, `username`, `authlevel`, `galaxy`, `system`, `planet`, `id_planet`, `darkmatter`, `authattack`, `authlevel` FROM ".USERS." WHERE `id` = '".$id."' AND `universe` = ".(int) Universe::getEmulated().$lock);
			if (!$UserData) {
				if ($action == 'send') {
					$db->rollback();
				}
				exit($LNG['ad_pla_error_user']);
			}
			$ChangePW	= $USER['id'] == ROOT_USER || ($id != ROOT_USER && $USER['authlevel'] > $UserData['authlevel']);
		
			if($action == 'send'){
				$SQL	= "UPDATE ".USERS." SET ";
				foreach($DataIDs as $ID)
				{
					$level = $levels[$ID];
					if (quickEditorRaisesCorsairClass($UserData, $ID, $level)) {
						$db->rollback();
						exit(sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][667]));
					}
					$SQL	.= "`".$resource[$ID]."` = ".$level.", ";
				}
				$SQL	.= "`darkmatter` = '".$darkmatter."', ";
				if(!empty($_POST['password']) && $ChangePW)
					$SQL	.= "`password` = '".PlayerUtil::cryptPassword(HTTP::_GP('password', '', true))."', ";

				$SQL	.= "`username` = '".$GLOBALS['DATABASE']->sql_escape(HTTP::_GP('name', '', UTF8_SUPPORT))."', ";
				$SQL	.= "`authattack` = '".($UserData['authlevel'] != AUTH_USR && HTTP::_GP('authattack', '') == 'on' ? $UserData['authlevel'] : 0)."' ";
				$SQL	.= "WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';";
				$db->query($SQL);
				
				$old = array();
				$new = array();
				foreach($DataIDs as $IDs)
                {
                    $old[$IDs]    = $UserData[$resource[$IDs]];
                    $new[$IDs]    = $levels[$IDs];
                }
				$old[921]			= $UserData[$resource[921]];
				$new[921]			= $darkmatter;
				$old['username']	= $UserData['username'];
				$new['username']	= $GLOBALS['DATABASE']->sql_escape(HTTP::_GP('name', '', UTF8_SUPPORT));
				$old['authattack']	= $UserData['authattack'];
				$new['authattack']	= ($UserData['authlevel'] != AUTH_USR && HTTP::_GP('authattack', '') == 'on' ? $UserData['authlevel'] : 0);
				$old['multi']		= $GLOBALS['DATABASE']->getFirstCell("SELECT COUNT(*) FROM ".MULTI." WHERE userID = ".$id.";");
				$new['multi'] = $ChangePW && $multi !== null ? $multi : $old['multi'];
			
				if ($old['multi'] != $new['multi'])
				{
					if($multi == 0)
					{
						$GLOBALS['DATABASE']->query("DELETE FROM ".MULTI." WHERE userID = ".((int) $id).";");
					}
					elseif($multi == 1)
					{
						$GLOBALS['DATABASE']->query("INSERT INTO ".MULTI." SET userID = ".((int) $id).";");
					}
				}
				
				$LOG = new Log(1);
				$LOG->target = $id;
				$LOG->old = $old;
				$LOG->new = $new;
				$LOG->save();
				$db->commit();
				
				exit(sprintf($LNG['qe_edit_player_sucess'], $UserData['username'], $id));
			}
			$PlanetInfo				= $GLOBALS['DATABASE']->getFirstRow("SELECT name, image, field_current, field_max FROM ".PLANETS." WHERE `id` = '".$UserData['id_planet']."' AND `universe` = '".Universe::getEmulated()."';");

			$tech		= array();
			$officier	= array();
			
			foreach($reslist['tech'] as $ID)
			{
				$tech[$ID]	= array(
					'type'	=> $resource[$ID],
					'name'	=> $LNG['tech'][$ID],
					'count'	=> pretty_number($UserData[$resource[$ID]]),
					'input'	=> $UserData[$resource[$ID]]
				);
			}
			foreach($officers as $ID)
			{
				$officier[$ID]	= array(
					'type'	=> $resource[$ID],
					'name'	=> $LNG['tech'][$ID],
					'count'	=> pretty_number($UserData[$resource[$ID]]),
					'input'	=> $UserData[$resource[$ID]]
				);
			}

			$template	= new template();
			$template->assign_vars(array(
				'bodyclass'	=> 'standalone',	
				'tech'			=> $tech,
				'officier'		=> $officier,
				'id'			=> $id,
				'image' => $PlanetInfo['image'] ?? '',
				'field_min' => $PlanetInfo['field_current'] ?? '',
				'field_max' => $PlanetInfo['field_max'] ?? '',
				'planetid'		=> $UserData['id_planet'],
				'planetname'	=> $PlanetInfo['name'],
				'name'			=> $UserData['username'],
				'galaxy'		=> $UserData['galaxy'],
				'system'		=> $UserData['system'],
				'planet'		=> $UserData['planet'],
				'authlevel'		=> $UserData['authlevel'],
				'authattack'	=> $UserData['authattack'],
				'multi'			=> $GLOBALS['DATABASE']->getFirstCell("SELECT COUNT(*) FROM ".MULTI." WHERE userID = ".$id.";"),
				'ChangePW'		=> $ChangePW,
                'yesorno'		=> array(1 => $LNG['one_is_yes_1'], 0 => $LNG['one_is_yes_0']),
				'darkmatter'	=> floatToString($UserData['darkmatter']),
				'darkmatter_c'	=> pretty_number($UserData['darkmatter']),
			));
			$template->show('QuickEditorUser.tpl');
		break;
	}
}