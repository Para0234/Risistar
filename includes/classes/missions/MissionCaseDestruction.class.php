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
 * @link https://github.com/Para0234/Risistar
 */

require_once 'includes/classes/VarsLookup.class.php';

class MissionCaseDestruction extends MissionFunctions implements Mission
{
	function __construct($Fleet)
	{
		$this->_fleet	= $Fleet;
	}

	/**
	 * Chances in % that the moon falls (0 to 100, one decimal), then that the destroying fleet is lost,
	 * with $moonDestroyers (214) and $deathStars (233, worth five) left after the fight. $factor scales the moon
	 * chance (the Corsair moons, CorsairMoons::destroyFactor()).
	 */
	public static function chances($diameter, $moonDestroyers, $deathStars, $factor = 1.0)
	{
		$moon	= round((100 - sqrt($diameter)) * sqrt($moonDestroyers + $deathStars * 5) * $factor, 1);
		return array(
			'moon'	=> max(min($moon, 100), 0),
			'fleet'	=> round(sqrt($diameter) / 2),
		);
	}

	function TargetEvent()
	{
		global $resource, $reslist;

		$db				= Database::get();

		$fleetAttack	= array();
		$fleetDefend	= array();

		$userAttack		= array();
		$userDefend		= array();

		$incomingFleets	= array();

		$stealResource	= array(
			901	=> 0,
			902	=> 0,
			903	=> 0,
		);

		$debris			= array();

		$debrisResource	= array(901, 902);

		$messageHTML	= <<<HTML
<div class="raportMessage">
	<table>
		<tr>
			<td colspan="2"><a href="game.php?page=raport&raport=%s" target="_blank"><span class="%s">%s %s (%s)</span></a></td>
		</tr>
		<tr>
			<td>%s</td><td><span class="%s">%s: %s</span>&nbsp;<span class="%s">%s: %s</span></td>
		</tr>
		<tr>
			<td>%s</td><td><span>%s:&nbsp;<span class="reportSteal element901">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="reportSteal element902">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="reportSteal element903">%s</span></span></td>
		</tr>
		<tr>
			<td>%s</td><td><span>%s:&nbsp;<span class="reportDebris element901">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="reportDebris element902">%s</span></span></td>
		</tr>
	</table>
</div>
HTML;
		//Minize HTML
		$messageHTML	= str_replace(array("\n", "\t", "\r"), "", $messageHTML);

		$sql			= "SELECT * FROM %%PLANETS%% WHERE id = :planetId FOR UPDATE;";
		$targetPlanet 	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		$sql			= "SELECT * FROM %%USERS%% WHERE id = :userId;";
		$targetUser		= $db->selectSingle($sql, array(
			':userId'	=> $targetPlanet['id_owner']
		));
		$targetUser['factor']	= getFactors($targetUser, 'basic', $this->_fleet['fleet_start_time']);

		// Isolate lair resets, production and ACS bookkeeping from a cancelled fight.
		$db->beginTransaction();
		$planetUpdater	= new ResourceUpdate();

		list($targetUser, $targetPlanet)	= $planetUpdater->CalcResource($targetUser, $targetPlanet, true, $this->_fleet['fleet_start_time']);

		if($this->_fleet['fleet_group'] != 0)
		{
			$sql	= "DELETE FROM %%AKS%% WHERE id = :acsId;";
			$db->delete($sql, array(
				':acsId'	=> $this->_fleet['fleet_group'],
			));

			$sql	= "SELECT * FROM %%FLEETS%% WHERE fleet_group = :acsId;";

			$incomingFleetsResult = $db->select($sql, array(
				':acsId'	=> $this->_fleet['fleet_group'],
			));

			foreach($incomingFleetsResult as $incomingFleetRow)
			{
				$incomingFleets[$incomingFleetRow['fleet_id']] = $incomingFleetRow;
			}

			unset($incomingFleetsResult);
		}
		else
		{
			$incomingFleets = array($this->_fleet['fleet_id'] => $this->_fleet);
		}

		foreach($incomingFleets as $fleetID => $fleetDetail)
		{
			$sql	= "SELECT * FROM %%USERS%% WHERE id = :userId;";
			$fleetAttack[$fleetID]['player']	= $db->selectSingle($sql, array(
				':userId'	=> $fleetDetail['fleet_owner']
			));

			$fleetAttack[$fleetID]['player']['factor']	= getFactors($fleetAttack[$fleetID]['player'], 'attack', $this->_fleet['fleet_start_time']);
			$fleetAttack[$fleetID]['fleetDetail']		= $fleetDetail;
			$fleetAttack[$fleetID]['unit']				= FleetFunctions::unserialize($fleetDetail['fleet_array']);
			foreach(array_keys($fleetAttack[$fleetID]['unit']) as $CarrierShip)
			{
				if ($fleetAttack[$fleetID]['unit'][$CarrierShip] != 0)
				{
					//We grab data from the database on the ship we are looking on
					$singleship	= VarsLookup::get($CarrierShip);
					//Carriercapacity is either null or says which ships are carried by the ship.
					if ($singleship['carriercapacity'] != NULL)
					{
						//We hijack the unserialize to get all the carried ships
						$singleshiparray	= FleetFunctions::unserialize($singleship['carriercapacity']);
						foreach(array_keys($singleshiparray) as $singleshipnumber)
						{
							//And we add the new ships.
							if (isset($fleetAttack[$fleetID]['unit'][$singleshipnumber]))
							{
								$fleetAttack[$fleetID]['unit'][$singleshipnumber] += ($singleshiparray[$singleshipnumber] * $fleetAttack[$fleetID]['unit'][$CarrierShip]);
							}
							else
							{
								$fleetAttack[$fleetID]['unit'][$singleshipnumber] = ($singleshiparray[$singleshipnumber] * $fleetAttack[$fleetID]['unit'][$CarrierShip]);
							}
						}
					}
					//and then we hijack this function itself to remove all the containers too.
					if ($singleship['shipclass'] == 1001)
					{
						$fleetAttack[$fleetID]['unit'][$CarrierShip] = 0;
					}
				}
			}
			$userAttack[$fleetAttack[$fleetID]['player']['id']]	= $fleetAttack[$fleetID]['player']['username'];
		}

		$targetFleetsResult = self::stationedFleets($this->_fleet['fleet_end_id'], $this->_fleet['fleet_start_time']);

		foreach($targetFleetsResult as $fleetDetail)
		{
			// Nobody fights their own fleet: one held here by an attacker stays out of it.
			if (isset($userAttack[$fleetDetail['fleet_owner']])) {
				continue;
			}
			$fleetID	= $fleetDetail['fleet_id'];

			$sql	= "SELECT * FROM %%USERS%% WHERE id = :userId;";
			$fleetDefend[$fleetID]['player']			= $db->selectSingle($sql, array(
				':userId'	=> $fleetDetail['fleet_owner']
			));

			$fleetDefend[$fleetID]['player']['factor']	= getFactors($fleetDefend[$fleetID]['player'], 'attack', $this->_fleet['fleet_start_time']);
			$fleetDefend[$fleetID]['fleetDetail']		= $fleetDetail;
			$fleetDefend[$fleetID]['unit']				= FleetFunctions::unserialize($fleetDetail['fleet_array']);
			foreach(array_keys($fleetDefend[$fleetID]['unit']) as $CarrierShip)
			{
				if ($fleetDefend[$fleetID]['unit'][$CarrierShip] != 0)
				{
					//We grab data from the database on the ship we are looking on
					$singleship	= VarsLookup::get($CarrierShip);
					//Carriercapacity is either null or says which ships are carried by the ship.
					if ($singleship['carriercapacity'] != NULL)
					{
						//We hijack the unserialize to get all the carried ships
						$singleshiparray	= FleetFunctions::unserialize($singleship['carriercapacity']);
						foreach(array_keys($singleshiparray) as $singleshipnumber)
						{
							//And we add the new ships.
							if (isset($fleetDefend[$fleetID]['unit'][$singleshipnumber]))
							{
								$fleetDefend[$fleetID]['unit'][$singleshipnumber] += ($singleshiparray[$singleshipnumber] * $fleetDefend[$fleetID]['unit'][$CarrierShip]);
							}
							else
							{
								$fleetDefend[$fleetID]['unit'][$singleshipnumber] = ($singleshiparray[$singleshipnumber] * $fleetDefend[$fleetID]['unit'][$CarrierShip]);
							}
						}
					}
					//and then we hijack this function itself to remove all the containers too.
					if ($singleship['shipclass'] == 1001)
					{
						$fleetDefend[$fleetID]['unit'][$CarrierShip] = 0;
					}
				}
			}
			$userDefend[$fleetDefend[$fleetID]['player']['id']]	= $fleetDefend[$fleetID]['player']['username'];
		}

		unset($targetFleetsResult);

		$fleetDefend[0]['player']			= $targetUser;
		$fleetDefend[0]['player']['factor']	= getFactors($fleetDefend[0]['player'], 'attack', $this->_fleet['fleet_start_time']);
		$fleetDefend[0]['fleetDetail']		= array(
			'fleet_start_galaxy'	=> $targetPlanet['galaxy'],
			'fleet_start_system'	=> $targetPlanet['system'],
			'fleet_start_planet'	=> $targetPlanet['planet'],
			'fleet_start_type'		=> $targetPlanet['planet_type'],
		);

		$fleetDefend[0]['unit']				= array();

		foreach(array_merge($reslist['fleet'], $reslist['defense']) as $elementID)
		{
			if (empty($targetPlanet[$resource[$elementID]])) continue;

			$fleetDefend[0]['unit'][$elementID] = $targetPlanet[$resource[$elementID]];
		}
		foreach(array_keys($fleetDefend[0]['unit']) as $CarrierShip)
		{
			if ($fleetDefend[0]['unit'][$CarrierShip] != 0)
			{
				//We grab data from the database on the ship we are looking on
				$singleship	= VarsLookup::get($CarrierShip);
				//Carriercapacity is either null or says which ships are carried by the ship.
				if ($singleship['carriercapacity'] != NULL)
				{
					//We hijack the unserialize to get all the carried ships
					$singleshiparray	= FleetFunctions::unserialize($singleship['carriercapacity']);
					foreach(array_keys($singleshiparray) as $singleshipnumber)
					{
						//And we add the new ships.
						if (isset($fleetDefend[0]['unit'][$singleshipnumber]))
						{
							$fleetDefend[0]['unit'][$singleshipnumber] += ($singleshiparray[$singleshipnumber] * $fleetDefend[0]['unit'][$CarrierShip]);
						}
						else
						{
							$fleetDefend[0]['unit'][$singleshipnumber] = ($singleshiparray[$singleshipnumber] * $fleetDefend[0]['unit'][$CarrierShip]);
						}
					}
				}
					//and then we hijack this function itself to remove all the containers too.
					if ($singleship['shipclass'] == 1001)
					{
						$fleetDefend[0]['unit'][$CarrierShip] = 0;
					}
			}
		}
		$userDefend[$fleetDefend[0]['player']['id']]	= $fleetDefend[0]['player']['username'];

		require_once 'includes/classes/missions/functions/calculateAttack.php';

		$fleetIntoDebris	= Config::get($this->_fleet['fleet_universe'])->Fleet_Cdr;
		$defIntoDebris		= Config::get($this->_fleet['fleet_universe'])->Defs_Cdr;

		$sidesBefore		= array($fleetAttack, $fleetDefend);
		$combatResult 		= calculateAttack($fleetAttack, $fleetDefend, $fleetIntoDebris, $defIntoDebris,
			null, 'destruction', array($db, 'rollBack'));
		if ($combatResult === null) {
			$this->returnAfterFailedCombat($incomingFleets);
			return;
		}
		$db->commit();

		require_once 'includes/classes/RaidLog.class.php';
		RaidLog::losses($sidesBefore[0], $fleetAttack, $this->_fleet['fleet_universe'], $this->_fleet['fleet_start_time']);
		RaidLog::losses($sidesBefore[1], $fleetDefend, $this->_fleet['fleet_universe'], $this->_fleet['fleet_start_time']);

		foreach ($fleetAttack as $fleetID => $fleetDetail)
		{
			$fleetArray = '';
			$totalCount = 0;

			$fleetDetail['unit']	= array_filter($fleetDetail['unit']);
			foreach ($fleetDetail['unit'] as $elementID => $amount)
			{
				// We're getting info on the ship from the database
				$singleship	= VarsLookup::get($elementID);
				// A shipclass of 1000 means the ship is a carried ship, not a standard ship. Therefore, all non-1000 ships are added to the array, all carried ships are ignored. Just in case, containers are also removed.
				if ($singleship['shipclass'] < 1000)
				{
					$totalCount += $amount;
					$fleetArray .= $elementID.','.$amount.';';
				}
			}

			if($totalCount == 0)
			{
				if($this->_fleet['fleet_id'] == $fleetID)
				{
					$this->KillFleet();
				}
				else
				{
					$sql	= 'DELETE %%FLEETS%%, %%FLEETS_EVENT%%
					FROM %%FLEETS%%
					INNER JOIN %%FLEETS_EVENT%% ON fleetID = fleet_id
					WHERE fleet_id = :fleetId;';

					$db->delete($sql, array(
						':fleetId'	=> $fleetID
					));
				}

				$sql	= 'UPDATE %%LOG_FLEETS%% SET fleet_state = :fleetState WHERE fleet_id = :fleetId;';
				$db->update($sql, array(
					':fleetId'		=> $fleetID,
					':fleetState'	=> FLEET_HOLD,
				));

				unset($fleetAttack[$fleetID]);
			}
			elseif($totalCount > 0)
			{
				$sql = "UPDATE %%FLEETS%% fleet, %%LOG_FLEETS%% log SET
				fleet.fleet_array	= :fleetData,
				fleet.fleet_amount	= :fleetCount,
				log.fleet_array		= :fleetData,
				log.fleet_amount	= :fleetCount
				WHERE fleet.fleet_id = :fleetId AND log.fleet_id = :fleetId;";

				$db->update($sql, array(
					':fleetData'	=> substr($fleetArray, 0, -1),
					':fleetCount'	=> $totalCount,
					':fleetId'		=> $fleetID
			  	));
			}
			else
			{
				throw new OutOfRangeException("Negative Fleet amount ....");
			}
		}

		foreach ($fleetDefend as $fleetID => $fleetDetail)
		{
			if($fleetID != 0)
			{
				// Stay fleet
				$fleetArray = '';
				$totalCount = 0;

				$fleetDetail['unit']	= array_filter($fleetDetail['unit']);

				foreach ($fleetDetail['unit'] as $elementID => $amount)
				{
					// We're getting info on the ship from the database
					$singleship	= VarsLookup::get($elementID);
					// A shipclass of 1000 means the ship is a carried ship, not a standard ship. Therefore, all non-1000 ships are added to the array, all carried ships are ignored.  Just in case, containers are also removed.
					if ($singleship['shipclass'] < 1000)
					{
						$totalCount += $amount;
						$fleetArray .= $elementID.','.$amount.';';
					}
				}

				if($totalCount == 0)
				{
					$sql	= 'DELETE %%FLEETS%%, %%FLEETS_EVENT%%
					FROM %%FLEETS%%
					INNER JOIN %%FLEETS_EVENT%% ON fleetID = fleet_id
					WHERE fleet_id = :fleetId;';

					$db->delete($sql, array(
						':fleetId'	=> $fleetID
					));

					$sql	= 'UPDATE %%LOG_FLEETS%% SET fleet_state = :fleetState, fleet_end_stay = :time WHERE fleet_id = :fleetId;';
					$db->update($sql, array(
						':fleetId'		=> $fleetID,
						':fleetState'	=> FLEET_HOLD,
						':time'			=> $this->_fleet['fleet_start_time'],
					));

					unset($fleetDefend[$fleetID]);
				}
				elseif($totalCount > 0)
				{
					$sql = "UPDATE %%FLEETS%% fleet, %%LOG_FLEETS%% log SET
					fleet.fleet_array	= :fleetData,
					fleet.fleet_amount	= :fleetCount,
					log.fleet_array		= :fleetData,
					log.fleet_amount	= :fleetCount
					WHERE fleet.fleet_id = :fleetId AND log.fleet_id = :fleetId;";

					$db->update($sql, array(
	   					':fleetData'	=> substr($fleetArray, 0, -1),
						':fleetCount'	=> $totalCount,
						':fleetId'		=> $fleetID
					));
				}
				else
				{
					throw new OutOfRangeException("Negative Fleet amount ....");
				}
			}
			else
			{
				$params	= array(':planetId' => $this->_fleet['fleet_end_id']);

				// Planet fleet
				$fleetArray = array();
			foreach ($fleetDetail['unit'] as $elementID => $amount)
			{
				// We're getting info on the ship from the database
				$singleship	= VarsLookup::get($elementID);
				// A shipclass of 1000 means the ship is a carried ship, not a standard ship. Therefore, all non-1000 ships are added to the array, all carried ships are ignored.  Just in case, containers are also removed.
				if ($singleship['shipclass'] < 1000)
				{
					$fleetArray[] = '`'.$resource[$elementID].'` = :'.$resource[$elementID];
					$params[':'.$resource[$elementID]]	= $amount;
				}
			}

				if(!empty($fleetArray))
				{
					$sql = 'UPDATE %%PLANETS%% SET '.implode(', ', $fleetArray).' WHERE id = :planetId;';
					$db->update($sql, $params);
				}
			}
		}

		if ($combatResult['won'] == "a")
		{
			require_once 'includes/classes/missions/functions/calculateSteal.php';
			$stealResource = calculateSteal($fleetAttack, $targetPlanet);
		}

		$debrisPlanetId = $targetPlanet['id'];
		if($this->_fleet['fleet_end_type'] == 3)
		{
			// The debris of a moon goes to its planet
			$sql			= "SELECT id FROM %%PLANETS%% WHERE id_luna = :moonId;";
			$debrisPlanetId	= $db->selectSingle($sql, array(
				':moonId'	=> $this->_fleet['fleet_end_id']
			), 'id');
		}

		foreach($debrisResource as $elementID)
		{
			$debris[$elementID]			= $combatResult['debris']['attacker'][$elementID] + $combatResult['debris']['defender'][$elementID];
		}

		$reportInfo	= array(
			'thisFleet'				=> $this->_fleet,
			'debris'				=> $debris,
			'stealResource'			=> $stealResource,
			'moonChance'			=> NULL,
			'moonDestroy'			=> true,
			'moonName'				=> NULL,
			'moonDestroyChance'		=> NULL,
			'moonDestroySuccess'	=> NULL,
			'fleetDestroyChance'	=> NULL,
			'fleetDestroySuccess'	=> false,
		);

		switch($combatResult['won'])
		{
			// Win
			case "a":
				$survivors			= $fleetAttack[$this->_fleet['fleet_id']]['unit'];
				$chances			= self::chances($targetPlanet['diameter'], $survivors[214] ?? 0, $survivors[233] ?? 0,
					CorsairMoons::destroyFactor($targetPlanet, $this->_fleet['fleet_universe']));
				$moonDestroyChance	= $chances['moon'];

				$randChance	= mt_rand(1, 100);
				if ($randChance <= $moonDestroyChance && CorsairMoons::respawns($targetPlanet, $this->_fleet['fleet_universe']))
				{
					// A Corsair moon that comes back: the end of this event empties it.
					$respawn	= true;
					$reportInfo['moonDestroySuccess'] = 1;
				}
				elseif ($randChance <= $moonDestroyChance)
				{
					$sql		= 'SELECT id, id_owner FROM %%PLANETS%% WHERE id_luna = :moonId;';
					$parent		= $db->selectSingle($sql, array(
						':moonId'	=> $targetPlanet['id']
					));
					$planetID	= $parent['id'] ?? 0;
					// A mobile moon over another account's planet: its owner's fleets come back to its home planet, and the
					// fleets flying to it turn back on arrival, their target being gone.
					$foreign	= !empty($parent) && (int) $parent['id_owner'] !== (int) $targetPlanet['id_owner'];
					$homeID		= $foreign ? $db->selectSingle('SELECT id_planet FROM %%USERS%% WHERE id = :owner;', array(
						':owner'	=> $targetPlanet['id_owner']
					), 'id_planet') : $planetID;


					$sql		= 'UPDATE %%FLEETS%% JOIN %%PLANETS%% home ON home.id = :planetId SET
					fleet_start_type		= 1,
					fleet_start_galaxy		= home.galaxy,
					fleet_start_system		= home.`system`,
					fleet_start_planet		= home.planet,
					fleet_start_id			= home.id
					WHERE fleet_start_id	= :moonId;';

					$db->update($sql, array(
						':planetId'	=> $homeID,
						':moonId'	=> $targetPlanet['id']
					));

					if (!$foreign) {
					$sql		= 'UPDATE %%FLEETS%% SET
					fleet_end_type	= 1,
					fleet_end_id	= :planetId,
					fleet_mission	= IF(fleet_mission = 9, 1, fleet_mission)
					WHERE fleet_end_id = :moonId
					AND fleet_id != :fleetId;';

					$db->update($sql, array(
						':planetId'	=> $planetID,
						':moonId'	=> $targetPlanet['id'],
						':fleetId'	=> $this->_fleet['fleet_id']
					));

					$sql = "UPDATE %%AKS%% SET target = :planetId WHERE target = :moonId;";
					$db->update($sql, array(
						':planetId'	=> $planetID,
						':moonId'	=> $targetPlanet['id']
					));
					}

					PlayerUtil::deletePlanet($targetPlanet['id']);
					if ($targetPlanet['planet_type'] == 3 && $targetPlanet['id_owner'] > 0
						&& $targetPlanet['id_owner'] != $this->_fleet['fleet_owner']) {
						// Achievement for the owner who lost the moon.
						$db->update('UPDATE %%USERS%% SET ach_moon_destroyed = 1 WHERE id = :owner',
							[':owner' => $targetPlanet['id_owner']]);
					}

					$reportInfo['moonDestroySuccess'] = 1;
				} else {
					$reportInfo['moonDestroySuccess'] = 0;
				}

				$fleetDestroyChance	= $chances['fleet'];

				$randChance	= mt_rand(1, 100);
				if ($randChance <= $fleetDestroyChance)
				{
					$this->KillFleet();
					$reportInfo['fleetDestroySuccess'] = true;
				}
				else
				{
					$reportInfo['fleetDestroySuccess'] = false;
				}


				$reportInfo['moonDestroyChance']	= $moonDestroyChance;
				$reportInfo['fleetDestroyChance']	= $fleetDestroyChance;

				$attackStatus	= 'wons';
				$defendStatus	= 'loos';
				$class			= array('raportWin', 'raportLose');
				break;
			case "r":
				// Lose
				$attackStatus	= 'loos';
				$defendStatus	= 'wons';
				$class			= array('raportLose', 'raportWin');
				$reportInfo['moonDestroySuccess'] = -1;
				break;
			default:
				// Draw
				$attackStatus	= 'draws';
				$defendStatus	= 'draws';
				$class			= array('raportDraw', 'raportDraw');
				$reportInfo['moonDestroySuccess'] = -1;
				break;
		}

		require_once 'includes/classes/missions/functions/GenerateReport.php';
		require_once 'includes/classes/CombatReportCodec.class.php';
		$reportData	= GenerateReport($combatResult, $reportInfo);

		$reportID	= md5(uniqid('', true).TIMESTAMP);

		$sql	= 'INSERT INTO %%RW%% SET
		rid 		= :reportId,
		raport 		= :reportData,
		time 		= :time,
		attacker	= :attackers,
		defender	= :defenders;';

		$db->insert($sql, array(
			':reportId'		=> $reportID,
			':reportData'	=> CombatReportCodec::encode($reportData),
			':time'			=> $this->_fleet['fleet_start_time'],
			':attackers'	=> implode(',', array_keys($userAttack)),
			':defenders'	=> implode(',', array_keys($userDefend))
		));

		$i = 0;

		foreach(array($userAttack, $userDefend) as $data)
		{
			foreach($data as $userID => $userName)
			{
				$LNG		= $this->getLanguage(NULL, $userID);

				$message	= sprintf($messageHTML,
					$reportID,
					$class[$i],
					$LNG['sys_mess_attack_report'],
					sprintf(
						$LNG['sys_adress_planet'],
						$this->_fleet['fleet_end_galaxy'],
						$this->_fleet['fleet_end_system'],
						$this->_fleet['fleet_end_planet']
					),
					$LNG['type_planet_short_'.$this->_fleet['fleet_end_type']],
					$LNG['sys_lost'],
					$class[0],
					$LNG['sys_attack_attacker_pos'],
					pretty_number($combatResult['unitLost']['attacker']),
					$class[1],
					$LNG['sys_attack_defender_pos'],
					pretty_number($combatResult['unitLost']['defender']),
					$LNG['sys_gain'],
					$LNG['tech'][901],
					pretty_number($stealResource[901]),
					$LNG['tech'][902],
					pretty_number($stealResource[902]),
					$LNG['tech'][903],
					pretty_number($stealResource[903]),
					$LNG['sys_debris'],
					$LNG['tech'][901],
					pretty_number($debris[901]),
					$LNG['tech'][902],
					pretty_number($debris[902])
				);

				PlayerUtil::sendMessage($userID, 0, $LNG['sys_mess_tower'], 3, $LNG['sys_mess_attack_report'],
					$message, $this->_fleet['fleet_start_time'], NULL, 1, $this->_fleet['fleet_universe']);

				$sql	= "INSERT INTO %%TOPKB_USERS%% SET
				rid			= :reportId,
				role		= :userRole,
				username	= :username,
				uid			= :userId;";

				$db->insert($sql, array(
					':reportId'	=> $reportID,
					':userRole'	=> $i + 1,
					':username'	=> $userName,
					':userId'	=> $userID
				));
			}

			$i++;
		}

		$sql = 'UPDATE %%PLANETS%% SET
		der_metal	= der_metal + :metal,
		der_crystal	= der_crystal + :crystal
		WHERE id = :planetId;';

		$db->update($sql, array(
			':metal'	=> $debris[901],
			':crystal'	=> $debris[902],
			':planetId'	=> $debrisPlanetId
		));

		$sql = 'UPDATE %%PLANETS%% SET
		metal		= metal - :metal,
		crystal		= crystal - :crystal,
		deuterium	= deuterium - :deuterium
		WHERE id = :planetId;';

		$db->update($sql, array(
			':metal'		=> $stealResource[901],
			':crystal'		=> $stealResource[902],
			':deuterium'	=> $stealResource[903],
			':planetId'		=> $this->_fleet['fleet_end_id']
		));

		require_once 'includes/classes/BattleHall.class.php';
		$sql = 'INSERT INTO %%TOPKB%% SET
		units 		= :units,
		rid			= :reportId,
		time		= :time,
		universe	= :universe,
		result		= :result,
		moon		= :moon;';

		$db->insert($sql, array(
			':units'	=> $combatResult['unitLost']['attacker'] + $combatResult['unitLost']['defender'],
			':reportId'	=> $reportID,
			':time'		=> $this->_fleet['fleet_start_time'],
			':universe'	=> $this->_fleet['fleet_universe'],
			':result'	=> $combatResult['won'],
			':moon'		=> BattleHall::moonOutcome($reportInfo['moonDestroySuccess'])
		));

		$sql = 'UPDATE %%USERS%% SET
		`'.$attackStatus.'` = `'.$attackStatus.'` + 1,
		kbmetal		= kbmetal + :debrisMetal,
		kbcrystal	= kbcrystal + :debrisCrystal,
		lostunits	= lostunits + :lostUnits,
		desunits	= desunits + :destroyedUnits
		WHERE id IN ('.implode(',', array_keys($userAttack)).');';

		$db->update($sql, array(
			':debrisMetal'		=> $debris[901],
			':debrisCrystal'	=> $debris[902],
			':lostUnits'		=> $combatResult['unitLost']['attacker'],
			':destroyedUnits'	=> $combatResult['unitLost']['defender']
	  	));

		$sql = 'UPDATE %%USERS%% SET
		`'.$defendStatus.'` = `'.$defendStatus.'` + 1,
		kbmetal		= kbmetal + :debrisMetal,
		kbcrystal	= kbcrystal + :debrisCrystal,
		lostunits	= lostunits + :lostUnits,
		desunits	= desunits + :destroyedUnits
		WHERE id IN ('.implode(',', array_keys($userDefend)).');';

		$db->update($sql, array(
			':debrisMetal'		=> $debris[901],
			':debrisCrystal'	=> $debris[902],
			':lostUnits'		=> $combatResult['unitLost']['defender'],
			':destroyedUnits'	=> $combatResult['unitLost']['attacker']
		));

		if (!empty($respawn)) {
			CorsairMoons::respawn((int) $targetPlanet['id'], (int) $this->_fleet['fleet_start_time'], $this->_fleet['fleet_universe']);
		}

		$this->setState(FLEET_RETURN);
		$this->SaveFleet();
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

		$Message	= sprintf(
			$LNG['sys_fleet_won'],
			$planetName,
			GetStartAddressLink($this->_fleet, ''),
			pretty_number($this->_fleet['fleet_resource_metal']), $LNG['tech'][901],
			pretty_number($this->_fleet['fleet_resource_crystal']), $LNG['tech'][902],
			pretty_number($this->_fleet['fleet_resource_deuterium']), $LNG['tech'][903]
		);

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 5, $LNG['sys_mess_fleetback'],
			$Message, $this->_fleet['fleet_end_time'], NULL, 1, $this->_fleet['fleet_universe'], MessageKind::BACK);

		$this->RestoreFleet();
	}
}
