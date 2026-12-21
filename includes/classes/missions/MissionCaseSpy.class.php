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

class MissionCaseSpy extends MissionFunctions implements Mission
{
	/** Probes that count toward a report: more than this see no more. */
	const MAX_PROBES = 25;

	/** Spy level a missing technology counts as. */
	const MIN_LEVEL = 1;

	/** Extra probes (in SPY_VIEW_FACTOR) each part of a report needs over the fleet's. */
	const VIEW_STEPS = array('fleet' => 0, 'defense' => 1, 'build' => 3, 'tech' => 5);

	/**
	 * What a report shows, from the probes that count and both spy technologies (a missing level counts
	 * as 1). Probes needed: (tech gap)^2 more when the target is ahead (fewer when behind) for the
	 * fleet, then +1 for defenses, +3 for buildings, +5 for technologies.
	 *
	 * @return array{fleet: bool, defense: bool, build: bool, tech: bool}
	 */
	public static function getSpyVisibility($probes, $senderSpyTech, $targetSpyTech)
	{
		$probes			= min($probes, self::MAX_PROBES);
		$senderSpyTech	= max($senderSpyTech, self::MIN_LEVEL);
		$targetSpyTech	= max($targetSpyTech, self::MIN_LEVEL);
		$techDifference	= abs($senderSpyTech - $targetSpyTech);
		$minAmount		= ($senderSpyTech > $targetSpyTech ? -1 : 1) * pow($techDifference * SPY_DIFFENCE_FACTOR, 2);

		$visibility	= array();
		foreach (self::VIEW_STEPS as $part => $step)
		{
			$visibility[$part]	= $probes >= $minAmount + $step * SPY_VIEW_FACTOR;
		}
		return $visibility;
	}

	/**
	 * Fewest probes that show each part of a report (the resources: any probe), null for a part that even
	 * MAX_PROBES do not show.
	 *
	 * @return array{resources: int, fleet: ?int, defense: ?int, build: ?int, tech: ?int}
	 */
	public static function probesNeeded($senderSpyTech, $targetSpyTech)
	{
		$needed	= array('resources' => 1) + array_fill_keys(array_keys(self::VIEW_STEPS), null);
		for ($probes = self::MAX_PROBES; $probes >= 1; $probes--)
		{
			foreach (self::getSpyVisibility($probes, $senderSpyTech, $targetSpyTech) as $part => $seen)
			{
				if ($seen) $needed[$part] = $probes;
			}
		}
		return $needed;
	}

	/**
	 * Espionage level a player spies and hides with: the technology (a missing level counts as 1) plus the
	 * levels given by officers and abilities (SpyPower: Espion, Fantôme).
	 */
	public static function effectiveSpyLevel(array $user, array $factor): int
	{
		return max((int) ($user['spy_tech'] ?? 0), self::MIN_LEVEL) +(int) round($factor['SpyPower'] ?? 0);
	}

	function __construct($Fleet)
	{
		$this->_fleet	= $Fleet;
	}
	
