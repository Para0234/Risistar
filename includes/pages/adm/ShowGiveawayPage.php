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
// Applies the giveaway to the targeted planets and their owners.
function sendGiveaway(array $planetIN, $mainplanet, $no_inactive)
{
	global $resource, $reslist, $locks;
	$data		= array();
	
	$DataIDs	= array_merge($reslist['resstype'][1], $reslist['resstype'][3], $reslist['build'], $reslist['tech'], $reslist['fleet'], $reslist['defense'], array_diff($reslist['officier'], array(667)));
	
	$logOld		= array();
	$logNew		= array();
	$classGrants	= array();
	
	foreach($DataIDs as $ID)
	{
		$amount	= max(0, round(HTTP::_GP('element_'.$ID, 0.0)));
		$increase = isset($locks[667][$ID]) ? "IF(u.class_corsair > 0, 0, ".$amount.")" : $amount;
		$data[]	= $resource[$ID]." = ".$resource[$ID]." + ".$increase;
		if ($amount > 0 && isset($locks[667][$ID])) {
			$classGrants[$ID]	= $amount;
		}
		
		$logOld[$ID]	= 0;
		$logNew[$ID]	= $amount;
	}
	
	$from		= PLANETS." p INNER JOIN ".USERS." u ON p.id_owner = u.id";
	
	if ($mainplanet == true) {
		$from	.= " AND p.id = u.id_planet";
	}
	
	if ($no_inactive == true) {
		$from	.= " AND u.onlinetime > ".(TIMESTAMP - INACTIVE);
	}
	
	$where		= " WHERE p.universe = ".Universe::getEmulated()." AND p.planet_type IN (".implode(',', $planetIN).")";
	
	// Corsair-class accounts skip main class grants. When one is targeted, those grants
	// are logged for each account that received them instead of the whole universe.
	$receivers	= array();
	if (!empty($classGrants) && $GLOBALS['DATABASE']->getFirstCell("SELECT COUNT(*) FROM ".$from.$where." AND u.class_corsair > 0;") > 0) {
		$fields	= array();
		foreach($classGrants as $ID => $amount)
		{
			$fields[]		= "u.`".$resource[$ID]."`";
			$logNew[$ID]	= 0;
		}
		$receivers	= $GLOBALS['DATABASE']->fetchquery("SELECT DISTINCT u.id, ".implode(', ', $fields)." FROM ".$from.$where." AND u.class_corsair = 0;");
	}
	
	$GLOBALS['DATABASE']->query("UPDATE ".$from." SET ".implode(', ', $data).$where);
	
	foreach($receivers as $receiver)
	{
		$old	= array();
		$new	= array();
		foreach($classGrants as $ID => $amount)
		{
			$old[$ID]	= $receiver[$resource[$ID]];
			$new[$ID]	= $receiver[$resource[$ID]] + $amount;
		}
		$LOG = new Log(1);
		$LOG->target = $receiver['id'];
		$LOG->old = $old;
		$LOG->new = $new;
		$LOG->save();
	}
	
	$LOG = new Log(4);
	$LOG->target = 0;
	$LOG->old = $logOld;
	$LOG->new = $logNew;
	$LOG->save();
}

function ShowGiveaway()
{
	global $LNG, $resource, $reslist;
	$template	= new template();	
	// Corsair grants are individual account edits.
	$giveaway = $reslist;
	$giveaway['officier'] = array_diff($reslist['officier'], array(667));
	$action	= HTTP::_GP('action', '');
	if ($action == 'send') {
		requireAdminToken(true);
		$planet			= HTTP::_GP('planet', 0);
		$moon			= HTTP::_GP('moon', 0);
		$mainplanet		= HTTP::_GP('mainplanet', 0);
		$no_inactive	= HTTP::_GP('no_inactive', 0);
		
		if (!$planet && !$moon) {
			$template->message($LNG['ga_selectplanettype']);
			exit;
		}
		
		$planetIN	= array();
		
		if ($planet) {
			$planetIN[]	= "'1'";
		} 
		
		if ($moon) {
			$planetIN[]	= "'3'";
		} 
		
		sendGiveaway($planetIN, $mainplanet, $no_inactive);
		
		$template->message($LNG['ga_success']);
		exit;
	}	
	
	$template->assign_vars(array(	
		'reslist'		=> $giveaway
	));
	$template->show("giveaway.tpl");
}

