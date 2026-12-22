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


class ShowInformationPage extends AbstractGamePage
{
	public static $requireModule = MODULE_INFORMATION;

	protected $disableEcoSystem = true;

	function __construct()
	{
		parent::__construct();
	}

	/** Last jump gate level that still shortens the wait (element 43 stops at this level). */
	const JUMP_GATE_LAST_LEVEL = 3;

	/**
	 * Recharge time of a moon's jump gate, in seconds, for its gate level.
	 *
	 * Level 1 waits the full gate_wait_time; each further level removes a quarter of it, down to
	 * half at level 3 (3600 s: 60, 45, then 30 min). Not scaled by game_speed. $factor is the
	 * player's GateCoolTime bonus (-0.5 halves the wait), applied after the level.
	 */
	public static function getJumpGateCooldown(int $level, ?int $baseWaitTime = null, float $factor = 0.0): int
	{
		$base           = $baseWaitTime !== null ? $baseWaitTime : (int) Config::get()->gate_wait_time;
		$effectiveLevel = min(self::JUMP_GATE_LAST_LEVEL, max(1, $level));
		$step           = (int) floor($base / 4);

		return (int) round(($base - ($effectiveLevel - 1) * $step) * max(0.0, 1 + $factor));
	}

	/**
	 * Time at which a moon's gate can jump again, from its last jump and its own gate level.
	 */
	static function getNextJumpWaitTime($lastTime, int $level = 1, float $factor = 0.0)
	{
		return (int) $lastTime + self::getJumpGateCooldown($level, null, $factor);
	}

	/** The player's GateCoolTime bonus (0 when no element gives one). */
	private static function gateFactor($USER): float
	{
		return (float) ($USER['factor']['GateCoolTime'] ?? 0);
	}

