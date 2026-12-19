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

require_once __DIR__.'/ClassAbilities.class.php';
require_once __DIR__.'/Corsairs.class.php';

class FleetFunctions 
{
	// Fleet speed factor sent by the fleet form: 10 = 100 %, 1 = 10 %, 0.5 = 5 %.
	// Choices: 5 %, then 10 % to 100 % in steps of 10 %.
	const MIN_USER_SPEED	= 0.5;
	const MAX_USER_SPEED	= 10.0;

	/** Recyclers, the biggest hold first. */
	const RECYCLERS		= array(219, 209);
	/** Cargo ships, for the transport shortcuts and the plunder of simulated fights. */
	const CARGO_SHIPS	= array(202, 203, 217, 249);

	/** The cargo ships $USER can get: a ship that needs a class ability is left out until that ability is chosen. */
	public static function cargoShips($USER): array
	{
		global $requeriments;
		return array_values(array_filter(self::CARGO_SHIPS, function ($shipId) use ($USER, $requeriments) {
			foreach (array_keys($requeriments[$shipId] ?? array()) as $needed)
			{
				if (ClassAbilities::isAbility($needed) && ClassAbilities::level($USER, $needed) === 0)
				{
					return false;
				}
			}
			return true;
		}));
	}

	public static function GetShipConsumption($Ship, $Player)
	{
		global $pricelist;

		return (($Player['impulse_motor_tech'] >= self::IMPULSE_SWITCH_LEVEL && $Ship == 202) || ($Player['hyperspace_motor_tech'] >= self::HYPERSPACE_SWITCH_LEVEL && $Ship == 211)) ? $pricelist[$Ship]['consumption2'] : $pricelist[$Ship]['consumption'];
	}

	// Drive 4 ships switch from combustion to impulse, drive 5 ships from impulse to hyperspace.
	const IMPULSE_SWITCH_LEVEL		= 5;
	const HYPERSPACE_SWITCH_LEVEL	= 8;
	/** Drive type 6: impulse, then hyperspace from this hyperspace level (Corsair Corvette). */
	const EARLY_HYPERSPACE_SWITCH_LEVEL	= 5;

	/** Drive level at which a ship changes engine, 0 when it never does. */
	public static function EngineSwitchLevel($techSpeed)
	{
		switch((int) $techSpeed) {
			case 4: return self::IMPULSE_SWITCH_LEVEL;
			case 5: return self::HYPERSPACE_SWITCH_LEVEL;
			case 6: return self::EARLY_HYPERSPACE_SWITCH_LEVEL;
			default: return 0;
		}
	}

	private static function OnlyShipByID($Ships, $ShipID)
	{
		return isset($Ships[$ShipID]) && count($Ships) === 1;
	}

	private static function GetUpgradedBaseSpeed($shipData)
	{
		return !empty($shipData['speed2']) ? $shipData['speed2'] : $shipData['speed'];
	}

	private static function GetShipSpeed($Ship, $Player)
	{
		global $pricelist;
		
		$techSpeed	= $pricelist[$Ship]['tech'];
		$baseSpeed	= $pricelist[$Ship]['speed'];
		
		if($techSpeed == 4) {
			if($Player['impulse_motor_tech'] >= self::IMPULSE_SWITCH_LEVEL) {
				$techSpeed = 2;
				$baseSpeed = self::GetUpgradedBaseSpeed($pricelist[$Ship]);
			} else {
				$techSpeed = 1;
			}
		}
		if($techSpeed == 5 || $techSpeed == 6) {
			if($Player['hyperspace_motor_tech'] >= self::EngineSwitchLevel($techSpeed)) {
				$techSpeed = 3;
				$baseSpeed = self::GetUpgradedBaseSpeed($pricelist[$Ship]);
			} else {
				$techSpeed = 2;
			}
		}
			
		switch($techSpeed)
		{
			case 1:
				$speed	= $baseSpeed * (1 + (0.1 * $Player['combustion_tech']));
			break;
			case 2:
				$speed	= $baseSpeed * (1 + (0.2 * $Player['impulse_motor_tech']));
			break;
			case 3:
				$speed	= $baseSpeed * (1 + (0.3 * $Player['hyperspace_motor_tech']));
			break;
			default:
				$speed	= 0;
			break;
		}

		return $speed;
	}
	
	/**
	 * Expeditions in flight at once: square root of the Astrophysics level, plus the Expedition bonus
	 * (Explorateur: +1 at levels 3 and 5). None without Astrophysics.
	 */
	public static function getExpeditionLimit($USER)
	{
		$techLevel = (int) ($USER[$GLOBALS['resource'][124]] ?? 0);
		if ($techLevel < 1) {
			return 0;
		}
		if (isset($USER['factor'])) {
			$factor = $USER['factor'];
		} else {
			$factor = function_exists('getFactors') ? getFactors($USER) : ClassAbilities::addStepBonuses(array(), $USER);
		}

		return floor(sqrt($techLevel)) + (int) round($factor['Expedition'] ?? 0);
	}

	/** Longest expedition hold in hours, from the exploration radar level, up to the admin cap (6 h by default). */
	public static function getExpeditionMaxHoldHours($USER)
	{
		require_once __DIR__.'/ExpeditionRules.class.php';
		require_once __DIR__.'/ExpeditionConfig.class.php';
		return ExpeditionRules::maxHoldHours(
			$USER[$GLOBALS['resource'][140]] ?? 0,
			ExpeditionConfig::load((int) ($USER['universe'] ?? 0))
		);
	}
	
