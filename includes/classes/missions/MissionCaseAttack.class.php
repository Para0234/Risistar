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

require_once 'includes/classes/VarsLookup.class.php';

class MissionCaseAttack extends MissionFunctions implements Mission
{
	function __construct($Fleet)
	{
		$this->_fleet	= $Fleet;
	}
	
	/** Debris left in orbit once a new moon took $moonShare % of the field (0 to 100). */
	public static function debrisLeftByMoon(float $debris, int $moonShare): float
	{
		return floor($debris * (100 - max(0, min(100, $moonShare))) / 100);
	}

	function TargetEvent()
	{	
		global $resource, $reslist;

		$db				= Database::get();
		$config			= Config::get($this->_fleet['fleet_universe']);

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
		$planetDebris	= array();
		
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

		// Lairs are frozen while the module is off. Otherwise fights on a lair run one at a time, each
		// against the strength and the doctrine the lair holds when the fleet reaches it (fleet_start_time).
		// Isolate lair resets, production and ACS bookkeeping from a cancelled fight.
		$db->beginTransaction();
		$lairTemplate	= false;
		$sql			= "SELECT id, planet, lair_tier FROM %%PLANETS%% WHERE id = :planetId;";
		$lair			= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		if(!empty($lair['lair_tier']))
		{
			if(!Corsairs::enabled($this->_fleet['fleet_universe']))
			{
				$db->commit();
				$this->setState(FLEET_RETURN);
				$this->SaveFleet();
				return;
			}
			$db->lockPlanet($lair['id']);
			$lairTemplate	= Lairs::reset($lair, (int) $this->_fleet['fleet_start_time']);
		}

		$sql			= "SELECT * FROM %%PLANETS%% WHERE id = :planetId FOR UPDATE;";
		$targetPlanet 	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		// return fleet if target planet deleted
		if($targetPlanet == false)
		{
			$db->commit();
			$this->setState(FLEET_RETURN);
			$this->SaveFleet();
			return;
		}

		$sql			= "SELECT * FROM %%USERS%% WHERE id = :userId;";
		$targetUser		= $db->selectSingle($sql, array(
			':userId'	=> $targetPlanet['id_owner']
		));
		$targetUser['factor']	= getFactors($targetUser, 'basic', $this->_fleet['fleet_start_time']);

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
		if ($lairTemplate)
		{
			$fleetDefend[0]['player']['factor']	= Lairs::combatFactor($fleetDefend[0]['player']['factor'], (float) $lairTemplate['bonus']);
		}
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
					//and then we hijack this function itself to remove all the containers too.
					if ($singleship['shipclass'] == 1001)
					{
						$fleetDefend[0]['unit'][$CarrierShip] = 0;
					}
				}
			}
		}
		$userDefend[$fleetDefend[0]['player']['id']]	= $fleetDefend[0]['player']['username'];
		
		require_once 'includes/classes/missions/functions/calculateAttack.php';

		$fleetIntoDebris	= $config->Fleet_Cdr;
		$defIntoDebris		= $config->Defs_Cdr;
		
		$sidesBefore		= array($fleetAttack, $fleetDefend);
		$combatResult 		= calculateAttack($fleetAttack, $fleetDefend, $fleetIntoDebris, $defIntoDebris,
			null, 'attack', array($db, 'rollBack'));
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
				// A shipclass of 1000 means the ship is a carried ship, not a standard ship. Therefore, all non-1000 ships are added to the array, all carried ships are ignored. Just in case, all containers are also removed.
				if ($singleship['shipclass'] < 1000)
				{
					$totalCount += $amount;
					$fleetArray .= $elementID.','.floatToString($amount).';';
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
					// A shipclass of 1000 means the ship is a carried ship, not a standard ship. Therefore, all non-1000 ships are added to the array, all carried ships are ignored. Just in case, containers are also removed.
					if ($singleship['shipclass'] < 1000)
					{
						$totalCount += $amount;
						$fleetArray .= $elementID.','.floatToString($amount).';';
					}
				}
