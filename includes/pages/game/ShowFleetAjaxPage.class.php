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


class ShowFleetAjaxPage extends AbstractGamePage
{
	public $returnData	= array();

	public static $requireModule = 0;

	function __construct()
	{
		parent::__construct();
		$this->setWindow('ajax');
	}

	private function sendData($Code, $Message)
	{
		$this->returnData['code']	= $Code;
		$this->returnData['mess']	= $Message;
		$this->sendJSON($this->returnData);
	}

	public function show()
	{
		global $USER, $PLANET, $resource, $LNG, $pricelist;

		$UserDeuterium  = $PLANET['deuterium'];

		$planetID 		= HTTP::_GP('planetID', 0);
		$targetMission	= HTTP::_GP('mission', 0);

		$db = Database::get();
		$sql = 'SELECT id_owner, galaxy, `system`, planet, planet_type, lair_tier,
			abandoned_until, moon_arrival, der_metal + der_crystal AS debris
			FROM %%PLANETS%% WHERE id = :planetID AND universe = :universe';
		$params = [':planetID' => $planetID, ':universe' => $USER['universe']];
		$targetData = $db->selectSingle($sql.';', $params);
		// A moon may leave meanwhile. Planets stay unlocked: two players who spy on each other would deadlock.
		if ($targetData && $targetData['planet_type'] == 3) {
			$targetData = $db->selectSingle($sql.' FOR UPDATE;', $params);
		}
		if (!$targetData || CorsairMoons::away($targetData) || ($targetMission == 8 && $targetData['planet_type'] != 1)) {
			$this->sendData(601, $LNG['fa_planet_not_exist']);
		}

		FleetFunctions::lockDispatch($USER['id']);
		$activeSlots	= FleetFunctions::GetCurrentFleets($USER['id']);
		$maxSlots		= FleetFunctions::GetMaxFleetSlots($USER);

		$this->returnData['slots']		= $activeSlots;

		if (IsVacationMode($USER)) {
			$this->sendData(620, $LNG['fa_vacation_mode_current']);
		}

		if (CorsairMoons::away($PLANET)) {
			$this->sendData(601, $LNG['cm_away']);
		}

		if ($maxSlots <= $activeSlots) {
			$this->sendData(612, $LNG['fa_no_more_slots']);
		}

		$fleetArray = array();

		switch($targetMission)
		{
			case 6:
				if(!isModuleAvailable(MODULE_MISSION_SPY)) {
					$this->sendData(699, $LNG['sys_module_inactive']);
				}

				$ships	= min($USER['spio_anz'], $PLANET[$resource[210]]);

				if(empty($ships)) {
					$this->sendData(611, $LNG['fa_no_spios']);
				}

				$fleetArray = array(210 => $ships);
				$this->returnData['ships'][210]	= $PLANET[$resource[210]] - $ships;
				break;
			case 8:
				if(!isModuleAvailable(MODULE_MISSION_RECYCLE)) {
					$this->sendData(699, $LNG['sys_module_inactive']);
				}

				$totalDebris = $targetData['debris'];

				$fleetArray		= array();

				foreach(FleetFunctions::RECYCLERS as $elementID)
				{
					$capacity		= FleetFunctions::GetFleetRoom(array($elementID => 1), $USER['factor']);
					$shipsNeed 		= min(ceil($totalDebris / $capacity), $PLANET[$resource[$elementID]]);
					$totalDebris	-= ($shipsNeed * $capacity);

					$fleetArray[$elementID]	= $shipsNeed;
					$this->returnData['ships'][$elementID]	= $PLANET[$resource[$elementID]] - $shipsNeed;

					if($totalDebris <= 0)
					{
						break;
					}
				}

				$fleetArray = array_filter($fleetArray);
				if(empty($fleetArray))
				{
					$this->sendData(611, $LNG['fa_no_recyclers']);
				}
				break;
			default:
				$this->sendData(610, $LNG['fa_not_enough_probes']);
				break;
		}

		$owner = $db->selectSingle("SELECT total_points, onlinetime, urlaubs_modus, banaday, authattack, authlevel, is_corsair
			FROM %%USERS%% user LEFT JOIN %%STATPOINTS%% stat ON stat.id_owner = user.id AND stat.stat_type = '1'
			WHERE user.id = :owner;", [':owner' => $targetData['id_owner']]);
		if (!$owner) {
			$this->sendData(601, $LNG['fa_planet_not_exist']);
		}
		$targetData += $owner;

		// Debris (8) stays open on lairs and abandoned planets.
		if ($targetMission != 8 && !Lairs::takes($targetData, (int) $targetMission)) {
			$this->sendData(619, $LNG['fa_action_not_allowed']);
		}

		if (!empty($targetData['lair_tier']) && Lairs::leaving((int) $planetID, TIMESTAMP, (int) $targetMission)) {
			$this->sendData(619, $LNG['fl_lair_leaving']);
		}

		if($targetMission == 6)
		{
			if(Config::get()->adm_attack == 1 && $targetData['authattack'] > $USER['authlevel']) {
				$this->sendData(619, $LNG['fa_action_not_allowed']);
			}

			if (IsVacationMode($targetData)) {
				$this->sendData(605, $LNG['fa_vacation_mode']);
			}
			$sql	= 'SELECT total_points
			FROM %%STATPOINTS%%
			WHERE id_owner = :userId AND stat_type = :statType';

			$USER	+= Database::get()->selectSingle($sql, array(
				':userId'	=> $USER['id'],
				':statType'	=> 1
			)) ?: array('total_points' => 0);

			$IsNoobProtec	= CheckNoobProtec($USER, $targetData, $targetData);

			if ($IsNoobProtec['NoobPlayer']) {
				$this->sendData(603, $LNG['fa_week_player']);
			}

			if ($IsNoobProtec['StrongPlayer']) {
				$this->sendData(604, $LNG['fa_strong_player']);
			}

			if ($USER['id'] == $targetData['id_owner']) {
				$this->sendData(618, $LNG['fa_not_spy_yourself']);
			}
		}

		$quote				= FleetFunctions::flightQuote($fleetArray, $USER, array($PLANET['galaxy'], $PLANET['system'], $PLANET['planet']),
			array($targetData['galaxy'], $targetData['system'], $targetData['planet']), 10);
		$Duration			= $quote['duration'];
		$consumption		= $quote['consumption'];

		$UserDeuterium   	-= $consumption;

		if($UserDeuterium < 0) {
			$this->sendData(613, $LNG['fa_not_enough_fuel']);
		}

		if($consumption > FleetFunctions::GetFleetRoom($fleetArray, $USER['factor'])) {
			$this->sendData(613, $LNG['fa_no_fleetroom']);
		}

		if(connection_aborted())
			exit;

		$this->returnData['slots']++;

		$fleetResource	= array(
			901	=> 0,
			902	=> 0,
			903	=> 0,
		);

		$fleetStartTime		= $Duration + TIMESTAMP;
		$fleetStayTime		= $fleetStartTime;
		$fleetEndTime		= $fleetStayTime + $Duration;

		$count = array_sum($fleetArray);
		$shipName = $count > 1 && isset($LNG['fa_ships_plural'][$targetMission]) ? $LNG['fa_ships_plural'][$targetMission] : $LNG['tech'][array_key_first($fleetArray)];

		$PLANET['deuterium']	-= $consumption;

		FleetFunctions::sendFleet($fleetArray, $targetMission, $USER['id'], $PLANET['id'], $PLANET['galaxy'],
			$PLANET['system'], $PLANET['planet'], $PLANET['planet_type'], $targetData['id_owner'], $planetID,
			$targetData['galaxy'], $targetData['system'], $targetData['planet'], $targetMission == 8 ? 2 : $targetData['planet_type'],
			$fleetResource, $fleetStartTime, $fleetStayTime, $fleetEndTime);

		$this->sendData(600, $LNG['fa_sending']." ".$count." ".$shipName ." ".$LNG['gl_to']." ".$targetData['galaxy'].":".$targetData['system'].":".$targetData['planet']." ...");
	}
}