	public static function getDMMissionLimit($USER)
	{
		return Config::get($USER['universe'])->max_dm_missions;
	}
	
	public static function getMissileRange($Level)
	{
		return max(($Level * 5) - 1, 0);
	}
	
	/** Speed choices of the fleet forms, in the order of their slider: 5 %, then 10 % to 100 %. */
	public static function speedChoices(): array
	{
		return array_merge(array(self::MIN_USER_SPEED), range(1.0, self::MAX_USER_SPEED));
	}

	/** Position of the expedition sector of every system: the one after the last planet. */
	public static function expeditionPosition($universe = 0): int
	{
		return (int) Config::get($universe)->max_planets + 1;
	}

	/** Missiles reach the systems of their galaxy within getMissileRange() of the launching one. */
	public static function inMissileRange(array $from, array $to, $impulseLevel): bool
	{
		return $from['galaxy'] == $to['galaxy']
			&& abs($from['system'] - $to['system']) <= self::getMissileRange($impulseLevel);
	}

	/** A hold (mission 5) is for an accepted friend or a member of the same alliance. */
	public static function isHoldPartner($allyId, $hostAllyId, bool $acceptedFriend): bool
	{
		return ((int) $allyId !== 0 && (int) $allyId === (int) $hostAllyId) || $acceptedFriend;
	}

	/** Who may hold at another player's: a Corsair anywhere, the others at a partner's. */
	public static function mayHoldAt(array $user, $hostAllyId, bool $acceptedFriend): bool
	{
		return Corsairs::hasClass($user) || self::isHoldPartner($user['ally_id'], $hostAllyId, $acceptedFriend);
	}

	/** True when the two players are friends and the request was accepted. */
	public static function isAcceptedFriend($userId, $otherId): bool
	{
		$sql = "SELECT COUNT(*) as state FROM %%BUDDY%% b
		LEFT JOIN %%BUDDY_REQUEST%% r ON r.id = b.id
		WHERE r.id IS NULL AND ((b.owner = :otherId AND b.sender = :userId) OR (b.owner = :userId AND b.sender = :otherId));";
		return Database::get()->selectSingle($sql, array(
			':otherId'	=> $otherId,
			':userId'	=> $userId,
		), 'state') > 0;
	}

	public static function CheckUserSpeed($speed)
	{
		if (is_bool($speed) || !is_numeric($speed)) {
			return false;
		}

		$speed = (float) $speed;
		if (!is_finite($speed) || $speed < self::MIN_USER_SPEED || $speed > self::MAX_USER_SPEED) {
			return false;
		}

		// 5 %, or a whole step of 10 %.
		return abs($speed - self::MIN_USER_SPEED) <= 1e-9 || abs($speed - round($speed)) <= 1e-9;
	}

	/**
	 * Snaps a speed already accepted by CheckUserSpeed() to its exact choice.
	 */
	public static function normalizeUserSpeed($speed)
	{
		$speed = (float) $speed;
		return $speed < 1 ? self::MIN_USER_SPEED : (float) round($speed);
	}

	public static function GetTargetDistance($start, $target)
	{
		if ($start[0] != $target[0])
			return abs($start[0] - $target[0]) * 20000;
		
		if ($start[1] != $target[1])
			return abs($start[1] - $target[1]) * 95 + 2700;
		
		if ($start[2] != $target[2])
			return abs($start[2] - $target[2]) * 5 + 1000;

		return 5;
	}

	/** Flight time multiplier of the player's flight time bonuses, capped as building times are. */
	public static function flyTimeMultiplier($USER): float
	{
		require_once __DIR__.'/class.BuildFunctions.php';
		return BuildFunctions::timeMultiplier($USER['factor']['FlyTime'] ?? 0);
	}

	public static function GetMissionDuration($SpeedFactor, $MaxFleetSpeed, $Distance, $GameSpeed, $USER)
	{
		$SpeedFactor	= (3500 / ($SpeedFactor * 0.1));
		$SpeedFactor	*= pow($Distance * 10 / $MaxFleetSpeed, 0.5);
		$SpeedFactor	+= 10;
		$SpeedFactor	/= $GameSpeed;
		
		$SpeedFactor	*= self::flyTimeMultiplier($USER);
		
		return max($SpeedFactor, MIN_FLEET_TIME);
	}
 
	public static function GetMIPDuration($startSystem, $targetSystem)
	{
		$Distance = abs($startSystem - $targetSystem);
		$Duration = max(round((30 + 60 * $Distance) / self::GetGameSpeedFactor()), MIN_FLEET_TIME);
		
		return $Duration;
	}

	public static function GetGameSpeedFactor()
	{
		return Config::get()->fleet_speed / 2500;
	}
	
	public static function GetMaxFleetSlots($USER)
	{
		global $resource;
		return 1 + $USER[$resource[108]] + $USER['factor']['FleetSlots'];
	}

	/** Hold of the ships, with the cargo bonus of the player factors $factor. */
	public static function GetFleetRoom($Fleet, array $factor = array())
	{
		global $pricelist;
		$FleetRoom 				= 0;
		foreach ($Fleet as $ShipID => $amount)
		{
			$FleetRoom		   += $pricelist[$ShipID]['capacity'] * $amount;
		}
		return $FleetRoom * (1 + ($factor['ShipStorage'] ?? 0));
	}

