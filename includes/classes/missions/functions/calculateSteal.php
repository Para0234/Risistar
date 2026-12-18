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

require_once __DIR__.'/../../RaidLog.class.php';

function calculateSteal($attackFleets, $defenderPlanet)
{	
	// See: http://www.owiki.de/Beute
	global $resource;
	
	$firstResource	= 901;
	$secondResource	= 902;
	$thirdResource	= 903;
	
	$SortFleets 	= array();
	$capacity  	= 0;
	
	$stealResource	= array(
		$firstResource => 0,
		$secondResource => 0,
		$thirdResource => 0
	);
	
	foreach($attackFleets as $FleetID => $Attacker)
	{
		$SortFleets[$FleetID]	= FleetFunctions::GetFleetRoom($Attacker['unit'], $Attacker['player']['factor']);

		$SortFleets[$FleetID]	-= $Attacker['fleetDetail']['fleet_resource_metal'];
		$SortFleets[$FleetID]	-= $Attacker['fleetDetail']['fleet_resource_crystal'];
		$SortFleets[$FleetID]	-= $Attacker['fleetDetail']['fleet_resource_deuterium'];
		$SortFleets[$FleetID] = max(0, $SortFleets[$FleetID]);
		$capacity				+= $SortFleets[$FleetID];
	}
	
	$AllCapacity		= $capacity;
	if($AllCapacity <= 0)
	{
		return $stealResource;
	}
	
	// A winner takes at most Lairs::LOOT_SHARE of each stock.
	// Step 1
	$stealResource[$firstResource]		= min($capacity / 3, $defenderPlanet[$resource[$firstResource]] * Lairs::LOOT_SHARE);
	$capacity	-= $stealResource[$firstResource];

	// Step 2
	$stealResource[$secondResource] 	= min($capacity / 2, $defenderPlanet[$resource[$secondResource]] * Lairs::LOOT_SHARE);
	$capacity	-= $stealResource[$secondResource];

	// Step 3
	$stealResource[$thirdResource] 		= min($capacity, $defenderPlanet[$resource[$thirdResource]] * Lairs::LOOT_SHARE);
	$capacity	-= $stealResource[$thirdResource];

	// Step 4
	$oldMetalBooty  					= $stealResource[$firstResource];
	$stealResource[$firstResource] 		+= min($capacity / 2, $defenderPlanet[$resource[$firstResource]] * Lairs::LOOT_SHARE - $stealResource[$firstResource]);
	$capacity	-= $stealResource[$firstResource] - $oldMetalBooty;

	// Step 5
	$stealResource[$secondResource] 	+= min($capacity, $defenderPlanet[$resource[$secondResource]] * Lairs::LOOT_SHARE - $stealResource[$secondResource]);

$db	= Database::get();

	foreach($SortFleets as $FleetID => $Capacity)
	{
		$slotFactor	= $Capacity / $AllCapacity;
		
		$sql	= "UPDATE %%FLEETS%% SET
		`fleet_resource_metal` = `fleet_resource_metal` + '".($stealResource[$firstResource] * $slotFactor)."',
		`fleet_resource_crystal` = `fleet_resource_crystal` + '".($stealResource[$secondResource] * $slotFactor)."',
		`fleet_resource_deuterium` = `fleet_resource_deuterium` + '".($stealResource[$thirdResource] * $slotFactor)."'
		WHERE fleet_id = :fleetId;";

		$db->update($sql, array(
			':fleetId'	=> $FleetID,
	  	));
		$fleet	= $attackFleets[$FleetID];
		RaidLog::record($fleet['player']['id'], $fleet['fleetDetail']['fleet_universe'],
			$fleet['fleetDetail']['fleet_start_time'], empty($defenderPlanet['lair_tier']) ? RaidLog::LOOT : RaidLog::LAIR_LOOT, array(
			901 => $stealResource[$firstResource] * $slotFactor,
			902 => $stealResource[$secondResource] * $slotFactor,
			903 => $stealResource[$thirdResource] * $slotFactor,
		));
	}
	$first	= reset($attackFleets);
	RaidLog::record($defenderPlanet['id_owner'] ?? 0, $first['fleetDetail']['fleet_universe'],
		$first['fleetDetail']['fleet_start_time'], RaidLog::STOLEN, $stealResource);

	return $stealResource;
}
	