	public function sendFleet()
	{
		global $PLANET, $USER, $resource, $LNG, $reslist;

		$db = Database::get();
		if (CorsairMoons::away($PLANET))
		{
			$this->sendJSON(array(
				'message' => $LNG['cm_away'],
				'error' => true
			));
		}

		if ($PLANET['sprungtor'] < 1)
		{
			$this->sendJSON(array(
				'message' => $LNG['in_jump_gate_doesnt_have_one'],
				'error' => true
			));
		}

		$NextJumpTime = self::getNextJumpWaitTime($PLANET['last_jump_time'], (int) $PLANET[$resource[43]], self::gateFactor($USER));

		if (TIMESTAMP < $NextJumpTime)
		{
			$this->sendJSON(array(
				'message'	=> $LNG['in_jump_gate_already_used'].' '.pretty_time($NextJumpTime - TIMESTAMP),
				'error'		=> true
			));
		}

		$TargetPlanet = HTTP::_GP('jmpto', (int) $PLANET['id']);

		$sql = "SELECT id, last_jump_time, moon_arrival, ".$resource[43]." FROM %%PLANETS%% WHERE id = :targetID AND id_owner = :userID AND sprungtor > 0 FOR UPDATE;";
		$TargetGate = $db->selectSingle($sql, array(
			':targetID' => $TargetPlanet,
			':userID'   => $USER['id']
		));

		if (empty($TargetGate) || $TargetPlanet == $PLANET['id'] || CorsairMoons::away($TargetGate))
		{
			$this->sendJSON(array(
				'message' => $LNG['in_jump_gate_doesnt_have_one'],
				'error' => true
			));
		}

		$NextJumpTime   = self::getNextJumpWaitTime($TargetGate['last_jump_time'], (int) $TargetGate[$resource[43]], self::gateFactor($USER));

		if (TIMESTAMP < $NextJumpTime)
		{
			$this->sendJSON(array(
				'message' => $LNG['in_jump_gate_not_ready_target'].' '.pretty_time($NextJumpTime - TIMESTAMP),
				'error' => true
			));
		}

		$ShipArray		= array();
		$SubQueryOri	= "";
		$SubQueryDes	= "";
		$Ships			= HTTP::_GP('ship', array());
		
		foreach($reslist['fleet'] as $Ship)
		{
			if(!isset($Ships[$Ship]) || $Ship == 212)
				continue;

			// Security: $Ships[$Ship] comes from HTTP::_GP('ship', array()), whose
			// values are only htmlspecialchars-escaped (quotes) - NOT integer-cast.
			// $ShipArray[$Ship] is concatenated below into the UPDATE SET clause, a
			// numeric context needing no quotes, so a non-numeric string here is a
			// SQL injection. Force an integer amount.
			$ShipArray[$Ship]	= max(0, min((int) $Ships[$Ship], (int) $PLANET[$resource[$Ship]]));

			if(empty($ShipArray[$Ship]))
				continue;

			$SubQueryOri 		.= $resource[$Ship]." = ".$resource[$Ship]." - ".$ShipArray[$Ship].", ";
			$SubQueryDes 		.= $resource[$Ship]." = ".$resource[$Ship]." + ".$ShipArray[$Ship].", ";
			$PLANET[$resource[$Ship]] -= $ShipArray[$Ship];
		}

		if (empty($SubQueryOri))
		{
			$this->sendJSON(array(
				'message' => $LNG['in_jump_gate_error_data'],
				'error' => true
			));
		}

		$array_merge =  array(':planetID' => $PLANET['id'],':jumptime' => TIMESTAMP);
		$sql  = "UPDATE %%PLANETS%% SET ".$SubQueryOri." `last_jump_time` = :jumptime WHERE id = :planetID;";
		$db->update($sql,$array_merge);

		$sql  = "UPDATE %%PLANETS%% SET ".$SubQueryDes." `last_jump_time` = :jumptime WHERE id = :targetID;";
		$db->update($sql, array(
			':targetID' => $TargetPlanet,
			':jumptime' => TIMESTAMP,
		));

		$PLANET['last_jump_time'] 	= TIMESTAMP;
		PlayerTelemetry::action('fleet.jump', $PLANET['id'], ref: $TargetPlanet);
		$NextJumpTime	= self::getNextJumpWaitTime($PLANET['last_jump_time'], (int) $PLANET[$resource[43]], self::gateFactor($USER));
		$this->sendJSON(array(
			'message' => sprintf($LNG['in_jump_gate_done'], pretty_time($NextJumpTime - TIMESTAMP)),
			'error' => false
		));
	}

	private function getAvailableFleets()
	{
		global $reslist, $resource, $PLANET;

		$fleetList  = array();

		foreach($reslist['fleet'] as $Ship)
		{
			if ($Ship == 212 || $PLANET[$resource[$Ship]] <= 0)
				continue;

			$fleetList[$Ship]	= $PLANET[$resource[$Ship]];
		}

		return $fleetList;
	}

	public function destroyMissiles()
	{
		$this->requirePost('game.php?page=overview');
		global $resource, $PLANET;

		$db = Database::get();

		$Missle	= HTTP::_GP('missile', array());
		$PLANET[$resource[502]]	-= max(0, min($Missle[502], $PLANET[$resource[502]]));
		$PLANET[$resource[503]]	-= max(0, min($Missle[503], $PLANET[$resource[503]]));

		$sql = "UPDATE %%PLANETS%% SET ".$resource[502]." = :resource502Val, ".$resource[503]." = :resource503Val WHERE id = :planetID;";
		$db->update($sql, array(
			':resource502Val'   => $PLANET[$resource[502]],
			':resource503Val'   => $PLANET[$resource[503]],
			':planetID'         => $PLANET['id']
		));

		$this->sendJSON(array($PLANET[$resource[502]], $PLANET[$resource[503]]));
	}