	/** Ships asked for by the fleet form (shipID fields), up to what the planet holds, among those that can fly. */
	public static function fleetFromRequest($USER, $PLANET): array
	{
		global $reslist, $resource;
		$fleet	= array();
		foreach ($reslist['fleet'] as $ShipID)
		{
			$amount	= min((float) ($PLANET[$resource[$ShipID]] ?? 0), max(0, round(HTTP::_GP('ship'.$ShipID, 0.0, 0.0))));
			if ($amount >= 1 && self::GetFleetMaxSpeed($ShipID, $USER) > 0) {
				$fleet[$ShipID]	= $amount;
			}
		}
		return $fleet;
	}

	/**
	 * Flight from $start to $target ([galaxy, system, planet]) at the form speed $speed: distance, duration in
	 * whole seconds as the fleet row stores it, deuterium and the speed of the slowest ship.
	 */
	public static function flightQuote($fleetArray, $USER, array $start, array $target, $speed): array
	{
		$gameSpeed	= self::GetGameSpeedFactor();
		$maxSpeed	= self::GetFleetMaxSpeed($fleetArray, $USER);
		$distance	= self::GetTargetDistance($start, $target);
		$duration	= self::GetMissionDuration($speed, $maxSpeed, $distance, $gameSpeed, $USER);
		return array(
			'distance'		=> $distance,
			'duration'		=> (int) round($duration),
			'consumption'	=> self::GetFleetConsumption($fleetArray, $duration, $distance, $USER, $gameSpeed),
			'speed'			=> $maxSpeed,
		);
	}
	
	public static function GetFleetMaxSpeed ($Fleets, $Player)
	{
		if(empty($Fleets)) {
			return 0;
		}

		$FleetArray = (!is_array($Fleets)) ? array($Fleets => 1) : $Fleets;
		$speedalls 	= array();
		
		foreach ($FleetArray as $Ship => $Count) {
			$speedalls[$Ship] = self::GetShipSpeed($Ship, $Player);
		}
		
		return min($speedalls);
	}

	/** Corsair: deuterium burnt by flights, % less, added to the Ravitailleur (95 % less with both at most). */
	public const CORSAIR_FUEL_REDUCTION = 45;

	public static function hasCorsairFuelBonus($USER)
	{
		return Corsairs::hasClass($USER);
	}

	/** Share of the deuterium a flight burns, in %: 100 without Ravitailleur or Corsair. */
	public static function fuelPercent($USER): int
	{
		return max(0, ClassAbilities::fuelPercent($USER) - (self::hasCorsairFuelBonus($USER) ? self::CORSAIR_FUEL_REDUCTION : 0));
	}

	public static function GetFleetConsumption($FleetArray, $MissionDuration, $MissionDistance, $USER, $GameSpeed)
	{
		$consumption = 0;
		// fuel follows the flight without the time bonuses
		$MissionDuration	/= self::flyTimeMultiplier($USER);
		foreach ($FleetArray as $Ship => $Count)
		{
			$ShipSpeed          = self::GetShipSpeed($Ship, $USER);
			$ShipConsumption    = self::GetShipConsumption($Ship, $USER);
			
			
			$spd                = 35000 / (round($MissionDuration, 0) * $GameSpeed - 10) * sqrt($MissionDistance * 10 / $ShipSpeed);
			$basicConsumption   = $ShipConsumption * $Count;
			$consumption        += $basicConsumption * $MissionDistance / 35000 * (($spd / 10) + 1) * (($spd / 10) + 1);
		}
		$fuel = round($consumption) + 1;
		$percent = self::fuelPercent($USER);
		return $percent >= 100 ? $fuel : ceil($fuel * $percent / 100);
	}

	public static function GetFleetMissions($USER, $MisInfo, $Planet)
	{
		global $resource;
		$Missions	= self::GetAvailableMissions($USER, $MisInfo, $Planet);
		$stayBlock	= array();

		$haltSpeed	= Config::get($USER['universe'])->halt_speed;

		if (in_array(15, $Missions)) {
			// The exploration radar sets the longest expedition hold, 2 h plus 1 h per level up to 6 h and the admin cap (season 20, option R).
			for($i = 1;$i <= self::getExpeditionMaxHoldHours($USER);$i++)
			{
				$stayBlock[$i]	= round($i / $haltSpeed, 2);
			}
		}
		elseif(in_array(5, $Missions)) 
		{
			$stayBlock = array(1 => 1, 2 => 2, 4 => 4, 8 => 8, 12 => 12, 16 => 16, 32 => 32);
		}
		
		return array('MissionSelector' => $Missions, 'StayBlock' => $stayBlock);
	}

	/*
	 *
	 * Unserialize an Fleetstring to an array
	 *
	 * @param string
	 *
	 * @return array
	 *
	 */

	public static function unserialize($fleetAmount)
	{
		$fleetTyps		= explode(';', $fleetAmount);

		$fleetAmount	= array();

		foreach ($fleetTyps as $fleetTyp)
		{
			$temp = explode(',', $fleetTyp);

			if (empty($temp[0])) continue;

			if (!isset($fleetAmount[$temp[0]]))
			{
				$fleetAmount[$temp[0]] = 0;
			}

			$fleetAmount[$temp[0]] += $temp[1];
		}

		return $fleetAmount;
	}