/*				foreach ($fleetDetail['unit'] as $elementID => $amount)
				{				
					$fleetArray .= $elementID.','.floatToString($amount).';';
					$totalCount += $amount;
				}*/
				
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
				// Checking each ship to see if it is a carried ship
				foreach ($fleetDetail['unit'] as $elementID => $amount)
				{
					//We set the default amount of ships
					$params[':'.$resource[$elementID]]	= $amount;
					//We get the informations on the ship to get the shipclass
					$singleship	= VarsLookup::get($elementID);
					//A shipclass of 1000 indicates a carried ship that needs to be discarded after battle. Just in case, shipclass 1001 (containers) are also discarded.
					if ($singleship['shipclass'] >= 1000)
					{
						$params[':'.$resource[$elementID]]	= 0;
					}
//					else
//					{
						//If it isn't a class 1000 ship, we add them to the amount of ships.
						$fleetArray[] = '`'.$resource[$elementID].'` = :'.$resource[$elementID];
//					}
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
		
		if($this->_fleet['fleet_end_type'] == 3)
		{
			// Use planet debris, if attack on moons
			$sql			= "SELECT der_metal, der_crystal FROM %%PLANETS%% WHERE id_luna = :moonId;";
			$targetDebris	= $db->selectSingle($sql, array(
				':moonId'	=> $this->_fleet['fleet_end_id']
			));
			$targetPlanet['der_metal'] += $targetDebris['der_metal'];
			$targetPlanet['der_crystal'] += $targetDebris['der_crystal'];
		}
		
		foreach($debrisResource as $elementID)
		{
			$debris[$elementID]			= $combatResult['debris']['attacker'][$elementID] + $combatResult['debris']['defender'][$elementID];
			$planetDebris[$elementID]	= $targetPlanet['der_'.$resource[$elementID]] + $debris[$elementID];
		}
		
		$debrisTotal		= array_sum($debris);
		
		$moonFactor			= $config->moon_factor;
		$maxMoonChance		= $config->moon_chance;
		
		if(($targetPlanet['id_luna'] == 0 || CorsairMoons::onItsWay((int) $targetPlanet['id_luna'])) && $targetPlanet['planet_type'] == 1
			&& empty($targetPlanet['lair_tier']))
		{
			$chanceCreateMoon	= round($debrisTotal / 100000 * $moonFactor);
			$chanceCreateMoon	= min($chanceCreateMoon, $maxMoonChance);
		}
		else
		{
			$chanceCreateMoon	= 0;
		}

		if (class_exists('PlayerTelemetry', false)) {
			PlayerTelemetry::record((int)$this->_fleet['fleet_owner'], (int)$this->_fleet['fleet_universe'],
				'combat', (int)$this->_fleet['fleet_target_owner'], (int)$this->_fleet['fleet_id'],
				['planet'=>(int)$this->_fleet['fleet_end_id'], 'moon_chance'=>(float)$chanceCreateMoon,
					'engine'=>array_intersect_key((array) calculateAttackStats(),
						array_flip(['engine', 'fallback', 'ms', 'peakMb', 'rounds', 'seed']))],
				false, (int)$this->_fleet['fleet_start_time']);
		}
		$reportInfo	= array(
			'thisFleet'				=> $this->_fleet,
			'debris'				=> $debris,
			'stealResource'			=> $stealResource,
			'moonChance'			=> $chanceCreateMoon,
			'moonDestroy'			=> false,
			'moonName'				=> NULL,
			'moonDestroyChance'		=> NULL,
			'moonDestroySuccess'	=> NULL,
			'fleetDestroyChance'	=> NULL,
			'fleetDestroySuccess'	=> NULL,
		);
		
		$randChance	= mt_rand(1, 100);
		if ($randChance <= $chanceCreateMoon && PlayerUtil::createMoon(
			$this->_fleet['fleet_universe'],
			$this->_fleet['fleet_end_galaxy'],
			$this->_fleet['fleet_end_system'],
			$this->_fleet['fleet_end_planet'],
			$targetUser['id'],
			$chanceCreateMoon
		))
		{
			$LNG					= $this->getLanguage($targetUser['lang']);
			$reportInfo['moonName']	= $LNG['type_planet_3'];
			
			// The moon forms from the debris: it takes its share of the field, the rest stays in orbit.
			$moonShare	= (int) Config::get($this->_fleet['fleet_universe'])->debris_moon;
			foreach($debrisResource as $elementID)
			{
				$planetDebris[$elementID]	= self::debrisLeftByMoon($planetDebris[$elementID], $moonShare);
			}
		}
		
		require_once 'includes/classes/missions/functions/GenerateReport.php';
		require_once 'includes/classes/CombatReportCodec.class.php';
		$reportData	= GenerateReport($combatResult, $reportInfo);
		
		switch($combatResult['won'])
		{
			case "a":
				// Win
				$attackStatus	= 'wons';
				$defendStatus	= 'loos';
				$class			= array('raportWin', 'raportLose');
				break;
			case "r":
				// Lose
				$attackStatus	= 'loos';
				$defendStatus	= 'wons';
				$class			= array('raportLose', 'raportWin');
				break;
			case "w":
			default:
				// Draw
				$attackStatus	= 'draws';
				$defendStatus	= 'draws';
				$class			= array('raportDraw', 'raportDraw');
				break;
		}
		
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
		
		if($this->_fleet['fleet_end_type'] == 3)
		{
			$debrisType	= 'id_luna';
		}
		else
		{
			$debrisType	= 'id';
		}
		
		$sql = 'UPDATE %%PLANETS%% SET
		der_metal	= :metal,
		der_crystal	= :crystal
		WHERE '.$debrisType.' = :planetId;';

		// The planet lock keeps other lair fights out, but the field read above may predate it.
		if ($lairTemplate)
		{
			$sql = 'UPDATE %%PLANETS%% SET
			der_metal	= der_metal + :metal,
			der_crystal	= der_crystal + :crystal
			WHERE id = :planetId;';
			$planetDebris	= $debris;
		}

		$db->update($sql, array(
			':metal'	=> $planetDebris[901],
			':crystal'	=> $planetDebris[902],
			':planetId'	=> $this->_fleet['fleet_end_id']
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

		if ($lairTemplate)
		{
			Lairs::reset($targetPlanet, (int) $this->_fleet['fleet_start_time']);
		}

		require_once 'includes/classes/BattleHall.class.php';
		$sql = 'INSERT INTO %%TOPKB%% SET
		units 		= :units,
		rid			= :reportId,
		time		= :time,
		universe	= :universe,
		result		= :result,
		category	= :category,
		kind		= :kind;';

		$db->insert($sql, array(
			':units'	=> $combatResult['unitLost']['attacker'] + $combatResult['unitLost']['defender'],
			':reportId'	=> $reportID,
			':time'		=> $this->_fleet['fleet_start_time'],
			':universe'	=> $this->_fleet['fleet_universe'],
			':result'	=> $combatResult['won'],
			':category'	=> !empty($lair['lair_tier']) ? BattleHall::lairCategory($sidesBefore) : BattleHall::LISTS['players'],
			':kind'		=> !empty($lair['lair_tier']) ? BattleHall::KIND_LAIR : BattleHall::KIND_PLAYERS
		));

		// rw includes the initial state even on an empty target. Reuse the two statistics writes.
		$groupAttack = $this->_fleet['fleet_group'] != 0 && count($userAttack) > 1 && count($combatResult['rw']) > 1;
		$groupDefense = count($userDefend) > 1 && count($combatResult['rw']) > 1;

		$sql = 'UPDATE %%USERS%% SET
		`'.$attackStatus.'` = `'.$attackStatus.'` + 1,
		ach_attacks = ach_attacks + 1,
		'.($groupAttack ? 'ach_acs_done = 1,' : '').'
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
		'.($groupDefense ? 'ach_stay_ally_done = IF(id = '.(int) $targetUser['id'].', ach_stay_ally_done, 1),' : '').'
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
			pretty_number($this->_fleet['fleet_resource_metal']),
			$LNG['tech'][901],
			pretty_number($this->_fleet['fleet_resource_crystal']),
			$LNG['tech'][902],
			pretty_number($this->_fleet['fleet_resource_deuterium']),
			$LNG['tech'][903]
		);

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 5, $LNG['sys_mess_fleetback'],
			$Message, $this->_fleet['fleet_end_time'], NULL, 1, $this->_fleet['fleet_universe'], MessageKind::BACK);

		$this->RestoreFleet();
	}
}