	private function getTargetGates()
	{
		global $resource, $USER, $PLANET;

		$db = Database::get();

		$Order = $USER['planet_sort_order'] == 1 ? "DESC" : "ASC" ;
		$Sort  = $USER['planet_sort'];

		switch($Sort) {
			case 1:
				$OrderBy	= "galaxy ".$Order.", `system` ".$Order.", planet ".$Order;
				break;
			case 2:
				$OrderBy	= "name ". $Order;
				break;
			default:
				$OrderBy	= "id ". $Order;
				break;
		}

		$sql = "SELECT id, name, galaxy, `system`, planet, last_jump_time, moon_arrival, ".$resource[43]." FROM %%PLANETS%% WHERE id != :planetID AND id_owner = :userID AND planet_type = '3' AND ".$resource[43]." > 0 ORDER BY ".$OrderBy.";";
		$moonResult = $db->select($sql, array(
			':planetID'         => $PLANET['id'],
			':userID'           => $USER['id'],
		));

		$moonList	= array();

		foreach($moonResult as $moonRow) {
			if (CorsairMoons::away($moonRow)) {
				continue;
			}
			$NextJumpTime				= self::getNextJumpWaitTime($moonRow['last_jump_time'], (int) $moonRow[$resource[43]], self::gateFactor($USER));
			$moonList[$moonRow['id']]	= '['.$moonRow['galaxy'].':'.$moonRow['system'].':'.$moonRow['planet'].'] '.$moonRow['name'].(TIMESTAMP < $NextJumpTime ? ' ('.pretty_time($NextJumpTime - TIMESTAMP).')':'');
		}

		return $moonList;
	}

	/**
	 * Filter rapidfire target IDs using the same techtree visibility rules, so
	 * ship/defense info popups do not list disabled or hidden ships.
	 *
	 * @param array<int, int> $elementIDs
	 * @param array<int, array<int, int>> $requirements
	 * @param array<string, mixed> $user
	 * @param array<int, string> $resource
	 * @param array<int, int> $containerShips
	 * @param array<int, int> $carriedShips
	 * @param array<int, array<string, mixed>>|null $pricelist
	 * @return array<int, int>
	 */
	public static function filterRapidFireTargets(
		array $elementIDs,
		array $requirements,
		array $user,
		array $resource,
		array $containerShips = array(),
		array $carriedShips = array(),
		?array $pricelist = null
	): array {
		require_once 'includes/pages/game/ShowTechtreePage.class.php';
		$alwaysVisible = $pricelist === null ? null : ShowTechtreePage::resolveAlwaysVisibleElements($pricelist);
		return ShowTechtreePage::filterElements(
			$elementIDs,
			$requirements,
			$user,
			$resource,
			$containerShips,
			$carriedShips,
			$alwaysVisible
		);
	}

	/** Staff ships: their rapidfire hits every unit alike, so it shows only on their own sheet. */
	private const RAPIDFIRE_FROM_HIDDEN = array(226, 238);

	/** Probe, solar satellite and staff ships: nearly every unit has rapidfire against them, so it is not listed as a strength. */
	private const RAPIDFIRE_TO_HIDDEN = array(210, 212, 226, 238);

	/**
	 * Rapidfire of an element against the listed units ("to") and of the listed units against it ("from").
	 *
	 * @param array<int, int> $unitIDs
	 * @param array<int, array<string, mixed>> $combatCaps
	 * @return array{from: array<int, int>, to: array<int, int>}
	 */
	public static function rapidFireLists(int $elementID, array $unitIDs, array $combatCaps): array
	{
		$lists = array('from' => array(), 'to' => array());
		foreach ($unitIDs as $unitID) {
			if (!in_array($unitID, self::RAPIDFIRE_TO_HIDDEN, true) && !empty($combatCaps[$elementID]['sd'][$unitID])) {
				$lists['to'][$unitID] = $combatCaps[$elementID]['sd'][$unitID];
			}
			if (!in_array($unitID, self::RAPIDFIRE_FROM_HIDDEN, true) && !empty($combatCaps[$unitID]['sd'][$elementID])) {
				$lists['from'][$unitID] = $combatCaps[$unitID]['sd'][$elementID];
			}
		}
		// Rapidfire given: biggest first; rapidfire taken: smallest first. Ties keep the ship class order (PHP sorts are stable).
		arsort($lists['to']);
		asort($lists['from']);
		return $lists;
	}

