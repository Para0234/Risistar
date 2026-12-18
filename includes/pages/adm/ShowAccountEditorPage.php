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

# Actions not logged: Planet-Edit, Alliance-Edit 

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

// The editor holds the user row lock through both the update and its audit entry.
function editAccountOfficers(int $id, bool $add): string
{
	global $DATABASE, $LNG, $resource, $reslist, $locks;
	$universe = (int) Universe::getEmulated();
	$where = " WHERE id = ".$id." AND universe = ".$universe;
	$user = $DATABASE->getFirstRow("SELECT * FROM ".USERS.$where." FOR UPDATE;");
	if (!$user) {
		return $LNG['ad_pla_error_user'];
	}

	$before = $after = $updates = array();
	foreach ($reslist['officier'] as $element) {
		$field = $resource[$element];
		$before[$element] = $after[$element] = (int) $user[$field];
		$amount = max(0, round(HTTP::_GP($field, 0.0)));
		if (!$amount) {
			continue;
		}
		if ($element == 667) {
			if ($add && !Corsairs::enabled($universe)) {
				return $LNG['ad_corsairs_disabled'];
			}
			$after[$element] = $add ? 1 : 0;
			$updates[$element] = "`".$field."` = ".$after[$element];
		} else {
			$after[$element] += $add ? $amount : -$amount;
			$updates[$element] = "`".$field."` = `".$field."` ".($add ? '+' : '-')." '".$amount."'";
		}
	}

	// Corsair excludes the other main classes, which staff may still combine with each other.
	if ($add && $after[667] > 0) {
		$otherClasses = array_filter(array_intersect_key($after, $locks[667]), function ($level) {
			return $level > 0;
		});
		if ($otherClasses && array_intersect_key($updates, $otherClasses + array(667 => 1))) {
			if ($before[667] > 0) {
				return sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][667]);
			}
			foreach ($otherClasses as $class => $level) {
				if ($before[$class] > 0) {
					return sprintf($LNG['ad_offi_class_conflict'], $LNG['tech'][$class]);
				}
			}
			return $LNG['ad_offi_select_one_class'];
		}
	}

	if ($updates) {
		$DATABASE->query("UPDATE ".USERS." SET ".implode(', ', $updates).$where);
		$user = $DATABASE->getFirstRow("SELECT * FROM ".USERS.$where);
		foreach ($reslist['officier'] as $element) {
			$after[$element] = (int) $user[$resource[$element]];
		}
	}
	$log = new Log(1);
	$log->target = $id;
	$log->universe = $universe;
	$log->old = $before;
	$log->new = $after;
	$log->save();

	return $LNG[$add ? 'ad_add_offi_success' : 'ad_delete_offi_success'];
}

// Return only the public identity and the values displayed by this editor.
require_once ROOT_PATH . 'includes/classes/AdminPickers.class.php';

