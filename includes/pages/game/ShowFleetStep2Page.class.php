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

class ShowFleetStep2Page extends AbstractGamePage
{
	public static $requireModule = MODULE_FLEET_TABLE;

	function __construct()
	{
		parent::__construct();
	}

	/** @return array{0:int,1:int}|null */
	public static function positionFieldRange(int $position, float $planetFactor = 1.0): ?array
	{
		static $planetFields;
		if ($planetFields === null) {
			require __DIR__.'/../../PlanetData.php';
		}
		if (!isset($planetFields[$position])) {
			return null;
		}
		$base = $planetFields[$position];
		return array(
			(int) floor($base[0] * $planetFactor),
			(int) floor($base[1] * $planetFactor),
		);
	}

	/**
	 * Build colonization helper info (position S20 bonus, field range, current/max planets).
	 * Never blocks sending so players can pre-shot before Astrophysics finishes.
	 */
	public static function buildColonizeInfo(array $user, int $targetPlanetPosition, ?int $currentPlanets = null, ?int $maxPlanets = null, ?float $planetFactor = null): array
	{
		if ($currentPlanets === null) {
			$currentPlanets = 0;
			foreach (($user['PLANETS'] ?? array()) as $pRow) {
				if ((int) ($pRow['planet_type'] ?? 0) === 1) {
					$currentPlanets++;
				}
			}
		}
		if ($maxPlanets === null) {
			$maxPlanets = PlayerUtil::maxPlanetCount($user);
		}
		if ($planetFactor === null) {
			if (class_exists('Config', false) && isset($user['universe'])) {
				$planetFactor = (float) Config::get($user['universe'])->planet_factor;
			} else {
				$planetFactor = 1.0;
			}
		}
		$extraFields = class_exists('ClassAbilities', false)
			? (int) ClassAbilities::extraFields($user, array('planet_type' => 1), 0)
			: 0;
		list($bMet, $bCry, $bDeut) = ResourceUpdate::getPositionBonus($targetPlanetPosition);
		$fields = self::positionFieldRange($targetPlanetPosition, $planetFactor);
		global $resource;
		$astro = isset($user['universe']) ? PlayerUtil::requiredAstrophysics($targetPlanetPosition, (int) $user['universe']) : 0;

		return array(
			'position'		=> $targetPlanetPosition,
			'metalPct'		=> (int) round($bMet * 100),
			'crystalPct'	=> (int) round($bCry * 100),
			'deutPct'		=> (int) round($bDeut * 100),
			'minFields'		=> $fields ? $fields[0] + $extraFields : 0,
			'maxFields'		=> $fields ? $fields[1] + $extraFields : 0,
			'current'		=> $currentPlanets,
			'max'			=> $maxPlanets,
			'atLimit'		=> $currentPlanets >= $maxPlanets,
			'astro'			=> $astro,
			'astroMissing'	=> $astro > (int) ($user[$resource[124] ?? ''] ?? 0),
		);
	}