	/** In-flight fleets can arrive in any order. Keep the saved counts and order of all other ships. */
	public static function displayFleet(array $ships): array
	{
		if (isset($ships[280]) && array_key_last($ships) !== 280) {
			$corvettes = $ships[280];
			unset($ships[280]);
			$ships[280] = $corvettes;
		}
		return $ships;
	}

	public static function GetACSDuration($acsId)
	{
		if(empty($acsId))
		{
			return 0;
		}

		$sql			= 'SELECT ankunft FROM %%AKS%% WHERE id = :acsId;';
		$acsEndTime 	= Database::get()->selectSingle($sql, array(
			':acsId'	=> $acsId
		), 'ankunft');
		
		return empty($acsEndTime) ? $acsEndTime - TIMESTAMP : 0;
	}
	
	public static function setACSTime($timeDifference, $acsId)
	{
		if(empty($acsId))
		{
			throw new InvalidArgumentException('Missing acsId on '.__CLASS__.'::'.__METHOD__);
		}

		$db		= Database::get();

		$sql	= 'UPDATE %%AKS%% SET ankunft = ankunft + :time WHERE id = :acsId;';
		$db->update($sql, array(
			':time'		=> $timeDifference,
			':acsId'	=> $acsId,
		));

		$sql	= 'UPDATE %%FLEETS%% f
		JOIN %%FLEETS_EVENT%% e ON e.fleetID = f.fleet_id
		LEFT JOIN %%LOG_FLEETS%% l ON l.fleet_id = f.fleet_id SET
		f.fleet_start_time = f.fleet_start_time + :time,
		f.fleet_end_stay   = f.fleet_end_stay + :time,
		f.fleet_end_time   = f.fleet_end_time + :time,
		l.fleet_start_time = l.fleet_start_time + :time,
		l.fleet_end_stay   = l.fleet_end_stay + :time,
		l.fleet_end_time   = l.fleet_end_time + :time,
		e.time             = e.time + :time
		WHERE f.fleet_group = :acsId;';

		$db->update($sql, array(
			':time'		=> $timeDifference,
			':acsId'	=> $acsId,
		));

        return true;
	}

	/** Serialize sends from different planets until the request commits. */
	public static function lockDispatch($userId)
	{
		Database::get()->selectSingle('SELECT id FROM %%USERS%% WHERE id = :id FOR UPDATE;', [':id' => $userId]);
	}

	public static function GetCurrentFleets($userId, $fleetMission = 10, $thisMission = false)
	{
		if($thisMission)
		{
			$sql = 'SELECT COUNT(*) as state
			FROM %%FLEETS%%
			WHERE fleet_owner = :userId
			AND fleet_mission = :fleetMission;';
		}
		else
		{
			$sql = 'SELECT COUNT(*) as state
			FROM %%FLEETS%%
			WHERE fleet_owner = :userId
			AND fleet_mission != :fleetMission;';
		}

		$ActualFleets = Database::get()->selectSingle($sql, array(
			':userId'		=> $userId,
			':fleetMission'	=> $fleetMission,
		));
		return $ActualFleets['state'];
	}	
	