function accountEditorPreview(string $mode): void
{
    global $USER, $LNG, $resource, $reslist, $DATABASE;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $id = (int) HTTP::_GP('target', 0);
    $uni = (int) Universe::getEmulated();
    $groups = ['buildings'=>'build', 'ships'=>'fleet', 'defenses'=>'defense',
        'researchs'=>'tech', 'officiers'=>'officier'];
    $fields = [];
    if (isset($groups[$mode])) {
        foreach ($reslist[$groups[$mode]] as $element) {
            $fields[$resource[$element]] = $element;
        }
    }
    $player = in_array($mode, ['researchs', 'officiers', 'personal'], true);
    if ($mode === 'resources') {
        $player = HTTP::_GP('slot', '') === 'id_dark';
        $fields = $player ? ['darkmatter'=>921] : ['metal'=>901, 'crystal'=>902, 'deuterium'=>903];
    }
    if ($mode === 'alliances') {
        $row = $DATABASE->getFirstRow("SELECT ally_name AS name, ally_tag AS detail FROM ".ALLIANCE."
            WHERE id = $id AND ally_universe = $uni");
    } else {
        $columns = '';
        foreach ($fields as $field => $element) {
            $columns .= ($player ? 'u.' : 'p.').'`'.$field.'`, ';
        }
        $from = $player
            ? USERS." u LEFT JOIN ".PLANETS." p ON p.id = u.id_planet AND p.universe = u.universe WHERE u.id = $id AND u.universe = $uni"
            : PLANETS." p JOIN ".USERS." u ON u.id = p.id_owner AND u.universe = p.universe WHERE p.id = $id AND p.universe = $uni";
        $row = $DATABASE->getFirstRow("SELECT ".$columns."u.id AS owner, u.username, u.authlevel, p.image, p.name, p.planet_type,
            p.galaxy, p.system, p.planet, p.field_current, p.field_max FROM ".$from);
    }
    if (!$row) {
        exit('null');
    }
    if ($mode === 'personal' && !StaffRoles::isAdmin((int) $USER['authlevel']) && StaffRoles::isStaff((int) $row['authlevel'])) {
        exit(json_encode(['error'=>$LNG['ae_staff_forbidden']]));
    }
    if ($mode === 'ships' && !StaffRoles::isStaff((int) $row['authlevel'])) {
        $fields = array_diff($fields, StaffRoles::STAFF_ONLY_SHIPS);
    }
    $values = [];
    foreach ($fields as $field => $element) {
        if ($mode !== 'buildings' || in_array($element, $reslist['allow'][$row['planet_type']])) {
            $values[$element] = pretty_number($row[$field]);
        }
    }
    $detail = $row['detail'] ?? '';
    if (isset($row['planet'])) {
        $detail = ($player ? $row['name'] : $row['username'])." · [{$row['galaxy']}:{$row['system']}:{$row['planet']}] · "
            ."{$row['field_current']} / {$row['field_max']} cases";
    }
    exit(json_encode(['name'=>$player ? $row['username'] : $row['name'], 'detail'=>$detail,
        'image'=>$row['image'] ?? '', 'values'=>$values, 'owner'=>(int) ($row['owner'] ?? 0),
        'owner_name'=>$row['username'] ?? ''], JSON_INVALID_UTF8_SUBSTITUTE));
}

function moveAdminPlanet($db, int $id, int $uni): void
{
	global $LNG;
	$g = HTTP::_GP('g', 0);
	$s = HTTP::_GP('s', 0);
	$p = HTTP::_GP('p', 0);
	if (!PlayerUtil::checkPosition($uni, $g, $s, $p)) {
		throw new AdminInputError($LNG['po_complete_all2']);
	}
	$body = $db->getFirstRow("SELECT planet_type, id_luna FROM ".PLANETS." WHERE universe = $uni AND id = $id FOR UPDATE");
	if (!$body) {
		throw new AdminInputError($LNG['ad_pla_error_planets2']);
	}
	$coords = "galaxy = $g, `system` = $s, planet = $p";
	$target = $db->getFirstRow("SELECT id, id_owner, id_luna FROM ".PLANETS."
		WHERE universe = $uni AND galaxy = $g AND `system` = $s AND planet = $p AND planet_type = 1 FOR UPDATE");
	if ($body['planet_type'] == 1) {
		if ($target) {
			throw new AdminInputError($LNG['ad_pla_error_planets3']);
		}
		$moon = (int) $body['id_luna'];
		$db->query("UPDATE ".PLANETS." SET $coords WHERE universe = $uni AND id IN ($id, $moon)");
		$db->query("UPDATE ".USERS." SET $coords WHERE universe = $uni AND id_planet = $id");
	} else {
		if (!$target) {
			throw new AdminInputError($LNG['ad_pla_error_planets5']);
		}
		if ($target['id_luna']) {
			throw new AdminInputError($LNG['ad_pla_error_planets4']);
		}
		$db->query("UPDATE ".PLANETS." SET id_luna = 0 WHERE universe = $uni AND id_luna = $id");
		$db->query("UPDATE ".PLANETS." SET id_luna = $id WHERE universe = $uni AND id = ".(int) $target['id']);
		$db->query("UPDATE ".PLANETS." SET $coords, id_owner = ".(int) $target['id_owner']." WHERE universe = $uni AND id = $id");
	}
}

function ShowAccountEditorPage() 
{
	if ($_POST) {
		requireAdminToken(true);
	}

	global $LNG, $USER, $reslist, $resource;
	$template 	= new template();
	// The Staff grade sees what an account holds; only administrators change it.
	$canEdit	= StaffRoles::isAdmin((int) $USER['authlevel']);
	if ($_POST && !$canEdit) {
		$template->message($LNG['ae_read_only'], '?page=accounteditor');
		exit;
	}
	$template->assign_vars(['canEdit' => $canEdit]);

	$editMode = HTTP::_GP('edit', '');
	if ($_POST && in_array($editMode, ['buildings', 'researchs', 'ships', 'defenses', 'officiers', 'resources'], true)
		&& empty($_POST['add']) === empty($_POST['delete'])) {
		template::printMessage($LNG['po_complete_invalid']);
	}
	if (!$_POST && ($owner = (int) HTTP::_GP('planets_of', 0)) > 0) {
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		exit(json_encode(AdminPickers::planetsOf($owner, (int) Universe::getEmulated()), JSON_INVALID_UTF8_SUBSTITUTE));
	}
	if (!$_POST && HTTP::_GP('preview', 0) && in_array($editMode, [
		'buildings', 'researchs', 'ships', 'defenses', 'officiers', 'resources', 'planets', 'personal', 'alliances'
	], true)) {
		accountEditorPreview($editMode);
	}
	if ($editMode !== '') {
		$universe = (int) Universe::getEmulated();
		$template->assign_vars(['adminNames' => $editMode === 'alliances'
			? AdminPickers::namesJson([], AdminPickers::alliances($universe))
			: AdminPickers::namesJson(AdminPickers::players($universe), [])]);
	}
	switch($editMode)
	{
		case 'resources':
			$id         = HTTP::_GP('id', 0);
			$id_dark    = HTTP::_GP('id_dark', 0);
			$metal      = max(0, round(HTTP::_GP('metal', 0.0)));
			$cristal    = max(0, round(HTTP::_GP('cristal', 0.0)));
			$deut       = max(0, round(HTTP::_GP('deut', 0.0)));
			$dark		= HTTP::_GP('dark', 0);

			if ($_POST)
			{
				if (!empty($id))
					$before = $GLOBALS['DATABASE']->getFirstRow("SELECT `metal`,`crystal`,`deuterium`,`universe`  FROM ".PLANETS." WHERE `id` = '". $id ."';");
				if (!empty($id_dark))
					$before_dm = $GLOBALS['DATABASE']->getFirstRow("SELECT `darkmatter` FROM ".USERS." WHERE `id` = '". $id_dark ."';");
				if (!empty($_POST['add']))
				{
					if (!empty($id)) {
						$SQL  = "UPDATE ".PLANETS." SET ";
						$SQL .= "`metal` = `metal` + '".$metal."', ";
						$SQL .= "`crystal` = `crystal` + '".$cristal."', ";
						$SQL .= "`deuterium` = `deuterium` + '".$deut ."' ";
						$SQL .= "WHERE ";
						$SQL .= "`id` = '". $id ."' AND `universe` = '".Universe::getEmulated()."';";
						$GLOBALS['DATABASE']->query($SQL);
						$after 		= array('metal' => ($before['metal'] + $metal), 'crystal' => ($before['crystal'] + $cristal), 'deuterium' => ($before['deuterium'] + $deut));
					}
					
					if (!empty($id_dark)) {
						$SQL  = "UPDATE ".USERS." SET ";
						$SQL .= "`darkmatter` = `darkmatter` + '". $dark ."' ";
						$SQL .= "WHERE ";
						$SQL .= "`id` = '". $id_dark ."' AND `universe` = '".Universe::getEmulated()."' ";
						$GLOBALS['DATABASE']->query($SQL);
						$after_dm 	= array('darkmatter' => ($before_dm['darkmatter'] + $dark));
					}
				}
				elseif (!empty($_POST['delete']))
				{
					if (!empty($id)) {
						$SQL  = "UPDATE ".PLANETS." SET ";
						$SQL .= "`metal` = IF(`metal` > ". $metal .", `metal` - ". $metal .", 0), ";
						$SQL .= "`crystal` = IF(`crystal` > ". $cristal .", `crystal` - ". $cristal .", 0), ";
						$SQL .= "`deuterium` = IF(`deuterium` > ". $deut .", `deuterium` - ". $deut .", 0) ";
						$SQL .= "WHERE ";
						$SQL .= "`id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';";
						$GLOBALS['DATABASE']->query($SQL);
						$after 		= array('metal' => max(0, $before['metal'] - $metal), 'crystal' => max(0, $before['crystal'] - $cristal), 'deuterium' => max(0, $before['deuterium'] - $deut));
					}

					if (!empty($id_dark)) {
						$SQL  = "UPDATE ".USERS." SET ";
						$SQL .= "`darkmatter` = IF(`darkmatter` > ". (int) $dark .", `darkmatter` - ". (int) $dark .", 0) ";
						$SQL .= "WHERE ";
						$SQL .= "`id` = '". $id_dark ."';";
						$GLOBALS['DATABASE']->query($SQL);
						$after_dm 	= array('darkmatter' => max(0, $before_dm['darkmatter'] - $dark));
					}
				}
								
				if (!empty($id)) {
					$LOG = new Log(2);
					$LOG->target = $id;
					$LOG->universe = Universe::getEmulated();
					$LOG->old = $before;
					$LOG->new = $after;
					$LOG->save();
				}
				
				if (!empty($id_dark)) {
					$LOG = new Log(1);
					$LOG->target = $id_dark;
					$LOG->universe = Universe::getEmulated();
					$LOG->old = $before_dm;
					$LOG->new = $after_dm;
					$LOG->save();
				}

				if (!empty($_POST['add'])) {
					$template->message($LNG['ad_add_res_sucess'], '?page=accounteditor&edit=resources');
				} else if (!empty($_POST['delete'])) {
					$template->message($LNG['ad_delete_res_sucess'], '?page=accounteditor&edit=resources');
				}
				exit;
			}
			
			
			$template->show('AccountEditorPageResources.tpl');
		break;
		case 'ships':
			if($_POST)
			{
				$before1 = $GLOBALS['DATABASE']->getFirstRow("SELECT * FROM ".PLANETS." WHERE `id` = '". HTTP::_GP('id', 0) ."';");
				$owner = $GLOBALS['DATABASE']->getFirstRow("SELECT `authlevel` FROM ".USERS." WHERE `id` = '".(int) ($before1['id_owner'] ?? 0)."';");
				$ships = StaffRoles::isStaff((int) ($owner['authlevel'] ?? 0))
					? $reslist['fleet'] : array_diff($reslist['fleet'], StaffRoles::STAFF_ONLY_SHIPS);
				$before = array();
				$after = array();
				foreach($ships as $ID)
				{
					$before[$ID] = $before1[$resource[$ID]];
				}
				if (!empty($_POST['add']))
				{
					$SQL  = "UPDATE ".PLANETS." SET ";
					$SQL .= "`eco_hash` = '', ";
					foreach($ships as $ID)
					{
						$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
						$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				elseif (!empty($_POST['delete']))
				{
					$SQL  = "UPDATE ".PLANETS." SET ";
					$SQL .= "`eco_hash` = '', ";
					foreach($ships as $ID)
					{
						$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
						$QryUpdate[]	= "`".$resource[$ID]."` = IF(`".$resource[$ID]."` > ".$Count.", `".$resource[$ID]."` - ".$Count.", 0)";
						$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				
				$LOG = new Log(2);
				$LOG->target = HTTP::_GP('id', 0);
				$LOG->universe = $before1['universe'];
				$LOG->old = $before;
				$LOG->new = $after;
				$LOG->save();

				if (!empty($_POST['add'])) {
					$template->message($LNG['ad_add_ships_sucess'], '?page=accounteditor&edit=ships');
				} else if (!empty($_POST['delete'])) {
					$template->message($LNG['ad_delete_ships_sucess'], '?page=accounteditor&edit=ships');
				}
				exit;
			}

			$parse['ships']	= "";
			foreach($reslist['fleet'] as $ID)
			{
				$INPUT[$ID]	= array(
					'type'	=> $resource[$ID],
				);
			}

			$template->assign_vars(array(
				'inputlist'			=> $INPUT,
			));
						
			$template->show('AccountEditorPageShips.tpl');
		break;

		case 'defenses':
			if($_POST)
			{
				$before1 = $GLOBALS['DATABASE']->getFirstRow("SELECT * FROM ".PLANETS." WHERE `id` = '". HTTP::_GP('id', 0) ."';");
				$before = array();
				$after = array();
				foreach($reslist['defense'] as $ID)
				{
					$before[$ID] = $before1[$resource[$ID]];
				}
				if (!empty($_POST['add']))
				{
					$SQL  = "UPDATE ".PLANETS." SET ";
					foreach($reslist['defense'] as $ID)
					{
						$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
						$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				elseif (!empty($_POST['delete']))
				{
					$SQL  = "UPDATE ".PLANETS." SET ";
					foreach($reslist['defense'] as $ID)
					{
						$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
						$QryUpdate[]	= "`".$resource[$ID]."` = IF(`".$resource[$ID]."` > ".$Count.", `".$resource[$ID]."` - ".$Count.", 0)";
						$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query( $SQL);
					$Name	=	$LNG['log_nomoree'];
				}
				
				$LOG = new Log(2);
				$LOG->target = HTTP::_GP('id', 0);
				$LOG->universe = $before1['universe'];
				$LOG->old = $before;
				$LOG->new = $after;
				$LOG->save();

				if (!empty($_POST['add'])) {
					$template->message($LNG['ad_add_defenses_success'], '?page=accounteditor&edit=defenses');
				} else if (!empty($_POST['delete'])) {
					$template->message($LNG['ad_delete_defenses_success'], '?page=accounteditor&edit=defenses');
				}
				exit;
			}
			
			foreach($reslist['defense'] as $ID)
			{
				$INPUT[$ID]	= array(
					'type'	=> $resource[$ID],
				);
			}

			$template->assign_vars(array(
				'inputlist'			=> $INPUT,
			));
						
			$template->show('AccountEditorPageDefenses.tpl');
		break;
		break;

		case 'buildings':
			if($_POST)
			{
				$PlanetData = $GLOBALS['DATABASE']->getFirstRow("SELECT * FROM ".PLANETS." WHERE `id` = '". HTTP::_GP('id', 0) ."';");
				if(!isset($PlanetData))
				{
					$template->message($LNG['ad_add_not_exist'], '?page=accounteditor&edit=buildings');
				}
				$before = array();
				$after = array();
				foreach($reslist['allow'][$PlanetData['planet_type']] as $ID)
				{
					$before[$ID] = $PlanetData[$resource[$ID]];
				}
				if (!empty($_POST['add']))
				{
					$Fields	= 0;
					$SQL  = "UPDATE ".PLANETS." SET ";
					$SQL .= "`eco_hash` = '', ";
					foreach($reslist['allow'][$PlanetData['planet_type']] as $ID)
					{
						$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
						$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".$Count."'";
						$after[$ID] 	= $before[$ID] + $Count;
						$Fields			+= $Count;
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= ", `field_current` = `field_current` + '".$Fields."'";
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				elseif (!empty($_POST['delete']))
				{
					$Fields	= 0;
					$QryUpdate	= array();

					$SQL  = "UPDATE ".PLANETS." SET ";
					$SQL .= "`eco_hash` = '', ";
					foreach($reslist['allow'][$PlanetData['planet_type']] as $ID)
					{
						$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
						$QryUpdate[]	= "`".$resource[$ID]."` = IF(`".$resource[$ID]."` > ".$Count.", `".$resource[$ID]."` - ".$Count.", 0)";
						$after[$ID]		= max($before[$ID] - $Count,0);
						$Fields			+= $before[$ID] - $after[$ID];
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= ", `field_current` = `field_current` - '".$Fields."'";
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				
				$LOG = new Log(2);
				$LOG->target = HTTP::_GP('id', 0);
				$LOG->universe = Universe::getEmulated();
				$LOG->old = $before;
				$LOG->new = $after;
				$LOG->save();

				if (!empty($_POST['add'])) {
					$template->message($LNG['ad_add_build_success'], '?page=accounteditor&edit=buildings');
				} else if (!empty($_POST['delete'])) {
					$template->message($LNG['ad_delete_build_success'], '?page=accounteditor&edit=buildings');
				}
				exit;
			}
			
			foreach($reslist['build'] as $ID)
			{
				$INPUT[$ID]	= array(
					'type'	=> $resource[$ID],
				);
			}

			$template->assign_vars(array(
				'inputlist'			=> $INPUT,
			));
						
			$template->show('AccountEditorPageBuilds.tpl');
		break;

		case 'researchs':
			if($_POST)
			{
				$before1 = $GLOBALS['DATABASE']->getFirstRow("SELECT * FROM ".USERS." WHERE `id` = '". HTTP::_GP('id', 0) ."';");
				$before = array();
				$after = array();
				foreach($reslist['tech'] as $ID)
				{
					$before[$ID] = $before1[$resource[$ID]];
				}
				if (!empty($_POST['add']))
				{
					$SQL  = "UPDATE ".USERS." SET ";
					foreach($reslist['tech'] as $ID)
					{
						$QryUpdate[]	= "`".$resource[$ID]."` = `".$resource[$ID]."` + '".max(0, round(HTTP::_GP($resource[$ID], 0.0)))."'";
						$after[$ID] = $before[$ID] + max(0, round(HTTP::_GP($resource[$ID], 0.0)));
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				elseif (!empty($_POST['delete']))
				{
					$SQL  = "UPDATE ".USERS." SET ";
					foreach($reslist['tech'] as $ID)
					{
						$Count			= max(0, round(HTTP::_GP($resource[$ID], 0.0)));
						$QryUpdate[]	= "`".$resource[$ID]."` = IF(`".$resource[$ID]."` > ".$Count.", `".$resource[$ID]."` - ".$Count.", 0)";
						$after[$ID] = max($before[$ID] - max(0, round(HTTP::_GP($resource[$ID], 0.0))),0);
					}
					$SQL .= implode(", ", $QryUpdate);
					$SQL .= "WHERE ";
					$SQL .= "`id` = '".HTTP::_GP('id', 0)."' AND `universe` = '".Universe::getEmulated()."';";
					$GLOBALS['DATABASE']->query($SQL);
				}
				
				$LOG = new Log(1);
				$LOG->target = HTTP::_GP('id', 0);
				$LOG->universe = $before1['universe'];
				$LOG->old = $before;
				$LOG->new = $after;
				$LOG->save();
				
				if (!empty($_POST['add'])) {
					$template->message($LNG['ad_add_tech_success'], '?page=accounteditor&edit=researchs');
				} else if (!empty($_POST['delete'])) {
					$template->message($LNG['ad_delete_tech_success'], '?page=accounteditor&edit=researchs');
				}
				exit;
			}
			
			foreach($reslist['tech'] as $ID)
			{
				$INPUT[$ID]	= array(
					'type'	=> $resource[$ID],
				);
			}

			$template->assign_vars(array(
				'inputlist'			=> $INPUT,
			));
						
			$template->show('AccountEditorPageResearch.tpl');
		break;
		case 'personal':
			if ($_POST)
			{
				$id			= HTTP::_GP('id', 0);				
				$username	= HTTP::_GP('username', '', UTF8_SUPPORT);				
				$password	= HTTP::_GP('password', '', true);				
				$email		= HTTP::_GP('email', '');				
				$email_2	= HTTP::_GP('email_2', '');				
				$vacation	= HTTP::_GP('vacation', '');				
				$npc		= HTTP::_GP('npc', '');

				
				$universe	= (int) Universe::getEmulated();
				$before = $GLOBALS['DATABASE']->getFirstRow("SELECT `username`,`email`,`email_2`,`password`,`urlaubs_modus`,`urlaubs_until`,`is_corsair` FROM ".USERS." WHERE `id` = '".$id."' AND `universe` = '".$universe."';");
				if (!$before) {
					template::printMessage($LNG['ad_pla_error_user']);
				}
				$after = array();
				
				$PersonalQuery    =    "UPDATE ".USERS." SET ";

				if(!empty($username) && $id != ROOT_USER) {
					$PersonalQuery    .= "`username` = '".$GLOBALS['DATABASE']->sql_escape($username)."', ";
					$after['username'] = $username;
				}
				
				if(!empty($email) && $id != ROOT_USER) {
					$PersonalQuery    .= "`email` = '".$GLOBALS['DATABASE']->sql_escape($email)."', ";
					$after['email'] = $email;
				}
				
				if(!empty($email_2) && $id != ROOT_USER) {
					$PersonalQuery    .= "`email_2` = '".$GLOBALS['DATABASE']->sql_escape($email_2)."', ";
					$after['email_2'] = $email_2;
				}

				if(!empty($password) && $id != ROOT_USER) {
					$PersonalQuery    .= "`password` = '".$GLOBALS['DATABASE']->sql_escape(PlayerUtil::cryptPassword($password))."', ";
					$after['password'] = (PlayerUtil::cryptPassword($password) != $before['password']) ? 'CHANGED' : '';
				}
				$before['password'] = '';

				// Without a choice the NPC flag stays as it is.
				if ($npc == 'yes' || $npc == 'no') {
					$PersonalQuery    .= "`is_corsair` = '".($npc == 'yes' ? 1 : 0)."', ";
					$after['is_corsair'] = ($npc == 'yes' ? 1 : 0);
				}

				if ($vacation === 'yes' || $vacation === 'no') {
					$until = 0;
					if ($vacation === 'yes') {
						$until = TIMESTAMP;
						foreach (['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1] as $unit => $seconds) {
							if (($_POST[$unit] ?? '') !== '') {
								$until += AdminInput::number($unit, intdiv(2147483647 - $until, $seconds)) * $seconds;
							}
						}
					}
					$after['urlaubs_modus'] = (int) ($vacation === 'yes');
					$after['urlaubs_until'] = $until;
					$PersonalQuery .= "`urlaubs_modus` = ".$after['urlaubs_modus'].", `urlaubs_until` = ".$until.", ";
				}
				if (!$after) {
					template::printMessage($LNG['po_complete_invalid']);
				}
				$before = array_intersect_key($before, $after);
				$PersonalQuery = rtrim($PersonalQuery, ', ')." WHERE `id` = '".$id."' AND `universe` = '".$universe."'";
				$GLOBALS['DATABASE']->query($PersonalQuery);
				
				$LOG = new Log(1);
				$LOG->target = $id;
				$LOG->universe = $universe;
				$LOG->old = $before;
				$LOG->new = $after;
				$LOG->save();
				
				$template->message($LNG['ad_personal_succes'], '?page=accounteditor&edit=personal');
				exit;
			}
			
			$template->assign_vars(array(
				'Selector'				=> array(''	=> $LNG['select_option'], 'yes' => $LNG['one_is_no_1'], 'no' => $LNG['one_is_no_0']),
			));
						
			$template->show('AccountEditorPagePersonal.tpl');
		break;

		case 'officiers':
			if ($_POST)
			{
				$db = $GLOBALS['DATABASE'];
				$db->begin_transaction();
				try {
					$message = editAccountOfficers(HTTP::_GP('id', 0), !empty($_POST['add']));
					$db->commit();
				} catch (Throwable $e) {
					$db->rollback();
					throw $e;
				}
				$template->message($message, '?page=accounteditor&edit=officiers');
				exit;
			}
			
			foreach($reslist['officier'] as $ID)
			{
				$INPUT[$ID]	= array(
					'type'	=> $resource[$ID],
				);
			}

			$template->assign_vars(array(
				'inputlist'			=> $INPUT,
			));
						
			$template->show('AccountEditorPageOfficiers.tpl');
		break;

		case 'planets':
			if ($_POST)
			{
				$id				= HTTP::_GP('id', 0);
				$name = AdminInput::name('name', 20, true);
				$diameter = ($_POST['diameter'] ?? '') === '' ? 0 : AdminInput::number('diameter', 4294967295);
				$fields = ($_POST['fields'] ?? '') === '' ? 0 : AdminInput::number('fields', 65535);
				$buildings		= HTTP::_GP('0_buildings', '');
				$ships			= HTTP::_GP('0_ships', '');
				$defenses		= HTTP::_GP('0_defenses', '');
				$c_hangar		= HTTP::_GP('0_c_hangar', '');
				$c_buildings	= HTTP::_GP('0_c_buildings', '');
				$change_pos		= HTTP::_GP('change_position', '');
				$db = $GLOBALS['DATABASE'];
				$db->begin_transaction();
				if ($change_pos === 'on') {
					try {
						moveAdminPlanet($db, $id, $universe);
					} catch (Throwable $e) {
						$db->rollback();
						throw $e;
					}
				}

				if (!empty($name))
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET `name` = '".$GLOBALS['DATABASE']->sql_escape($name)."' WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");
						
				if ($buildings == 'on')
				{
					foreach($reslist['build'] as $ID) {
						$BUILD[]	= "`".$resource[$ID]."` = '0'";
					}
						
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET ".implode(', ',$BUILD)." WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");
				}
					
				if ($ships == 'on')
				{
					foreach($reslist['fleet'] as $ID) {
						$SHIPS[]	= "`".$resource[$ID]."` = '0'";
					}
					
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET ".implode(', ',$SHIPS)." WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");
				}
						
				if ($defenses == 'on')
				{
					foreach($reslist['defense'] as $ID) {
						$DEFS[]	= "`".$resource[$ID]."` = '0'";
					}
				
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET ".implode(', ',$DEFS)." WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");
				}

				if ($c_hangar == 'on')
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET `b_hangar` = '0', `b_hangar_plus` = '0', `b_hangar_id` = '' WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");

				if ($c_buildings == 'on')
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET `b_building` = '0', `b_building_id` = '' WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");

				if (!empty($diameter))
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET `diameter` = '".$diameter."' WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");

				if (!empty($fields))
					$GLOBALS['DATABASE']->query("UPDATE ".PLANETS." SET `field_max` = '".$fields."' WHERE `id` = '".$id."' AND `universe` = '".Universe::getEmulated()."';");
						
				$db->commit();
				$template->message($LNG['ad_pla_succes'], '?page=accounteditor&edit=planets');
				exit;
			}
			
			$template->show('AccountEditorPagePlanets.tpl');
		break;

		case 'alliances':
			if ($_POST)
			{
				$id				=	HTTP::_GP('id', 0);
				$name			=	HTTP::_GP('name', '', UTF8_SUPPORT);
				$changeleader	=	HTTP::_GP('changeleader', 0);
				$tag			=	HTTP::_GP('tag', '', UTF8_SUPPORT);
				$externo		=	HTTP::_GP('externo', '', true);
				$interno		=	HTTP::_GP('interno', '', true);
				$solicitud		=	HTTP::_GP('solicitud', '', true);
				$delete			=	HTTP::_GP('delete', '');
				$delete_u		=	HTTP::_GP('delete_u', '');

				$QueryF	=	$GLOBALS['DATABASE']->getFirstRow("SELECT * FROM ".ALLIANCE." WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");

				if (!empty($name))
					$GLOBALS['DATABASE']->query("UPDATE ".ALLIANCE." SET `ally_name` = '".$name."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");

				if (!empty($tag))
					$GLOBALS['DATABASE']->query("UPDATE ".ALLIANCE." SET `ally_tag` = '".$tag."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");

				$QueryF2	=	$GLOBALS['DATABASE']->getFirstRow("SELECT ally_id FROM ".USERS." WHERE `id` = '".$changeleader."';");
				$GLOBALS['DATABASE']->multi_query("UPDATE ".ALLIANCE." SET `ally_owner` = '".$changeleader."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';UPDATE ".USERS." SET `ally_rank_id` = '0' WHERE `id` = '".$changeleader."';");
						
				if (!empty($externo))
					$GLOBALS['DATABASE']->query("UPDATE ".ALLIANCE." SET `ally_description` = '".$externo."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");
				
				if (!empty($interno))
					$GLOBALS['DATABASE']->query("UPDATE ".ALLIANCE." SET `ally_text` = '".$interno."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");
					
				if (!empty($solicitud))
					$GLOBALS['DATABASE']->query("UPDATE ".ALLIANCE." SET `ally_request` = '".$solicitud."' WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';");
				
				if ($delete == 'on')
				{
					$GLOBALS['DATABASE']->multi_query("DELETE FROM ".ALLIANCE." WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';UPDATE ".USERS." SET `ally_id` = '0', `ally_rank_id` = '0', `ally_register_time` = '0' WHERE `ally_id` = '".$id."';");
				}

				if (!empty($delete_u))
				{
					$GLOBALS['DATABASE']->multi_query("UPDATE ".ALLIANCE." SET `ally_members` = ally_members - 1 WHERE `id` = '".$id."' AND `ally_universe` = '".Universe::getEmulated()."';UPDATE ".USERS." SET `ally_id` = '0', `ally_rank_id` = '0', `ally_register_time` = '0' WHERE `id` = '".$delete_u."' AND `ally_id` = '".$id."';");
				}


				$template->message($LNG['ad_ally_succes'], '?page=accounteditor&edit=alliances');
				exit;
			}
			
			$template->show('AccountEditorPageAlliance.tpl');
		break;

		default:
			$template->show('AccountEditorPageMenu.tpl');
		break;
	}
}