	public function show()
	{
		global $USER, $PLANET, $LNG, $pricelist, $reslist, $resource;

		$this->tplObj->loadscript('flotten.js');

		$targetGalaxy  				= HTTP::_GP('galaxy', 0);
		$targetSystem   			= HTTP::_GP('system', 0);
		$targetPlanet   			= HTTP::_GP('planet', 0);
		$targetType 				= HTTP::_GP('type', 0);
		$targetMission 				= HTTP::_GP('target_mission', 0);
		$fleetSpeed  				= HTTP::_GP('speed', 0.0);
		$fleetGroup 				= HTTP::_GP('fleet_group', 0);
		$token						= HTTP::_GP('token', '');

		// Direct launch from a Page 1 fleet preset: validate & cap ships to planet stock, then reuse standard Step 2 checks.
		if ($token === '' && !empty($_POST['quick_preset'])) {
			$Fleet		= FleetFunctions::fleetFromRequest($USER, $PLANET);

			if ($targetMission == 1) {
				foreach ($_POST as $key => $qty) {
					if (preg_match('/^ship([0-9]+)$/D', $key, $match) && (!is_numeric($qty) || (float) $qty != ($Fleet[$match[1]] ?? 0))) {
						$this->printMessage('Flotte indisponible sur cet astre. Vérifiez les quantités.', [['label' => $LNG['lm_fleet'], 'url' => 'game.php?page=fleetTable']]);
					}
				}
			}

			if (empty($Fleet)) {
				FleetFunctions::GotoFleetPage();
			}

			$token = getRandomString();
			$_SESSION['fleet'][$token] = array(
				'time'		=> TIMESTAMP,
				'fleet'		=> $Fleet,
				'fleetRoom'	=> FleetFunctions::GetFleetRoom($Fleet, $USER['factor']),
			);
		}

		if (!isset($_SESSION['fleet'][$token]))
		{
			FleetFunctions::GotoFleetPage();
		}

		$fleetArray    				= $_SESSION['fleet'][$token]['fleet'];

		$db = Database::get();
		$sql = "SELECT id, name, id_owner, ally_deposit, der_metal, der_crystal, lair_tier, abandoned_until FROM %%PLANETS%% WHERE universe = :universe AND galaxy = :targetGalaxy AND `system` = :targetSystem AND planet = :targetPlanet AND planet_type = :targetType;";
		$targetPlanetData = $db->selectSingle($sql, array(
			':universe' => Universe::current(),
			':targetGalaxy' => $targetGalaxy,
			':targetSystem' => $targetSystem,
			':targetPlanet' => $targetPlanet,
			':targetType' => ($targetType == 3 ? 3 : 1),
		));

		$MisInfo		     		= array();
		$MisInfo['galaxy']     		= $targetGalaxy;
		$MisInfo['system'] 	  		= $targetSystem;
		$MisInfo['planet'] 	  		= $targetPlanet;
		$MisInfo['planettype'] 		= $targetType;
		$MisInfo['IsAKS']			= $fleetGroup;
		$MisInfo['Ship'] 			= $fleetArray;

		$MissionOutput	 			= FleetFunctions::GetFleetMissions($USER, $MisInfo, $targetPlanetData);

		if(empty($MissionOutput['MissionSelector']))
		{
			$this->printMessage($LNG['fl_empty_target'], array(array(
				'label'	=> $LNG['sys_back'],
				'url'	=> 'game.php?page=fleetTable'
			)));
		}

		// Check the speed before using it: 0 or garbage would divide by zero in GetMissionDuration().
		if(!FleetFunctions::CheckUserSpeed($fleetSpeed))
		{
			FleetFunctions::GotoFleetPage(0);
		}
		$fleetSpeed					= FleetFunctions::normalizeUserSpeed($fleetSpeed);

		$quote						= FleetFunctions::flightQuote($fleetArray, $USER, array($PLANET['galaxy'], $PLANET['system'], $PLANET['planet']),
			array($targetGalaxy, $targetSystem, $targetPlanet), $fleetSpeed);
		$MaxFleetSpeed 				= $quote['speed'];
		$distance      				= $quote['distance'];
		$duration      				= $quote['duration'];
		$consumption				= $quote['consumption'];

		if($consumption > $PLANET['deuterium'])
		{
			$this->printMessage($LNG['fl_not_enough_deuterium'], array(array(
				'label'	=> $LNG['sys_back'],
				'url'	=> 'game.php?page=fleetTable'
			)));
		}

		$_SESSION['fleet'][$token]['speed']			= $MaxFleetSpeed;
		$_SESSION['fleet'][$token]['distance']		= $distance;
		$_SESSION['fleet'][$token]['targetGalaxy']	= $targetGalaxy;
		$_SESSION['fleet'][$token]['targetSystem']	= $targetSystem;
		$_SESSION['fleet'][$token]['targetPlanet']	= $targetPlanet;
		$_SESSION['fleet'][$token]['targetType']	= $targetType;
		$_SESSION['fleet'][$token]['fleetGroup']	= $fleetGroup;
		$_SESSION['fleet'][$token]['fleetSpeed']	= $fleetSpeed;

		$acs = null;
		if ($fleetGroup) {
			$acs = $db->selectSingle('SELECT a.name, a.ankunft FROM %%AKS%% a
				INNER JOIN %%USERS_ACS%% u ON u.acsID = a.id
				WHERE a.id = :id AND u.userID = :user AND a.target = :target AND a.ankunft > :now
				AND :limit > (SELECT COUNT(*) FROM %%FLEETS%% WHERE fleet_group = a.id)', array(
				':id' => $fleetGroup, ':user' => $USER['id'], ':target' => $targetPlanetData['id'] ?? 0,
				':now' => TIMESTAMP, ':limit' => Config::get()->max_fleets_per_acs,
			));
			if (!$acs || !in_array(2, $MissionOutput['MissionSelector'])) {
				$this->printMessage($LNG['fl_acs_unavailable'] ?? $LNG['fl_invalid_mission'], array(array(
					'label' => $LNG['sys_back'], 'url' => 'game.php?page=fleetTable'
				)));
				return;
			}
			$acs['remaining'] = $acs['ankunft'] - TIMESTAMP;
			$targetMission = 2;
		}