	public static function SendFleetBack($USER, $FleetID)
	{
		$db				= Database::get();

		$sql			= 'SELECT start_time, fleet_start_time, fleet_mission, fleet_group, fleet_owner, fleet_mess FROM %%FLEETS%% WHERE fleet_id = :fleetId FOR UPDATE;';
		$fleetResult	= $db->selectSingle($sql, array(
			':fleetId'	=> $FleetID,
		));
		if(empty($fleetResult['start_time'])) { $fleetResult['start_time'] = 0; }
		if(empty($fleetResult['fleet_start_time'])) { $fleetResult['fleet_start_time'] = 0; }
		if(empty($fleetResult['fleet_mission'])) { $fleetResult['fleet_mission'] = 0; }
		if(empty($fleetResult['fleet_group'])) { $fleetResult['fleet_group'] = 0; }
		if(empty($fleetResult['fleet_owner'])) { $fleetResult['fleet_owner'] = 0; }
		if(empty($fleetResult['fleet_mess'])) { $fleetResult['fleet_mess'] = 0; }
		
		if ($fleetResult['fleet_owner'] != $USER['id'] || $fleetResult['fleet_mess'] == 1)
		{
			return false;
		}

		// A step of this fleet is already due and not played yet (arrival, an hour of its hold): a recall now
		// would dodge it. The next page view plays it.
		$dueTime	= $db->selectSingle('SELECT `time` FROM %%FLEETS_EVENT%% WHERE fleetID = :fleetId;', array(
			':fleetId'	=> $FleetID,
		), 'time');
		if (!empty($dueTime) && $dueTime <= (defined('TIMESTAMP') ? TIMESTAMP : time()))
		{
			return false;
		}

		$sqlWhere	= 'fleet_id';

		if($fleetResult['fleet_mission'] == 1 && $fleetResult['fleet_group'] != 0)
		{
			$sql		= 'SELECT COUNT(*) as state FROM %%USERS_ACS%% WHERE acsID = :acsId;';
			$isInGroup	= $db->selectSingle($sql, array(
				':acsId'	=> $fleetResult['fleet_group'],
			), 'state');

			if($isInGroup)
			{
				$sql = 'DELETE %%AKS%%, %%USERS_ACS%%
				FROM %%AKS%%
				LEFT JOIN %%USERS_ACS%% ON acsID = %%AKS%%.id
				WHERE %%AKS%%.id = :acsId;';

				$db->delete($sql, array(
					':acsId'	=> $fleetResult['fleet_group']
			  	));
				
				$FleetID	= $fleetResult['fleet_group'];
				$sqlWhere	= 'fleet_group';
			}
		}
		
		// An expedition called back during its hold still gets its report and counts on the Expéditions page.
		if ((int) $fleetResult['fleet_mission'] === 15 && $fleetResult['fleet_mess'] == FLEET_HOLD) {
			require_once 'includes/classes/class.MissionFunctions.php';
			require_once 'includes/classes/missions/Mission.interface.php';
			require_once 'includes/classes/missions/MissionCaseExpedition.class.php';
			MissionCaseExpedition::recordRecall($db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_id = :fleetId;', array(
				':fleetId'	=> $FleetID,
			)));
		}

		if (in_array((int) $fleetResult['fleet_mission'], array(5, 15), true) && $fleetResult['fleet_mess'] == FLEET_HOLD) {
			$fleetEndTime	= ($fleetResult['fleet_start_time'] - $fleetResult['start_time']) + TIMESTAMP;
		} else {
			$fleetEndTime	= (TIMESTAMP - $fleetResult['start_time']) + TIMESTAMP;
		}
		// In a recalled group, each fleet flies back as long as it has flown
		$returnTimeQuery	= $sqlWhere == 'fleet_group' ? '(:endTime - start_time)' : ':endTime';
		$returnTime			= $sqlWhere == 'fleet_group' ? 2 * TIMESTAMP : $fleetEndTime;
		
		$sql	= 'UPDATE %%FLEETS%%, %%FLEETS_EVENT%% SET
		fleet_group			= :fleetGroup,
		fleet_end_stay		= :endStayTime,
		fleet_end_time		= '.$returnTimeQuery.',
		fleet_expedition_state = IF(fleet_mission = 15, NULL, fleet_expedition_state),
		fleet_mess			= :fleetState,
		hasCanceled			= :hasCanceled,
		time				= '.$returnTimeQuery.'
		WHERE '.$sqlWhere.' = :id AND fleet_id = fleetID;';

		$db->update($sql, array(
			':id'			=> $FleetID,
			':endStayTime'	=> TIMESTAMP,
			':endTime'		=> $returnTime,
			':fleetGroup'	=> 0,
			':hasCanceled'	=> 1,
			':fleetState'	=> FLEET_RETURN
		));

		$sql	= 'UPDATE %%LOG_FLEETS%% SET
		fleet_end_stay	= :endStayTime,
		fleet_end_time	= '.$returnTimeQuery.',
		fleet_mess		= :fleetState,
		fleet_state		= 2,
		hasCanceled			= :hasCanceled
		WHERE '.$sqlWhere.' = :id;';

		$db->update($sql, array(
			':id'			=> $FleetID,
			':endStayTime'	=> TIMESTAMP,
			':endTime'		=> $returnTime,
			':fleetState'	=> FLEET_RETURN,
			':hasCanceled'	=> 1
		));

		return true;
	}
	
	public static function GetFleetShipInfo($FleetArray, $Player)
	{
		$FleetInfo	= array();
		foreach ($FleetArray as $ShipID => $Amount) {
			$FleetInfo[$ShipID]	= array('consumption' => self::GetShipConsumption($ShipID, $Player), 'speed' => self::GetFleetMaxSpeed($ShipID, $Player), 'amount' => floatToString($Amount));
		}
		return $FleetInfo;
	}
	
	public static function GotoFleetPage($Code = 0)
	{	
		global $LNG;
		if(Config::get()->debug == 1)
		{
			$temp = debug_backtrace();
			echo str_replace($_SERVER["DOCUMENT_ROOT"],'.',$temp[0]['file'])." on ".$temp[0]['line']. " | Code: ".$Code." | Error: ".(isset($LNG['fl_send_error'][$Code]) ? $LNG['fl_send_error'][$Code] : '');
			exit;
		}
		
		HTTP::redirectTo('game.php?page=fleetTable&code='.$Code);
	}
	
	public static function GetAvailableMissions($USER, $MissionInfo, $GetInfoPlanet)
	{	
		$YourPlanet				= (!empty($GetInfoPlanet['id_owner']) && $GetInfoPlanet['id_owner'] == $USER['id']) ? true : false;
		$UsedPlanet				= (!empty($GetInfoPlanet['id_owner'])) ? true : false;
		$availableMissions		= array();
		
		if ($MissionInfo['planet'] == self::expeditionPosition($USER['universe']) && isModuleAvailable(MODULE_MISSION_EXPEDITION))
			$availableMissions[]	= 15;	
		elseif ($MissionInfo['planettype'] == 2) {
			if (array_intersect_key($MissionInfo['Ship'], array_flip(self::RECYCLERS)) && isModuleAvailable(MODULE_MISSION_RECYCLE))
				$availableMissions[]	= 8;
		} else {
			if (!$UsedPlanet) {
				if (isset($MissionInfo['Ship'][208]) && $MissionInfo['planettype'] == 1 && isModuleAvailable(MODULE_MISSION_COLONY))
					$availableMissions[]	= 7;
			} else {
				if(isModuleAvailable(MODULE_MISSION_TRANSPORT))
					$availableMissions[]	= 3;
					
				if (!$YourPlanet && self::OnlyShipByID($MissionInfo['Ship'], 210) && isModuleAvailable(MODULE_MISSION_SPY))
					$availableMissions[]	= 6;

				if (!$YourPlanet) {
					if(isModuleAvailable(MODULE_MISSION_ATTACK))
						$availableMissions[]	= 1;
					if (isModuleAvailable(MODULE_MISSION_HOLD) && (!empty($GetInfoPlanet['ally_deposit']) || $USER['authlevel'] == AUTH_ADM
						// No moon can have a Dépôt de Faction: a Corsair holds there without one.
						|| ($MissionInfo['planettype'] == 3 && Corsairs::hasClass($USER))))
						$availableMissions[]	= 5;}
						
				if(isModuleAvailable(MODULE_MISSION_STATION)) {
					$sql = 'SELECT * FROM %%USERS%% WHERE id = :userId;';

					$senderData	= Database::get()->selectSingle($sql, array(
						':userId'	=> $USER['id']
					));
					// A Corsair may hand only Corsair Corvettes to another player.
					$corsairSale	= $senderData['class_corsair'] == 1 && Corsairs::enabled($USER['universe'])
						&& self::OnlyShipByID($MissionInfo['Ship'], 280);
					if($senderData['class_merchant'] == 1 || $YourPlanet || $corsairSale) {
						$availableMissions[]	= 4;
						}
					}
					
				if (!empty($MissionInfo['IsAKS']) && !$YourPlanet && isModuleAvailable(MODULE_MISSION_ATTACK) && isModuleAvailable(MODULE_MISSION_ACS))
					$availableMissions[]	= 2;
// je rajoute le quatsansdisse dans la formule pour lui donner le bouton radio de la mission detruire les lunes
				if (!$YourPlanet && $MissionInfo['planettype'] == 3 && self::canDestroyMoon($MissionInfo['Ship']))
					$availableMissions[]	= 9;

			}
		}
		
		$only	= Lairs::targetMissions($GetInfoPlanet, $USER['universe']);
		if ($only !== null && $MissionInfo['planettype'] != 2) {
			$availableMissions	= array_values(array_intersect($availableMissions, $only));
			// Every lair has a Dépôt de Faction: the hold is offered only to those who may use it.
			if (in_array(5, $availableMissions)
				&& !self::mayHoldAt($USER, 0, self::isAcceptedFriend($USER['id'], $GetInfoPlanet['id_owner']))) {
				$availableMissions	= array_values(array_diff($availableMissions, array(5)));
			}
		}

		return $availableMissions;
	}
	
	/** Moon destruction (mission 9): moon destroyers (214) or QuatSansDisse (233) in the fleet, module on. */
	public static function canDestroyMoon(array $ships): bool
	{
		return (!empty($ships[214]) || !empty($ships[233])) && isModuleAvailable(MODULE_MISSION_DESTROY);
	}

	public static function CheckBash($Target, $targetPlanet = null)
	{
		global $USER;

		if(!BASH_ON)
		{
			return false;
		}

		// All lairs share one account: the lair quotas govern raids on them, never the bash rule.
		if(!empty($targetPlanet['lair_tier']) || self::IsLairAccount($Target))
		{
			return false;
		}
		// The staff may free the Corsair from the bash rule (corsair_bash, Corsair admin page).
		if(Corsairs::hasClass($USER) && !Config::get($USER['universe'])->corsair_bash)
		{
			return false;
		}
		$Count = 0;
		$sql	= 'SELECT * FROM %%USERS%%
		WHERE id = :id;';
		$attacker	= Database::get()->selectSingle($sql, array(
			':id'	=> $USER['id'],
		));
		$defender	= Database::get()->selectSingle($sql, array(
			':id'	=> $Target,
		));
		$sql = 'SELECT COUNT(*) as state
		FROM %%DIPLO%%
		WHERE owner_1 = :firstally
		AND owner_2 = :secondally
		AND level = :war
		AND accept = :accept;';
		$optionone	= Database::get()->selectSingle($sql, array(
			':firstally'		=> $attacker['ally_id'],
			':secondally'		=> $defender['ally_id'],
			':war'		=> 5,
			':accept'	=> 1,
		), 'state');
		$optiontwo	= Database::get()->selectSingle($sql, array(
			':firstally'		=> $defender['ally_id'],
			':secondally'		=> $attacker['ally_id'],
			':war'		=> 5,
			':accept'	=> 1,
		), 'state');
		if($optionone != 0)
		{
			return false;
		}
		if($optiontwo != 0)
		{
			return false;
		}
		$sql	= 'SELECT COUNT(DISTINCT IF(fleet_group > 0, fleet_group, fleet_id)) as state
		FROM %%LOG_FLEETS%%
		WHERE fleet_owner = :fleetOwner
		AND fleet_target_owner = :fleetEndOwner
		AND fleet_state != :fleetState
        AND hasCanceled = :canceled
		AND fleet_start_time > :fleetStartTime
		AND fleet_mission IN (1,2,9);';

		$Count	= Database::get()->selectSingle($sql, array(
			':fleetOwner'		=> $USER['id'],
			':fleetEndOwner'		=> $Target,
			':fleetState'		=> 200,
			':canceled'		=> 0,
			':fleetStartTime'	=> (TIMESTAMP - BASH_TIME),
		), 'state');
		if($Count >= BASH_COUNT)
		{
			return true;
		}
	  	return false;
	}

	public static function IsLairAccount($userId)
	{
		$sql	= 'SELECT COUNT(*) AS n FROM %%LAIR_TEMPLATES%% WHERE owner_id = :userId;';
		return !empty($userId) && Database::get()->selectSingle($sql, array(
			':userId'	=> $userId,
		), 'n') > 0;
	}

	// Refusal key for an attack on a lair, or false. In 24 rolling hours a player attacks at most daily_attacks
	// lairs and each lair lair_attacks times (lair template, 0 = no limit).
	public static function CheckLairQuota($targetPlanet, $fleetMission, $fleetGroup)
	{
		global $USER;

		if(empty($targetPlanet['lair_tier']) || ($fleetMission != 1 && $fleetMission != 2))
		{
			return false;
		}

		self::lockDispatch($USER['id']);

		return self::LairRefusal($targetPlanet, $fleetMission, $fleetGroup, self::LairAttacks($targetPlanet, $fleetGroup));
	}

	// Lair attacks of the player in the last 24 hours, counted from the send: 'total' over all lairs,
	// 'here' on this lair, 'inGroup' in the ACS $fleetGroup on this lair. Recalled fleets do not count.
	public static function LairAttacks($targetPlanet, $fleetGroup)
	{
		global $USER;

		// Every participant of an ACS counts it once, and a group id never merges with a fleet id of the same
		// value. Fleets sent in one group to another lair count as one more attack.
		$sql	= 'SELECT COUNT(DISTINCT fleet.fleet_group > 0, IF(fleet.fleet_group > 0, fleet.fleet_group, fleet.fleet_id),
			IF(fleet.fleet_group > 0, fleet.fleet_end_id, 0)) as total,
		COUNT(DISTINCT IF(fleet.fleet_end_id = :targetId, IF(fleet.fleet_group > 0, -CAST(fleet.fleet_group AS SIGNED), fleet.fleet_id), NULL)) as here,
		COALESCE(SUM(fleet.fleet_end_id = :groupTargetId AND fleet.fleet_group = :fleetGroup), 0) as inGroup
		FROM %%LOG_FLEETS%% fleet
		INNER JOIN %%PLANETS%% planet ON planet.id = fleet.fleet_end_id
		WHERE fleet.fleet_owner = :fleetOwner
		AND fleet.fleet_mission IN (1,2)
		AND fleet.hasCanceled = :canceled
		AND fleet.fleet_state != :fleetState
		AND fleet.fleet_start_time > :fleetStartTime
		AND planet.lair_tier > 0;';

		return Database::get()->selectSingle($sql, array(
			':targetId'			=> $targetPlanet['id'],
			':groupTargetId'	=> $targetPlanet['id'],
			':fleetGroup'		=> $fleetGroup,
			':fleetOwner'		=> $USER['id'],
			':canceled'			=> 0,
			':fleetState'		=> 200,
			':fleetStartTime'	=> TIMESTAMP - 86400,
		));
	}

	private static function LairRefusal($targetPlanet, $fleetMission, $fleetGroup, $quota)
	{
		// More fleets in an ACS the player already has on this lair are free.
		if($fleetMission == 2 && !empty($fleetGroup) && $quota['inGroup'] > 0)
		{
			return false;
		}

		$limits	= self::LairLimits($targetPlanet);
		if($limits['lair'] > 0 && $quota['here'] >= $limits['lair'])
		{
			return 'fl_lair_attacked';
		}

		if($limits['daily'] > 0 && $quota['total'] >= $limits['daily'])
		{
			return 'fl_lair_limit';
		}

		return false;
	}

	// Attack limits of a lair's template: 'daily' on all lairs, 'lair' on this one, 0 = no limit.
	private static function LairLimits($targetPlanet)
	{
		$template	= Lairs::template($targetPlanet['lair_tier']);
		return array('daily' => (int) ($template['daily_attacks'] ?? 0), 'lair' => (int) ($template['lair_attacks'] ?? 0));
	}

	// Text of a refusal key of CheckLairQuota.
	public static function LairQuotaMessage($key, $targetPlanet)
	{
		global $LNG;

		$limits	= self::LairLimits($targetPlanet);
		return sprintf($LNG[$key], $key === 'fl_lair_limit' ? $limits['daily'] : $limits['lair']);
	}

	// What fleet step 2 shows for a lair: attacks left, and why an attack would be refused, if it would.
	public static function LairNotice($targetPlanet, $fleetGroup)
	{
		global $LNG, $USER;

		if(empty($targetPlanet['lair_tier']) || !Corsairs::enabled($USER['universe']))
		{
			return null;
		}

		$quota		= self::LairAttacks($targetPlanet, $fleetGroup);
		$refusal	= self::LairRefusal($targetPlanet, empty($fleetGroup) ? 1 : 2, $fleetGroup, $quota);

		$limits		= self::LairLimits($targetPlanet);
		$parts		= array();
		if($limits['daily'] > 0)
		{
			$parts[]	= sprintf($LNG['fl_lair_left_daily'], max(0, $limits['daily'] - $quota['total']), $limits['daily']);
		}
		if($limits['lair'] > 0)
		{
			$parts[]	= sprintf($LNG['fl_lair_left_each'], $limits['lair']);
		}

		return array(
			'left'		=> $parts ? sprintf($LNG['fl_lair_left'], implode(', ', $parts)) : '',
			'warning'	=> Lairs::leaving((int) $targetPlanet['id'], TIMESTAMP) ? $LNG['fl_lair_leaving']
				: ($refusal === false ? '' : self::LairQuotaMessage($refusal, $targetPlanet)),
		);
	}
	
	public static function sendFleet($fleetArray, $fleetMission, $fleetStartOwner, $fleetStartPlanetID,
		$fleetStartPlanetGalaxy, $fleetStartPlanetSystem, $fleetStartPlanetPlanet, $fleetStartPlanetType,
		$fleetTargetOwner, $fleetTargetPlanetID, $fleetTargetPlanetGalaxy, $fleetTargetPlanetSystem,
		$fleetTargetPlanetPlanet, $fleetTargetPlanetType, $fleetResource, $fleetStartTime, $fleetStayTime,
		$fleetEndTime, $fleetGroup = 0, $missileTarget = 0)
	{
		global $resource;
		$fleetShipCount	= array_sum($fleetArray);
		$fleetData		= array();
	    $fleetTemps		= ($fleetStayTime - $fleetStartTime)/2;
		$db				= Database::get();
		if($fleetMission == 15)
		{
		  if(array_key_exists ( 232 , $fleetArray ) == 'True')
		  {
			$fleetStayTime = $fleetStayTime - $fleetTemps;
			$fleetEndTime = $fleetEndTime - $fleetTemps;
			  
		  }
		}
		$params			= array(':planetId'	=> $fleetStartPlanetID);

		$planetQuery	=  [];
		foreach($fleetArray as $ShipID => $ShipCount) {
			$fleetData[]	= $ShipID.','.floatToString($ShipCount);
			$planetQuery[]	= $resource[$ShipID]." = ".$resource[$ShipID]." - :".$resource[$ShipID];

			$params[':'.$resource[$ShipID]]	= floatToString($ShipCount);
		}

		$sql	= 'UPDATE %%PLANETS%% SET '.implode(', ', $planetQuery).' WHERE id = :planetId;';

		$db->update($sql, $params);

		// The fleet takes its id from the fleet log, which keeps every fleet of the season: the fleets
		// table empties as fleets come home, and MySQL 5.7 resets its counter to the highest id still
		// flying when the server restarts, which handed out ids the log already had.
		// One row in the fleet log, then the same row in the flying fleets, under the log's id.
		$row	= array(
			'fleet_owner'				=> $fleetStartOwner,
			'fleet_target_owner'		=> $fleetTargetOwner,
			'fleet_mission'				=> $fleetMission,
			'fleet_amount'				=> $fleetShipCount,
			'fleet_array'				=> implode(';', $fleetData),
			'fleet_universe'			=> Universe::current(),
			'fleet_start_time'			=> $fleetStartTime,
			'fleet_end_stay'			=> $fleetStayTime,
			'fleet_end_time'			=> $fleetEndTime,
			'fleet_start_id'			=> $fleetStartPlanetID,
			'fleet_start_galaxy'		=> $fleetStartPlanetGalaxy,
			'fleet_start_system'		=> $fleetStartPlanetSystem,
			'fleet_start_planet'		=> $fleetStartPlanetPlanet,
			'fleet_start_type'			=> $fleetStartPlanetType,
			'fleet_end_id'				=> $fleetTargetPlanetID,
			'fleet_end_galaxy'			=> $fleetTargetPlanetGalaxy,
			'fleet_end_system'			=> $fleetTargetPlanetSystem,
			'fleet_end_planet'			=> $fleetTargetPlanetPlanet,
			'fleet_end_type'			=> $fleetTargetPlanetType,
			'fleet_resource_metal'		=> $fleetResource[901],
			'fleet_resource_crystal'	=> $fleetResource[902],
			'fleet_resource_deuterium'	=> $fleetResource[903],
			'fleet_group'				=> $fleetGroup,
			'fleet_target_obj'			=> $missileTarget,
			'start_time'				=> TIMESTAMP,
		);
		$insert	= static function ($table, array $row) use ($db) {
			$set	= array();
			$params	= array();
			foreach ($row as $column => $value) {
				$set[]				= $column.' = :'.$column;
				$params[':'.$column]	= $value;
			}
			$db->insert('INSERT INTO '.$table.' SET '.implode(', ', $set).';', $params);
		};

		$insert('%%LOG_FLEETS%%', $row);
		$fleetId	= $db->lastInsertId();
		$insert('%%FLEETS%%', array('fleet_id' => $fleetId) + $row);

		$sql	= 'INSERT INTO %%FLEETS_EVENT%% SET fleetID	= :fleetId, `time` = :endTime;';
		$db->insert($sql, array(
			':fleetId'	=> $fleetId,
			':endTime'	=> $fleetStartTime
		));

		if (class_exists('PlayerTelemetry', false)) {
			PlayerTelemetry::action('fleet.send', $fleetStartPlanetID, (int) $fleetTargetOwner, $fleetId, $fleetMission);
		}
	}
}
