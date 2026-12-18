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

require_once __DIR__.'/../AchievementCatalog.class.php';
require_once __DIR__.'/../RaidLog.class.php';

class MissionCaseRecycling extends MissionFunctions implements Mission
{
	function __construct($Fleet)
	{
		$this->_fleet	= $Fleet;
	}
	
	function TargetEvent()
	{	
		global $pricelist, $resource;
		
		$resourceIDs	= array(901, 902, 903, 921);
		$debrisIDs		= array(901, 902);
		$resQuery		= array();
		$collectQuery	= array();
		
		$collectedGoods = array();
		foreach($debrisIDs as $debrisID)
		{
			$collectedGoods[$debrisID] = 0;
			$resQuery[]	= 'der_'.$resource[$debrisID];
		}

		$sql	= 'SELECT '.implode(',', $resQuery).', ('.implode(' + ', $resQuery).') as total
		FROM %%PLANETS%% WHERE id = :planetId AND universe = :universe FOR UPDATE';

		$targetData	= Database::get()->selectSingle($sql, array(
			':universe' => $this->_fleet['fleet_universe'],
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		if(!empty($targetData['total']))
		{
			$sql				= 'SELECT * FROM %%USERS%% WHERE id = :userId;';
			$targetUser			= Database::get()->selectSingle($sql, array(
				':userId'	=> $this->_fleet['fleet_owner']
			));

			$targetUserFactors	= getFactors($targetUser);

			// Get fleet capacity
			$fleetData			= FleetFunctions::unserialize($this->_fleet['fleet_array']);
			$recyclers			= array_intersect_key($fleetData, array_flip(FleetFunctions::RECYCLERS));

			$recyclerStorage	= FleetFunctions::GetFleetRoom($recyclers, $targetUserFactors);
			$otherFleetStorage	= FleetFunctions::GetFleetRoom(array_diff_key($fleetData, $recyclers), $targetUserFactors);

			$incomingGoods		= 0;
			foreach($resourceIDs as $resourceID)
			{
				$incomingGoods	+= $this->_fleet['fleet_resource_'.$resource[$resourceID]];
			}

			$totalStorage = $recyclerStorage + min(0, $otherFleetStorage - $incomingGoods);

			$param	= array(
				':planetId'	=> $this->_fleet['fleet_end_id']
			);

			// fast way
			$collectFactor	= min(1, $totalStorage / $targetData['total']);
			foreach($debrisIDs as $debrisID)
			{
				$fleetColName	= 'fleet_resource_'.$resource[$debrisID];
				$debrisColName	= 'der_'.$resource[$debrisID];

				$collectedGoods[$debrisID]			= ceil($targetData[$debrisColName] * $collectFactor);
				$collectQuery[]						= $debrisColName.' = GREATEST(0, '.$debrisColName.' - :'.$resource[$debrisID].')';
				$param[':'.$resource[$debrisID]]	= $collectedGoods[$debrisID];

				$this->UpdateFleet($fleetColName, $this->_fleet[$fleetColName] + $collectedGoods[$debrisID]);
			}

			$sql	= 'UPDATE %%PLANETS%% SET '.implode(',', $collectQuery).' WHERE id = :planetId;';

			Database::get()->update($sql, $param);
			RaidLog::record($this->_fleet['fleet_owner'], $this->_fleet['fleet_universe'],
				$this->_fleet['fleet_start_time'], RaidLog::RECYCLING, $collectedGoods);
			// Only the debris collected on this trip counts, never cargo loaded at departure.
			$haul = ['metal' => $collectedGoods[901], 'crystal' => $collectedGoods[902]];
			if (AchievementCatalog::meets($haul, AchievementCatalog::RECYCLE)) {
				Database::get()->update('UPDATE %%USERS%% SET ach_recycling_done = 1 WHERE id = :owner',
					[':owner' => $this->_fleet['fleet_owner']]);
			}
		}
		
		$LNG		= $this->getLanguage(NULL, $this->_fleet['fleet_owner']);
		
		$Message 	= sprintf($LNG['sys_recy_gotten'], 
			pretty_number($collectedGoods[901]), $LNG['tech'][901],
			pretty_number($collectedGoods[902]), $LNG['tech'][902]
		);

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 5,
			$LNG['sys_recy_report'], $Message, $this->_fleet['fleet_start_time'], NULL, 1, $this->_fleet['fleet_universe'], MessageKind::RECYCLING);

		$this->setState(FLEET_RETURN);
		$this->SaveFleet();
		Lairs::clearAbandoned((int) $this->_fleet['fleet_end_id']);
	}
	
	function EndStayEvent()
	{
		return;
	}
	
	function ReturnEvent()
	{
		$LNG		= $this->getLanguage(NULL, $this->_fleet['fleet_owner']);

		$sql		= 'SELECT name FROM %%PLANETS%% WHERE id = :planetId;';
		$planetName	= Database::get()->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_start_id'],
		), 'name');
	
		$Message	= sprintf($LNG['sys_tran_mess_owner'],
			$planetName, GetStartAddressLink($this->_fleet, ''),
			pretty_number($this->_fleet['fleet_resource_metal']), $LNG['tech'][901],
			pretty_number($this->_fleet['fleet_resource_crystal']), $LNG['tech'][902],
			pretty_number($this->_fleet['fleet_resource_deuterium']), $LNG['tech'][903]
		);

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 5, $LNG['sys_mess_fleetback'],
			$Message, $this->_fleet['fleet_end_time'], NULL, 1, $this->_fleet['fleet_universe'], MessageKind::BACK);

		$this->RestoreFleet();
	}
}