	public function show()
	{
		global $USER, $PLANET, $LNG, $resource, $pricelist, $reslist, $CombatCaps, $ProdGrid, $requeriments;

		$elementID 	= HTTP::_GP('id', 0);

		$this->setWindow('popup');
		$this->initTemplate();

		$productionTable	= array();
		$FleetInfo			= array();
		$MissileList		= array();
		$gateData			= array();

		$CurrentLevel		= 0;

		$ressIDs			= array_merge(array(), $reslist['resstype'][1], $reslist['resstype'][2]);

		if(in_array($elementID, $reslist['prod']) && in_array($elementID, $reslist['build']))
		{

			/* Data for eval */
			$BuildEnergy		= $USER[$resource[113]];
			$BuildTemp          = $PLANET['temp_max'];
			$BuildLevelFactor	= $PLANET[$resource[$elementID].'_porcent'];

			$CurrentLevel		= $PLANET[$resource[$elementID]];
			$BuildStartLvl   	= max($CurrentLevel - 2, 0);
			for($BuildLevel = $BuildStartLvl; $BuildLevel < $BuildStartLvl + 15; $BuildLevel++)
			{
				foreach($ressIDs as $ID)
				{

					if(!isset($ProdGrid[$elementID]['production'][$ID]))
						continue;

					$Production	= eval(ResourceUpdate::getProd($ProdGrid[$elementID]['production'][$ID]));

					if(in_array($ID, $reslist['resstype'][2]))
					{
						$Production	*= Config::get()->energySpeed;
					}
					else
					{
						$Production	*= Config::get()->resource_multiplier;
					}

					$productionTable['production'][$BuildLevel][$ID]	= $Production;
				}
			}

			$productionTable['usedResource']	= array_keys($productionTable['production'][$BuildStartLvl]);
		}
		elseif(in_array($elementID, $reslist['storage']))
		{
			$CurrentLevel		= $PLANET[$resource[$elementID]];
			$BuildStartLvl   	= max($CurrentLevel - 2, 0);

			for($BuildLevel = $BuildStartLvl; $BuildLevel < $BuildStartLvl + 15; $BuildLevel++)
			{
				foreach($ressIDs as $ID)
				{
					if(!isset($ProdGrid[$elementID]['storage'][$ID]))
						continue;

					$production = round(eval(ResourceUpdate::getProd($ProdGrid[$elementID]['storage'][$ID])));
					$production *= Config::get()->storage_multiplier;

					$productionTable['storage'][$BuildLevel][$ID]	= $production;
				}
			}

			$productionTable['usedResource']	= array_keys($productionTable['storage'][$BuildStartLvl]);
		}
		elseif(in_array($elementID, $reslist['fleet']))
		{
			// Only ships with an engine upgrade (drive 4: impulse 5, drive 5: hyperspace 8) use speed2
			// and consumption2; for the others those columns are unused and must not be shown.
			$hasEngineUpgrade	= in_array((int) $pricelist[$elementID]['tech'], array(4, 5, 6), true);
			$FleetInfo	= array(
				'structure'		=> $pricelist[$elementID]['cost'][901] + $pricelist[$elementID]['cost'][902],
				'tech'			=> $pricelist[$elementID]['tech'],
				'switchLevel'	=> FleetFunctions::EngineSwitchLevel($pricelist[$elementID]['tech']),
				'attack'		=> $CombatCaps[$elementID]['attack'],
				'shield'		=> $CombatCaps[$elementID]['shield'],
				'capacity'		=> $pricelist[$elementID]['capacity'],
				'speed1'		=> $pricelist[$elementID]['speed'],
				'speed2'		=> $hasEngineUpgrade ? $pricelist[$elementID]['speed2'] : $pricelist[$elementID]['speed'],
				'consumption1'	=> $pricelist[$elementID]['consumption'],
				'consumption2'	=> $hasEngineUpgrade ? $pricelist[$elementID]['consumption2'] : $pricelist[$elementID]['consumption'],
				'rapidfire'		=> array(
					'from'	=> array(),
					'to'	=> array(),
				),
			);

			require_once 'includes/pages/game/ShowTechtreePage.class.php';
			$hiddenClasses	= ShowTechtreePage::loadHiddenShipClasses();
			// Ships by class (Technology page order inside a class), then defenses.
			// Same visibility as the Technology page, whatever the account owns.
			$fleetIDs	= self::filterRapidFireTargets(
				array_merge(ShowTechtreePage::orderFleet($reslist['fleet']), $reslist['defense']),
				$requeriments,
				array(),
				$resource,
				$hiddenClasses['containers'],
				$hiddenClasses['carried'],
				$pricelist
			);

			$FleetInfo['rapidfire'] = self::rapidFireLists((int) $elementID, ShowTechtreePage::orderFleet($fleetIDs, $pricelist), $CombatCaps);
		}
		elseif (in_array($elementID, $reslist['defense']))
		{
			$FleetInfo	= array(
				'structure'		=> $pricelist[$elementID]['cost'][901] + $pricelist[$elementID]['cost'][902],
				'attack'		=> $CombatCaps[$elementID]['attack'],
				'shield'		=> $CombatCaps[$elementID]['shield'],
				'rapidfire'		=> array(
					'from'	=> array(),
					'to'	=> array(),
				),
			);

			require_once 'includes/pages/game/ShowTechtreePage.class.php';
			$hiddenClasses	= ShowTechtreePage::loadHiddenShipClasses();
			// Ships by class (Technology page order inside a class), then defenses.
			// Same visibility as the Technology page, whatever the account owns.
			$fleetIDs	= self::filterRapidFireTargets(
				array_merge(ShowTechtreePage::orderFleet($reslist['fleet']), $reslist['defense']),
				$requeriments,
				array(),
				$resource,
				$hiddenClasses['containers'],
				$hiddenClasses['carried'],
				$pricelist
			);

			$FleetInfo['rapidfire'] = self::rapidFireLists((int) $elementID, ShowTechtreePage::orderFleet($fleetIDs, $pricelist), $CombatCaps);
		}

		if($elementID == 43 && $PLANET[$resource[43]] > 0)
		{
			$this->tplObj->loadscript('gate.js');
			$nextTime	= self::getNextJumpWaitTime($PLANET['last_jump_time'], (int) $PLANET[$resource[43]], self::gateFactor($USER));
			$gateData	= array(
				'nextTime'	=> _date($LNG['php_tdformat'], $nextTime, $USER['timezone']),
				'restTime'	=> max(0, $nextTime - TIMESTAMP),
				'startLink'	=> $PLANET['name'].' '.strip_tags(BuildPlanetAddressLink($PLANET)),
				'gateList' 	=> $this->getTargetGates(),
				'fleetList'	=> $this->getAvailableFleets(),
			);
		}
		elseif($elementID == 44 && $PLANET[$resource[44]] > 0)
		{
			$MissileList	= array(
				502	=> $PLANET[$resource[502]],
				503	=> $PLANET[$resource[503]]
			);
		}

		require_once 'includes/classes/cronjob/DmMailCronjob.class.php';
		$this->assign(array(
			'postMailRules'	=> $elementID == 135 ? DmMailCronjob::rulesText($LNG, $USER['universe']) : '',
		));
		$this->assign(array(
			'elementID'			=> $elementID,
			'productionTable'	=> $productionTable,
			'CurrentLevel'		=> $CurrentLevel,
			'MissileList'		=> $MissileList,
			'Bonus'				=> BuildFunctions::getAvalibleBonus($elementID),
			'FleetInfo'			=> $FleetInfo,
			'gateData'			=> $gateData,
		));

		$this->display('page.information.default.tpl');
	}
}