		if (!in_array($targetMission, $MissionOutput['MissionSelector'])) {
			$targetMission = $MissionOutput['MissionSelector'][0];
		}

		// Hold left for the cargo, as fleet step 3 counts it.
		$fleetData	= array(
			'storage'			=> floatToString($_SESSION['fleet'][$token]['fleetRoom'] - $consumption),
			'consumption'		=> floatToString($consumption),
			'duration'			=> $duration,
		);

		$lairLeaving = $targetType == 1 && !empty($targetPlanetData['lair_tier'])
			&& Corsairs::enabled($USER['universe']) && Lairs::leaving((int) $targetPlanetData['id'], TIMESTAMP);

		$colonizeInfo = null;
		if (in_array(7, $MissionOutput['MissionSelector'])) {
			$colonizeInfo = self::buildColonizeInfo($USER, (int) $targetPlanet);
		}

		$this->tplObj->execscript('calculateTransportCapacity();');
		$this->assign(array(
			'fleetdata'						=> $fleetData,
			'fleetGroup' => $fleetGroup,
			'acs' => $acs,
			'consumption'					=> floatToString($consumption),
			'mission'						=> $targetMission,
			'galaxy'			 			=> $PLANET['galaxy'],
			'system'			 			=> $PLANET['system'],
			'planet'			 			=> $PLANET['planet'],
			'type'			 				=> $PLANET['planet_type'],
			'targetGalaxy'					=> $targetGalaxy,
			'targetSystem'					=> $targetSystem,
			'targetPlanet'					=> $targetPlanet,
			'targetType'					=> $targetType,
			'targetName'					=> $targetPlanetData['name'] ?? '',
			'duration'						=> $duration,
			'fleetSpeed'					=> $fleetSpeed,
			'fleetSpeedPct'					=> (int) round($fleetSpeed * 10),
			'attackPreset' => !empty($_POST['quick_preset']) && $targetMission == 1,
			'backShips'						=> $fleetArray,
			'arrivalTime'					=> _date($LNG['php_tdformat'], TIMESTAMP + $duration, $USER['timezone']),
			'returnTime'					=> _date($LNG['php_tdformat'], TIMESTAMP + 2 * $duration, $USER['timezone']),
			'colonizeInfo'					=> $colonizeInfo,
			'MissionSelector' 				=> $MissionOutput['MissionSelector'],
			'StaySelector' 					=> $MissionOutput['StayBlock'],
			'fl_continue'					=> $LNG['fl_continue'],
			'token' 						=> $token,
			'lairLeaving'					=> $lairLeaving,
		));

		$this->display('page.fleetStep2.default.tpl');
	}
}