	function TargetEvent()
	{
		global $pricelist, $reslist, $resource;

		$db				= Database::get();

		$sql			= 'SELECT * FROM %%USERS%% WHERE id = :userId;';
		$senderUser		= $db->selectSingle($sql, array(
			':userId'	=> $this->_fleet['fleet_owner']
		));

		$targetUser		= $db->selectSingle($sql, array(
			':userId'	=> $this->_fleet['fleet_target_owner']
		));

		// A spy sees the lair as a fleet reaching it now would find it: its strength and doctrine of the moment.
		$sql	= 'SELECT id, id_owner, universe, galaxy, `system`, planet, lair_tier FROM %%PLANETS%% WHERE id = :planetId;';
		$lair	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));
		// Read before anything here updates the planet: these probes do not count.
		$activity	= PlanetActivity::mode($this->_fleet['fleet_universe']) !== PlanetActivity::GALAXY
			? PlanetActivity::minutesBefore($lair, (int) $this->_fleet['fleet_start_time']) : null;

		if(!empty($lair['lair_tier']))
		{
			// Module switched off during the flight: the probes come back, as attacks do.
			if(!in_array(6, Lairs::missions($this->_fleet['fleet_universe'])))
			{
				$this->setState(FLEET_RETURN);
				$this->SaveFleet();
				return;
			}
			$db->lockPlanet($lair['id']);
			$lairTemplate	= Lairs::reset($lair, (int) $this->_fleet['fleet_start_time']);
		}

		$sql			= 'SELECT * FROM %%PLANETS%% WHERE id = :planetId FOR UPDATE;';
		$targetPlanet	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_end_id']
		));

		$sql				= 'SELECT name FROM %%PLANETS%% WHERE id = :planetId;';
		$senderPlanetName	= $db->selectSingle($sql, array(
			':planetId'	=> $this->_fleet['fleet_start_id']
		), 'name');

		$senderUser['factor']	= getFactors($senderUser, 'basic', $this->_fleet['fleet_start_time']);
		$targetUser['factor']	= getFactors($targetUser, 'basic', $this->_fleet['fleet_start_time']);
		if (!empty($lairTemplate))
		{
			$targetUser['factor']	= Lairs::combatFactor($targetUser['factor'], (float) $lairTemplate['bonus']);
			$targetUser['spy_tech']	= $lairTemplate['spy'];
		}

		$planetUpdater 						= new ResourceUpdate();
		list($targetUser, $targetPlanet)	= $planetUpdater->CalcResource($targetUser, $targetPlanet, true, $this->_fleet['fleet_start_time']);

		foreach(self::stationedFleets($this->_fleet['fleet_end_id'], $this->_fleet['fleet_start_time']) as $fleetRow)
		{
			$fleetData	= FleetFunctions::unserialize($fleetRow['fleet_array']);
			foreach($fleetData as $shipId => $shipAmount)
			{
				$targetPlanet[$resource[$shipId]]	+= $shipAmount;
			}
		}
		
		$fleetAmount	= min($this->_fleet['fleet_amount'], self::MAX_PROBES);

		$senderSpyTech	= self::effectiveSpyLevel($senderUser, $senderUser['factor']);
		$targetSpyTech	= self::effectiveSpyLevel($targetUser, $targetUser['factor']);

		$visibility		= self::getSpyVisibility($fleetAmount, $senderSpyTech, $targetSpyTech);
		$SpyFleet		= $visibility['fleet'];
		$SpyDef			= $visibility['defense'];
		$SpyBuild		= $visibility['build'];
		$SpyTechno		= $visibility['tech'];
			

		$classIDs[900]	= array_merge($reslist['resstype'][1], $reslist['resstype'][2]);
				
		if($SpyFleet) 
		{
			$classIDs[200]	= $reslist['fleet'];
		}
		
		if($SpyDef) 
		{
			$classIDs[400]	= array_merge($reslist['defense'], $reslist['missile']);
		}
		
		if($SpyBuild) 
		{
			$classIDs[0]	= $reslist['build'];
		}
		
		if($SpyTechno) 
		{
			$classIDs[100]	= $reslist['tech'];
		}
		
		$targetChance 	= mt_rand(0, min(($fleetAmount/4) * ($targetSpyTech / $senderSpyTech), 100));
		$spyChance  	= mt_rand(0, 100);
		$spyData		= array();

		foreach($classIDs as $classID => $elementIDs)
		{
			foreach($elementIDs as $elementID)
			{
				if(isset($targetUser[$resource[$elementID]]))
				{
					$spyData[$classID][$elementID]	= $targetUser[$resource[$elementID]];
				}
				else 
				{
					$spyData[$classID][$elementID]	= $targetPlanet[$resource[$elementID]];
				}
			}
		}

		// With the research, the combat bonuses the target has at that moment (officers, classes, achievements...).
		if (isset($spyData[100])) {
			$spyData[SpyReportStore::COMBAT_BONUS] = array();
			foreach (SpyReportStore::COMBAT_FACTORS as $elementID => $factor) {
				$spyData[SpyReportStore::COMBAT_BONUS][$elementID] = round(100 * (float) ($targetUser['factor'][$factor] ?? 0), 2);
			}
			$flyTime = round(100 * (float) ($targetUser['factor']['FlyTime'] ?? 0), 2);
			if ($flyTime != 0) {
				$spyData[SpyReportStore::FLY_TIME] = array($flyTime);
			}
		}

		if ($activity !== null)
		{
			$spyData[SpyReportStore::ACTIVITY]	= array($activity);
		}

		$spyDestroyed	= $targetChance >= $spyChance;

		try {
			SpyReportStore::insert(array(
				'owner_id'			=> $this->_fleet['fleet_owner'],
				'universe'			=> $this->_fleet['fleet_universe'],
				'report_time'		=> $this->_fleet['fleet_start_time'],
				'viewed'			=> 0,
				'galaxy'			=> $targetPlanet['galaxy'],
				'system'			=> $targetPlanet['system'],
				'planet'			=> $targetPlanet['planet'],
				'planet_type'		=> $targetPlanet['planet_type'],
				'planet_id'			=> $targetPlanet['id'],
				'planet_name'		=> $targetPlanet['name'],
				'target_user_id'	=> $targetUser['id'],
				'target_username'	=> $targetUser['username'],
				'target_chance'		=> $targetChance,
				'spy_destroyed'		=> $spyDestroyed ? 1 : 0,
				'payload'			=> $spyData,
				'keep'				=> (int) ($senderUser['spy_reports_keep'] ?? SpyReportStore::KEEP_DEFAULT),
			));
		} catch (\Throwable $e) {
			error_log('[SPY ERROR] insert failed fleet=' . $this->_fleet['fleet_id'] . ' ' . $e->getMessage());
		}
		
		$LNG			= $this->getLanguage($targetUser['lang']);
		$isFromMoon		= $this->_fleet['fleet_start_type'] == 3;
		$targetMessage  = $LNG[$isFromMoon ? 'sys_mess_spy_ennemyfleet_moon' : 'sys_mess_spy_ennemyfleet'] . " " . $senderPlanetName;

		$text	= ' <a href="game.php?page=galaxy&amp;galaxy=%1$s&amp;system=%2$s">[%1$s:%2$s:%3$s]</a> %7$s %8$s <a href="game.php?page=galaxy&amp;galaxy=%4$s&amp;system=%5$s">[%4$s:%5$s:%6$s]</a> %9$s';

		$targetMessage .= sprintf($text,
			$this->_fleet['fleet_start_galaxy'],
			$this->_fleet['fleet_start_system'],
			$this->_fleet['fleet_start_planet'],
			$this->_fleet['fleet_end_galaxy'],
			$this->_fleet['fleet_end_system'],
			$this->_fleet['fleet_end_planet'],
			$LNG[$this->_fleet['fleet_end_type'] == 3 ? 'sys_mess_spy_seen_at_moon' : 'sys_mess_spy_seen_at'],
			$targetPlanet['name'],
			$LNG['sys_mess_spy_seen_at2']
		);


		PlayerUtil::sendMessage($this->_fleet['fleet_target_owner'], 0, $LNG['sys_mess_spy_control'], 0,
			$LNG['sys_mess_spy_activity'], $targetMessage, $this->_fleet['fleet_start_time'], NULL, 1, $this->_fleet['fleet_universe']);

		if ($spyDestroyed)
		{
			$config		= Config::get($this->_fleet['fleet_universe']);
			$whereCol	= $this->_fleet['fleet_end_type'] == 3 ? "id_luna" : "id";
			$fleetAmount	= $this->_fleet['fleet_amount'];
			$sql		= 'UPDATE %%PLANETS%% SET
			der_metal	= der_metal + :metal,
			der_crystal = der_crystal + :crystal
			WHERE '.$whereCol.' = :planetId;';

			$db->update($sql, array(
				':metal'	=> $fleetAmount * $pricelist[210]['cost'][901] * $config->Fleet_Cdr / 100,
				':crystal'	=> $fleetAmount * $pricelist[210]['cost'][902] * $config->Fleet_Cdr / 100,
				':planetId'	=> $this->_fleet['fleet_end_id']
			));

			$this->KillFleet();
			$db->update('UPDATE %%LOG_FLEETS%% SET fleet_state = :fleetState WHERE fleet_id = :fleetId;', array(
				':fleetId'		=> $this->_fleet['fleet_id'],
				':fleetState'	=> FLEET_HOLD,
			));
		}
		else
		{
			$this->setState(FLEET_RETURN);
			$this->SaveFleet();
		}
	}
	
	function EndStayEvent()
	{
		return;
	}
	
	function ReturnEvent()
	{	
		$this->RestoreFleet();
	}
}
