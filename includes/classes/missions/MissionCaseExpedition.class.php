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

require_once __DIR__.'/../ExpeditionRules.class.php';
require_once __DIR__.'/../ExpeditionConfig.class.php';
require_once __DIR__.'/../ExpeditionPirateFleet.class.php';
require_once __DIR__.'/../ExpeditionLog.class.php';

/**
 * Season 20 expedition: one draw per hour held (black hole, incident, pirates, small find, flavour
 * or calm), played at a moment drawn inside that hour, then one reward roll per hour held, paid at the
 * planned end of the hold (the goal). A big
 * find is spotted during the hold and paid with the rewards; a fleet that lost ships in fights may
 * also bring some back (hidden recovery). A fleet made mostly of capital ships may break down. The
 * hold ends early on a retreat (the fleet starts home at once) or a breakdown (it starts home at a
 * minute drawn before the planned end). Incidents may add a detour on the return flight. Between two hours the
 * trip's progress waits in fleet_expedition_state. The report opens with the trip's balance. The rules live in ExpeditionRules; the tunable values
 * come from ExpeditionConfig (admin page Expéditions).
 */
class MissionCaseExpedition extends MissionFunctions implements Mission
{
	private $LNG;
	private $db;
	private $config;
	private $senderUser;
	private $storageFactor = 0;
	/** Ships found x this (Explorateur), see ExpeditionRules::shipFindMultiplier(). */
	private $shipFindMultiplier = 1;
	private $hours = 1;
	private $cfg = array();
	private $lines = array();
	private $shipClasses = array();
	private $bigFinds = array();
	/** Points (metal + crystal + deuterium) of the own ships sent: the retreat threshold is measured on it. */
	private $sentPoints = 0;
	/** Text pool prefix => numbers already used in this report, so a report never repeats a line. */
	private $usedLines = array();
	/** Text pool prefix => number of lines, counted once per run. */
	private static $poolSizes = array();
	private static $expeditionTexts = null;
	/** The last pirate encounter the fleet went on from: array(hour, kind clean|costly|ransom), or null. */
	private $lastFight = null;
	/** True once the fleet met pirates in this trip (fight or ransom). */
	private $metPirates = false;
	/** The hour being played, for the texts that need a trip already under way. */
	private $currentHour = 0;
	/** Hours spent in a nebula: their search finds nothing. */
	private $nebula = array();
	/** The last hour's event: array(current|tow|convoy => seconds), applied to the flight home at the goal. */
	private $lastHour = array();
	/** Class and carried ships of each unit read for a fight: unit => row, kept for the request. */
	private static $carrierRows = array();
	/** Own ships lost since the launch (mines, fights): ship => amount, or null for a trip started before it was kept. */
	private $shipsLost = null;
	/** True when a costly win or draw in the last hour avoided a retreat by waiving hidden recovery. */
	private $noRecovery = false;

	// Calm hours right after a pirate encounter draw from its pool this often (percent), 1 and 2 hours later.
	const AFTER_FIGHT_SHARE = array(1 => 60, 2 => 35);
	// Losses (share of the ships sent) from which a won fight is told as costly.
	const COSTLY_FIGHT_SHARE = 0.2;
	// Calm hours with a spotted treasure waiting draw from its pool this often (percent).
	const TREASURE_CALM_SHARE = 20;

	/** Text pool of each incident kind (see incidentKind). */
	const INCIDENT_POOLS = array(1 => 'storm', 2 => 'nav', 3 => 'supplies');

	/** Shipclass of the capital ships (214, 216, 218, 233, 246, 255, 274). */
	const SHIPCLASS_CAPITAL = 6;

	function __construct($fleet)
	{
		$this->_fleet	= $fleet;
	}

	function TargetEvent()
	{
		$this->setState(FLEET_HOLD);
		$this->loadSettings();
		// The hold is played hour by hour, each hour at a moment drawn inside it.
		$this->eventTime	= $this->hourTime(1);
		$this->SaveFleet();
	}

	/** Language, universe settings and hours held of the trip. */
	private function loadSettings()
	{
		$this->LNG		= self::withExpeditionTexts($this->getLanguage(NULL, $this->_fleet['fleet_owner']));
		$this->config	= Config::get($this->_fleet['fleet_universe']);
		$this->db		= Database::get();
		$this->cfg		= ExpeditionConfig::load((int) $this->_fleet['fleet_universe']);
		$fleetArray		= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$this->hours	= ExpeditionRules::holdHours(
			$this->_fleet['fleet_end_stay'] - $this->_fleet['fleet_start_time'],
			$this->config->halt_speed,
			!empty($fleetArray[232]),
			$this->cfg
		);
	}

	/** Chance of a capital breakdown in each hour, from the share of capital ships in the fleet's points. */
	private function breakdownChance(array $fleetArray)
	{
		global $pricelist;

		$ships		= $this->ownShips($fleetArray);
		$capitals	= array();
		foreach (array_keys($ships) as $shipId)
		{
			if ($this->shipClass($shipId) == self::SHIPCLASS_CAPITAL)
			{
				$capitals[]	= $shipId;
			}
		}
		return ExpeditionRules::breakdownChance(ExpeditionRules::capitalShare($ships, $pricelist, $capitals));
	}

	/**
	 * Unpacks carried ships and containers, and builds the pirate fleet for them.
	 *
	 * @return array{0: array, 1: array} the expedition's combat units and the pirate fleet
	 */
	public static function prepareCombatUnits(array $units, $db, array $pricelist, $piratePercent, $pirateTemplate, $rand = null)
	{
		foreach(array_keys($units) as $CarrierShip)
		{
			if ($units[$CarrierShip] != 0)
			{
				//We grab data from the database on the ship we are looking on, once per request and ship
				if (!isset(self::$carrierRows[$CarrierShip]))
				{
					$sql	= "SELECT shipclass, carriercapacity FROM %%VARS%% WHERE elementID = :shipID;";
					self::$carrierRows[$CarrierShip]	= $db->selectSingle($sql, array(
						':shipID'	=> $CarrierShip
					)) ?: array('shipclass' => null, 'carriercapacity' => null);
				}
				$singleship	= self::$carrierRows[$CarrierShip];
				//Carriercapacity is either null or says which ships are carried by the ship.
				if ($singleship['carriercapacity'] != NULL)
				{
					//We hijack the unserialize to get all the carried ships
					$singleshiparray	= FleetFunctions::unserialize($singleship['carriercapacity']);
					foreach(array_keys($singleshiparray) as $singleshipnumber)
					{
						//And we add the new ships.
						if (isset($units[$singleshipnumber]))
						{
							$units[$singleshipnumber] += ($singleshiparray[$singleshipnumber] * $units[$CarrierShip]);
						}
						else
						{
							$units[$singleshipnumber] = ($singleshiparray[$singleshipnumber] * $units[$CarrierShip]);
						}
					}
				}
				//and then we hijack this function itself to remove all the containers too.
				if ($singleship['shipclass'] == 1001)
				{
					$units[$CarrierShip] = 0;
				}
			}
		}
		return array($units, ExpeditionPirateFleet::generate($units, $pricelist, $piratePercent, $pirateTemplate, $rand));
	}

	/**
	 * Plays every hour of the hold that has ended (normally one), then either waits for the next hour
	 * or ends the trip: rewards at the goal, the report, and the flight home.
	 */
	function EndStayEvent()
	{
		$this->loadSettings();

		$sql	= 'SELECT * FROM %%USERS%% WHERE `id` = :userId;';
		$this->senderUser	= $this->db->selectSingle($sql, array(
			':userId'	=> $this->_fleet['fleet_owner'],
		));

		$factor					= getFactors($this->senderUser, 'attack', $this->_fleet['fleet_start_time']);
		$this->storageFactor	= $factor['ShipStorage'] ?? 0;
		$this->shipFindMultiplier	= ExpeditionRules::shipFindMultiplier($factor['MoreFound'] ?? 0);

		$state	= json_decode((string) ($this->_fleet['fleet_expedition_state'] ?? ''), true);
		if (!is_array($state))
		{
			$fleetArray	= FleetFunctions::unserialize($this->_fleet['fleet_array']);
			$state	= array(
				'hour'			=> 0,
				'hadFight'		=> false,
				'lines'			=> array(),
				'bigFinds'		=> array(),
				// Points (metal + crystal + deuterium) of the own ships sent: losses are measured on them.
				'sentPoints'	=> ExpeditionRules::fleetPoints($this->ownShips($fleetArray), $GLOBALS['pricelist']),
				'pointsBefore'	=> $this->fleetValue(),
				'cargoBefore'	=> array_sum($this->cargo()),
				// For the Expéditions page: the ships and the hold at the start, per resource.
				'fleetBefore'	=> $fleetArray,
				'holdBefore'	=> $this->cargo(),
				'breakdown'		=> $this->breakdownChance($fleetArray),
				'usedLines'		=> array(),
				'lastFight'		=> null,
				'metPirates'	=> false,
				'nebula'		=> array(),
				'lastHour'		=> array(),
				'shipsLost'		=> array(),
				'noRecovery'	=> false,
			);
		}
		$this->shipsLost	= $state['shipsLost'] ?? null;
		$this->noRecovery	= !empty($state['noRecovery']);
		$this->nebula		= $state['nebula'] ?? array();
		$this->lastHour		= $state['lastHour'] ?? array();
		$this->usedLines	= $state['usedLines'] ?? array();
		$this->lastFight	= $state['lastFight'] ?? null;
		$this->metPirates	= !empty($state['metPirates']);
		$this->lines		= $state['lines'];
		$this->bigFinds		= array_map('boolval', $state['bigFinds']);
		$this->sentPoints	= $state['sentPoints'];

		$outcome	= null;
		$now		= defined('TIMESTAMP') ? TIMESTAMP : time();
		while ($outcome === null && $state['hour'] < $this->hours && $this->hourTime($state['hour'] + 1) <= $now)
		{
			$hour		= ++$state['hour'];
			$this->currentHour	= $hour;
			if ($hour === 1)
			{
				// An expedition counts once it has explored for an hour: a fleet recalled on arrival does not.
				$this->db->update('UPDATE %%USERS%% SET ach_expedition_done = ach_expedition_done + 1 WHERE id = :owner',
					[':owner' => $this->_fleet['fleet_owner']]);
			}
			$linesBefore	= count($this->lines);
			$played		= ExpeditionRules::playHour(
				$hour,
				function ($hour) { return $this->pirateEncounter($hour); },
				function ($hour, $event) { $this->carryOn($hour, $event); },
				null,
				$this->cfg,
				function ($hour) { $this->spotBigFind($hour); },
				$state['breakdown'],
				$this->hours,
				$state['hadFight'] ?? false
			);
			$state['hadFight'] = $played['hadFight'];
			$outcome	= $played['outcome'];
			// Every hour gets a line: a calm one when nothing else was written.
			if ($outcome === null && count($this->lines) === $linesBefore)
			{
				$this->addLine($hour, $this->pickLine($this->calmPool($hour)));
			}
		}

		// The next hour, or the planned end of the hold where the goal is paid, has not come yet.
		$next	= $state['hour'] < $this->hours ? $this->hourTime($state['hour'] + 1) : (int) $this->_fleet['fleet_end_stay'];
		if ($outcome === null && $next > $now)
		{
			$state['lines']		= $this->lines;
			$state['bigFinds']	= $this->bigFinds;
			$state['usedLines']	= $this->usedLines;
			$state['lastFight']	= $this->lastFight;
			$state['metPirates']	= $this->metPirates;
			$state['nebula']	= $this->nebula;
			$state['lastHour']	= $this->lastHour;
			$state['shipsLost']	= $this->shipsLost;
			$state['noRecovery']	= $this->noRecovery;
			$this->UpdateFleet('fleet_expedition_state', json_encode($state));
			$this->setState(FLEET_HOLD);
			$this->eventTime	= $next;
			$this->SaveFleet();
			return;
		}

		$this->endTrip($outcome ?? ExpeditionRules::OUTCOME_GOAL, $state);
	}

	/** The trip ended in hour $state['hour']: its last line, the rewards at the goal, the report and the flight home. */
	private function endTrip($outcome, array $state)
	{
		$hour	= $state['hour'];
		$detour = 0;
		switch($outcome)
		{
			case ExpeditionRules::OUTCOME_BLACK_HOLE:
				$this->KillFleet();
				$this->addLine($hour, $this->pickLine('sys_expe_lost_fleet_'));
			break;
			case ExpeditionRules::OUTCOME_INCIDENT:
				$kind = self::incidentKind(mt_rand(1, 20));
				$flight = isset($this->_fleet['start_time'])
					? $this->_fleet['fleet_start_time'] - $this->_fleet['start_time']
					: $this->_fleet['fleet_end_time'] - $this->_fleet['fleet_end_stay'];
				$detour = ExpeditionRules::incidentDetour($kind, $flight);
				$story	= $this->pickLine('sys_expe_incident_'.self::INCIDENT_POOLS[$kind].'_');
				$this->addLine($hour, $story === ''
					? sprintf($this->LNG['sys_expe_incident_'.$kind], gmdate('H:i:s', $detour))
					: $story.' '.($detour > 0 ? sprintf($this->LNG['sys_expe_incident_detour'], gmdate('H:i:s', $detour)) : $this->LNG['sys_expe_incident_straight']));
			break;
			case ExpeditionRules::OUTCOME_GOAL:
				$this->rewards(ExpeditionRules::bigFindsKept($this->bigFinds, $outcome));
				// The last hour's current, tow or convoy changes the flight home.
				$change	= ($this->lastHour['tow'] ?? 0) + ($this->lastHour['convoy'] ?? 0) - ($this->lastHour['current'] ?? 0);
				if ($change !== 0)
				{
					$this->UpdateFleet('fleet_end_time', max($this->_fleet['fleet_end_stay'] + 60, $this->_fleet['fleet_end_time'] + $change));
				}
			break;
			case ExpeditionRules::OUTCOME_BREAKDOWN:
				$this->addLine($hour, $this->LNG['sys_expe_breakdown']);
			break;
			// Pirates: the fight already wrote its line.
		}
		if ($outcome !== ExpeditionRules::OUTCOME_GOAL && !empty($this->bigFinds))
		{
			$this->lines[]	= $this->pickLine('sys_expe_big_find_lost_');
		}

		$lost		= $outcome === ExpeditionRules::OUTCOME_BLACK_HOLE || $outcome === ExpeditionRules::OUTCOME_DESTROYED;
		$figures	= $this->tripFigures($state, $lost);
		array_unshift($this->lines, $this->balanceText($figures ? self::metalBalance($figures, $state['holdBefore'], $lost ? array() : $this->cargo())
			: ExpeditionRules::tripBalance(
				$state['pointsBefore'],
				$state['cargoBefore'],
				$lost ? 0 : $this->fleetValue(),
				$lost ? 0 : array_sum($this->cargo())
			)));

		$endedAt	= $outcome === ExpeditionRules::OUTCOME_GOAL ? (int) $this->_fleet['fleet_end_stay'] : $this->hourTime($hour);
		if (!$lost)
		{
			// Retreats leave immediately. Breakdowns and incidents leave during the remaining hold.
			if ($outcome === ExpeditionRules::OUTCOME_HOME)
			{
				$this->endHoldAt($endedAt);
			}
			elseif ($outcome === ExpeditionRules::OUTCOME_BREAKDOWN || $outcome === ExpeditionRules::OUTCOME_INCIDENT)
			{
				$this->endHoldAt($endedAt + ExpeditionRules::breakdownDelay($this->_fleet['fleet_end_stay'] - $endedAt), $detour);
			}
			if (isset($this->_upd['fleet_end_time']) || isset($this->_upd['fleet_end_stay'])) {
				$this->db->update('UPDATE %%LOG_FLEETS%% SET fleet_end_stay = :leave, fleet_end_time = :home WHERE fleet_id = :id;', [
					':leave' => $this->_fleet['fleet_end_stay'], ':home' => $this->_fleet['fleet_end_time'], ':id' => $this->_fleet['fleet_id'],
				]);
			}
			$this->UpdateFleet('fleet_expedition_state', null);
		}

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $this->LNG['sys_mess_tower'], 15,
			$this->LNG['sys_expe_report'], implode('<br><br>', $this->lines), $endedAt, NULL, 1, $this->_fleet['fleet_universe']);
		$this->recordTrip($outcome, $state, $endedAt, $figures, (int) $this->db->lastInsertId());

		$this->setState(FLEET_RETURN);
		$this->SaveFleet();
	}

	/** The trip's figures (ExpeditionLog::tripFigures), or null for a trip started before they were kept. */
	private function tripFigures(array $state, $lost)
	{
		global $pricelist;

		if (!isset($state['fleetBefore'], $state['holdBefore']))
		{
			return null;
		}
		return ExpeditionLog::tripFigures(
			$state['fleetBefore'],
			$lost ? array() : FleetFunctions::unserialize($this->_fleet['fleet_array']),
			$state['holdBefore'],
			$lost ? array() : $this->cargo(),
			$pricelist,
			$lost ? null : ($this->shipsLost ?? $state['shipsLost'] ?? null)
		);
	}

	/**
	 * The report's balance in metal equivalent (1 crystal = 2 metal, 1 deuterium = 4 metal), the same
	 * unit as the Expéditions page: the net gain, its share of the ships sent, and the ships' and the
	 * hold's parts.
	 *
	 * @return array{net: float, share: float, ships: float, cargo: float}
	 */
	public static function metalBalance(array $figures, array $holdBefore, array $holdAfter)
	{
		$net	= ExpeditionLog::metalEquivalent($figures['net']);
		$hold	= ExpeditionLog::metalEquivalent($holdAfter) - ExpeditionLog::metalEquivalent($holdBefore);
		$sent	= ExpeditionLog::metalEquivalent($figures['sent']);
		return array(
			'net'	=> $net,
			'share'	=> $sent > 0 ? $net / $sent : 0,
			'ships'	=> $net - $hold,
			'cargo'	=> $hold,
		);
	}

	/** The trip's row and day for the Expéditions page. A trip started before they were kept is skipped. */
	private function recordTrip($outcome, array $state, $endedAt, $figures, $reportId)
	{
		if ($figures === null)
		{
			return;
		}
		try
		{
			ExpeditionLog::record(array(
				'owner'				=> $this->_fleet['fleet_owner'],
				'universe'			=> $this->_fleet['fleet_universe'],
				'fleet_id'			=> $this->_fleet['fleet_id'],
				'ended_at'			=> $endedAt,
				'galaxy'			=> $this->_fleet['fleet_end_galaxy'],
				'system'			=> $this->_fleet['fleet_end_system'],
				'hours'				=> $this->hours,
				'hours_played'		=> $state['hour'],
				'outcome'			=> $outcome,
				'treasures_spotted'	=> count(array_filter($this->bigFinds)),
				'treasures_kept'	=> count(ExpeditionRules::bigFindsKept($this->bigFinds, $outcome)),
				'report_id'			=> $reportId,
			), $figures);
		}
		catch (\Throwable $e)
		{
			// The page's statistics never stop a fleet.
			error_log('[Expedition] trip log failed: '.$e->getMessage());
		}
	}

	/**
	 * For the Expéditions page, a fleet on expedition: hours of the hold, hours already played, when
	 * the next one is played (or the goal paid) and the journal so far.
	 *
	 * @return array{hours: int, played: int, next: int, lines: string[], treasures: int}
	 */
	public static function progress(array $fleet)
	{
		$fleetArray	= FleetFunctions::unserialize($fleet['fleet_array']);
		$hours		= ExpeditionRules::holdHours(
			$fleet['fleet_end_stay'] - $fleet['fleet_start_time'],
			Config::get($fleet['fleet_universe'])->halt_speed,
			!empty($fleetArray[232]),
			ExpeditionConfig::load((int) $fleet['fleet_universe'])
		);
		$state		= json_decode((string) ($fleet['fleet_expedition_state'] ?? ''), true);
		$played		= is_array($state) ? (int) $state['hour'] : 0;
		return array(
			'hours'		=> $hours,
			'played'	=> $played,
			'next'		=> $played < $hours
				? ExpeditionRules::hourEventTime($fleet['fleet_start_time'], $fleet['fleet_end_stay'], $hours, $played + 1, $fleet['fleet_id'])
				: (int) $fleet['fleet_end_stay'],
			'lines'		=> is_array($state) ? $state['lines'] : array(),
			'treasures'	=> is_array($state) ? count(array_filter($state['bigFinds'])) : 0,
		);
	}

	/**
	 * A fleet called back during the hold, after at least one hour was played: its journal so far
	 * becomes its report (nothing is found, a spotted treasure is lost) and the trip is counted on the
	 * Expéditions page. The recall itself (FleetFunctions::SendFleetBack) sends the fleet home.
	 */
	public static function recordRecall(array $fleet)
	{
		$state	= json_decode((string) ($fleet['fleet_expedition_state'] ?? ''), true);
		if (!is_array($state) || empty($state['hour']) || !isset($state['fleetBefore'], $state['holdBefore']))
		{
			return;
		}
		$mission	= new self($fleet);
		$mission->loadSettings();
		$mission->lines		= $state['lines'];
		$mission->bigFinds	= array_map('boolval', $state['bigFinds']);
		$mission->usedLines	= $state['usedLines'] ?? array();
		$mission->lastFight	= $state['lastFight'] ?? null;
		$mission->metPirates	= !empty($state['metPirates']);
		$mission->currentHour	= (int) $state['hour'];
		$mission->lines[]	= $mission->LNG['sys_expe_recalled'];
		if (!empty(array_filter($mission->bigFinds)))
		{
			$mission->lines[]	= $mission->pickLine('sys_expe_big_find_lost_');
		}
		$figures	= $mission->tripFigures($state, false);
		array_unshift($mission->lines, $mission->balanceText(self::metalBalance($figures, $state['holdBefore'], $mission->cargo())));

		$now	= defined('TIMESTAMP') ? TIMESTAMP : time();
		PlayerUtil::sendMessage($fleet['fleet_owner'], 0, $mission->LNG['sys_mess_tower'], 15,
			$mission->LNG['sys_expe_report'], implode('<br><br>', $mission->lines), $now, NULL, 1, $fleet['fleet_universe']);
		$mission->recordTrip(ExpeditionRules::OUTCOME_RECALLED, $state, $now, $figures, (int) Database::get()->lastInsertId());
	}

	/** Apply the detour even on the last tick, when no hold time remains. */
	private function endHoldAt($leave, $detour = 0)
	{
		$plannedStay	= $this->_fleet['fleet_end_stay'];
		$leave			= (int) min($plannedStay, $leave);
		if ($leave >= $plannedStay && !$detour)
		{
			return;
		}
		$this->UpdateFleet('fleet_end_time', $this->_fleet['fleet_end_time'] - ($plannedStay - $leave) + $detour);
		$this->UpdateFleet('fleet_end_stay', $leave);
	}

	/** Split incidents between ion storms, navigation faults and spoiled supplies. */
	public static function incidentKind($roll)
	{
		if ($roll <= 10)
		{
			return 1;
		}
		return $roll <= 16 ? 2 : 3;
	}

	private function pirateEncounter($hour)
	{
		global $pricelist;

		$fleetArray	= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$corsair	= $this->corsairOpponent();
		if ($corsair !== null)
		{
			// The Corsair never takes a ransom: its Corvettes against the fleet.
			$percent	= ExpeditionCorsair::rollSize();
			list($units)	= self::prepareCombatUnits($fleetArray, $this->db, $pricelist, $percent, 'swarm');
			$verdict	= $this->fight($hour, $units, ExpeditionCorsair::fleet($units, $pricelist, $percent), $percent, $corsair);
			if ($verdict !== ExpeditionRules::VERDICT_SKIPPED) {
				$this->metPirates = true;
			}
			return $verdict;
		}
		$ownerPoints	= $this->ownerFleetPoints($fleetArray);
		$percent	= ExpeditionPirateFleet::rollSize($ownerPoints);
		$template	= ExpeditionPirateFleet::rollTemplate($ownerPoints, $percent);
		// Scale only the budget. The rolled size still determines the template, techs and ransom.
		$budgetPercent = $percent * $this->cfg['pirate_budget_pct'] / 100;
		list($units, $pirates)	= self::prepareCombatUnits($fleetArray, $this->db, $pricelist, $budgetPercent, $template);

		$cargo	= $this->cargo();
		$carried = array_sum($cargo);
		$demand = ExpeditionRules::bribeDemand($pirates, $pricelist, $this->cfg, $carried);
		if (ExpeditionRules::canBribe($percent) && ExpeditionRules::bribeAccepted($carried, $demand, null, $this->cfg))
		{
			$this->setCargo(ExpeditionRules::takeFromCargo($cargo, $demand));
			$story	= $this->pickLine('sys_expe_bribe_');
			$this->addLine($hour, $story === ''
				? sprintf($this->LNG['sys_expe_bribe'], pretty_number($demand))
				: $story.' '.sprintf($this->LNG['sys_expe_bribe_paid'], pretty_number($demand)));
			$this->metPirates	= true;
			$this->lastFight	= array('hour' => $hour, 'kind' => 'ransom');
			return ExpeditionRules::VERDICT_BRIBED;
		}

		$verdict	= $this->fight($hour, $units, $pirates, $percent);
		if ($verdict !== ExpeditionRules::VERDICT_SKIPPED) {
			$this->metPirates = true;
		}
		return $verdict;
	}

	/** The Corsair account, when this pirate encounter is the Corsair; never for the Corsair's own fleets. */
	private function corsairOpponent()
	{
		require_once 'includes/classes/ExpeditionCorsair.class.php';
		if (!empty($this->senderUser['is_corsair']) || !ExpeditionCorsair::rolled($this->cfg)) {
			return null;
		}
		return ExpeditionCorsair::account((int) $this->_fleet['fleet_universe']);
	}

	/** A pirate (or Corsair, $corsair its account) line of the given pool, else the common one. */
	private function fightLine($pool, $corsair)
	{
		$line	= $corsair !== null ? $this->pickLine('sys_expe_corsair_'.$pool.'_') : '';
		return $line !== '' ? $line : $this->verdictLine($pool);
	}

	private function fight($hour, array $units, array $pirates, $percent, $corsair = null)
	{
		global $pricelist;
		$LNG	= $this->LNG;

		$messageHTML	= <<<HTML
			<div class="raportMessage">
				<table>
					<tr>
						<td colspan="2"><a href="CombatReport.php?raport=%s" target="_blank"><span class="%s">%s %s (%s)</span></a></td>
					</tr>
					<tr>
						<td>%s</td><td><span class="%s">%s: %s</span>&nbsp;<span class="%s">%s: %s</span></td>
					</tr>
					<tr>
						<td>%s</td><td><span>%s:&nbsp;<span class="raportSteal element901">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="raportSteal element902">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="raportSteal element903">%s</span></span></td>
					</tr>
					<tr>
						<td>%s</td><td><span>%s:&nbsp;<span class="raportDebris element901">%s</span>&nbsp;</span><span>%s:&nbsp;<span class="raportDebris element902">%s</span></span></td>
					</tr>
				</table>
			</div>
HTML;
		//Minize HTML
		$messageHTML	= str_replace(array("\n", "\t", "\r"), "", $messageHTML);

		$usedBefore = $this->usedLines;
		if ($corsair !== null)
		{
			$Message	= $this->pickLine('sys_expe_corsair_');
		}
		elseif ($percent <= 25)
		{
			$Message	= $this->pickLine('sys_expe_attack_1_1_');
		}
		elseif ($percent <= 75)
		{
			$Message	= $this->pickLine('sys_expe_attack_1_2_');
		}
		else
		{
			$Message	= $this->pickLine('sys_expe_attack_1_3_');
		}

		// Pirates fight with the player's own technologies; the Corsair with its account's.
		$techs		= $corsair ?? $this->senderUser;
		$targetData	= array(
			'id'			=> $corsair !== null ? (int) $corsair['id'] : 0,
			'username'		=> $corsair !== null ? $corsair['username'] : $LNG['sys_expe_attackname_1'],
			'military_tech'	=> $techs['military_tech'],
			'defence_tech'	=> $techs['defence_tech'],
			'shield_tech'	=> $techs['shield_tech'],
			'rpg_amiral'	=> 0,
			'dm_defensive'	=> 0,
			'dm_attack' 	=> 0
		);

		$fleetID	= $this->_fleet['fleet_id'];

		$fleetAttack	= array();
		$fleetAttack[$fleetID]['fleetDetail']		= $this->_fleet;
		$fleetAttack[$fleetID]['player']			= $this->senderUser;
		$fleetAttack[$fleetID]['player']['factor']	= getFactors($this->senderUser, 'attack', $this->_fleet['fleet_start_time']);
		$fleetAttack[$fleetID]['unit']				= $units;

		$fleetDefend	= array();
		$fleetDefend[0]['fleetDetail'] = array(
			'fleet_start_galaxy'		=> $this->_fleet['fleet_end_galaxy'],
			'fleet_start_system'		=> $this->_fleet['fleet_end_system'],
			'fleet_start_planet'		=> $this->_fleet['fleet_end_planet'],
			'fleet_start_type'			=> 1,
			'fleet_end_galaxy'			=> $this->_fleet['fleet_end_galaxy'],
			'fleet_end_system'			=> $this->_fleet['fleet_end_system'],
			'fleet_end_planet'			=> $this->_fleet['fleet_end_planet'],
			'fleet_end_type'			=> 1,
			'fleet_resource_metal'		=> 0,
			'fleet_resource_crystal'	=> 0,
			'fleet_resource_deuterium'	=> 0
		);
		$fleetDefend[0]['player']			= $targetData;
		$fleetDefend[0]['player']['factor']	= $corsair !== null
			? getFactors($corsair, 'attack', $this->_fleet['fleet_start_time'])
			: $fleetAttack[$fleetID]['player']['factor'];
		// Pirate ships never carry other ships.
		$fleetDefend[0]['unit']				= $pirates;

		require_once 'includes/classes/missions/functions/calculateAttack.php';
		$combatResult = calculateAttack($fleetAttack, $fleetDefend, $this->config->Fleet_Cdr, $this->config->Defs_Cdr, null, 'expedition');
		if ($combatResult === null) {
			$this->usedLines = $usedBefore;
			return ExpeditionRules::VERDICT_SKIPPED;
		}

		// The escape guarantee uses only the ships that entered this fight.
		$engaged = $this->ownShips(FleetFunctions::unserialize($this->_fleet['fleet_array']));
		$survivors = $this->ownShips($fleetAttack[$fleetID]['unit']);
		$evacuation = ExpeditionRules::escapeFleet($engaged, $survivors, $pricelist);
		$escaping = $evacuation !== null;
		$survivors = $evacuation ?? $survivors;
		$this->noteLosses($engaged, $survivors);

		// Losses since the launch, in value: several costly fights add up to the retreat threshold.
		$lossShare	= $this->sentPoints > 0 ? 1 - ExpeditionRules::fleetPoints($survivors, $pricelist) / $this->sentPoints : 1;
		$verdict = $escaping && $survivors
			? ExpeditionRules::VERDICT_HOME
			: ExpeditionRules::fightVerdict($combatResult['won'], $lossShare, array_sum($survivors), $this->cfg, null, $hour >= $this->hours);
		if ($verdict === ExpeditionRules::VERDICT_CONTINUE_NO_RECOVERY)
		{
			$this->noRecovery	= true;
			$verdict			= ExpeditionRules::VERDICT_CONTINUE;
		}
		if ($verdict === ExpeditionRules::VERDICT_CONTINUE)
		{
			$this->lastFight	= array('hour' => $hour, 'kind' => $lossShare < self::COSTLY_FIGHT_SHARE ? 'clean' : 'costly');
		}

		$stealResource	= array(901 => 0, 902 => 0, 903 => 0);
		// The report shows the debris of the fight; the salvage loads a share and the rest is lost.
		$debris		= array(
			901	=> $combatResult['debris']['attacker'][901] + $combatResult['debris']['defender'][901],
			902	=> $combatResult['debris']['attacker'][902] + $combatResult['debris']['defender'][902],
		);
		if ($verdict === ExpeditionRules::VERDICT_DESTROYED)
		{
			$this->KillFleet();
		}
		else
		{
			$this->UpdateFleet('fleet_array', self::packFleet($survivors));
			$this->UpdateFleet('fleet_amount', array_sum($survivors));

			// Cargo on destroyed ships is lost; a share of the debris fills what is left of the hold.
			$capacity	= $this->capacity($survivors);
			$cargo		= ExpeditionRules::fitCargo($this->cargo(), $capacity - $this->_fleet['fleet_resource_darkmatter']);
			$stealResource	= ExpeditionRules::salvage(
				$capacity - array_sum($cargo) - $this->_fleet['fleet_resource_darkmatter'],
				$debris,
				$this->cfg,
				null,
				$escaping
			);
			$this->setCargo(array(
				901	=> $cargo[901] + $stealResource[901],
				902	=> $cargo[902] + $stealResource[902],
				903	=> $cargo[903],
			));
		}

		require_once('includes/classes/missions/functions/GenerateReport.php');
		require_once 'includes/classes/CombatReportCodec.class.php';

		$reportInfo	= array(
			'thisFleet'				=> $this->_fleet,
			'debris'				=> $debris,
			'stealResource'			=> $stealResource,
			'moonChance'			=> 0,
			'moonDestroy'			=> false,
			'moonName'				=> NULL,
			'moonDestroyChance'		=> NULL,
			'moonDestroySuccess'	=> NULL,
			'fleetDestroyChance'	=> NULL,
			'fleetDestroySuccess'	=> NULL,
		);

		$reportData	= GenerateReport($combatResult, $reportInfo);
		$reportID	= md5(uniqid('', true).TIMESTAMP);
		$fightTime	= $this->hourTime($hour);

		$sql		= "INSERT INTO %%RW%% SET
		rid			= :reportId,
		raport		= :reportData,
		time		= :time,
		attacker	= :attacker;";

		Database::get()->insert($sql, array(
			':reportId'		=> $reportID,
			':reportData'	=> CombatReportCodec::encode($reportData),
			':time'			=> $fightTime,
			':attacker'		=> $this->_fleet['fleet_owner'],
		));
		$this->recordInBattleHall($reportID, $fightTime, $combatResult, $targetData);

		switch($combatResult['won'])
		{
			case "a":
				$attackClass	= 'raportWin';
				$defendClass	= 'raportLose';
			break;
			case "r":
				$attackClass	= 'raportLose';
				$defendClass	= 'raportWin';
			break;
			default:
				$attackClass	= 'raportDraw';
				$defendClass	= 'raportDraw';
			break;
		}

		$reportMessage	= function ($titleClass) use ($messageHTML, $reportID, $attackClass, $defendClass, $LNG, $combatResult, $stealResource, $debris) {
			return sprintf($messageHTML,
			$reportID,
			$titleClass,
			$LNG['sys_mess_attack_report'],
			sprintf(
				$LNG['sys_adress_planet'],
				$this->_fleet['fleet_end_galaxy'],
				$this->_fleet['fleet_end_system'],
				$this->_fleet['fleet_end_planet']
			),
			$LNG['type_planet_short_'.$this->_fleet['fleet_end_type']],
			$LNG['sys_lost'],
			$attackClass,
			$LNG['sys_attack_attacker_pos'], pretty_number($combatResult['unitLost']['attacker']),
			$defendClass,
			$LNG['sys_attack_defender_pos'], pretty_number($combatResult['unitLost']['defender']),
			$LNG['sys_gain'],
			$LNG['tech'][901], pretty_number($stealResource[901]),
			$LNG['tech'][902], pretty_number($stealResource[902]),
			$LNG['tech'][903], pretty_number($stealResource[903]),
			$LNG['sys_debris'],
			$LNG['tech'][901], pretty_number($debris[901]),
			$LNG['tech'][902], pretty_number($debris[902])
			);
		};

		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], 3,
			$LNG['sys_mess_attack_report'], $reportMessage($attackClass), $fightTime);
		if ($corsair !== null)
		{
			PlayerUtil::sendMessage($corsair['id'], 0, $LNG['sys_mess_tower'], 3,
				$LNG['sys_mess_attack_report'], $reportMessage($defendClass), $fightTime);
		}

		if ($verdict === ExpeditionRules::VERDICT_CONTINUE)
		{
			$outcome	= ($corsair !== null ? $this->pickLine('sys_expe_corsair_continue_') : '') ?: $LNG['sys_expe_fight_continue'];
		}
		elseif ($verdict === ExpeditionRules::VERDICT_DESTROYED)
		{
			$outcome	= $this->fightLine('destroyed', $corsair);
		}
		elseif ($escaping && (!empty($survivors[202]) || !empty($survivors[203])))
		{
			$outcome = $this->verdictLine('escape');
		}
		elseif ($combatResult['won'] === 'a')
		{
			$outcome	= $this->fightLine('costly', $corsair);
		}
		else
		{
			$outcome	= $this->fightLine('retreat', $corsair);
		}
		// Own losses in metal equivalent, the debris loaded and the combat report.
		$lostValue	= ExpeditionLog::metalEquivalent(ExpeditionLog::tripFigures(
			$engaged,
			$verdict === ExpeditionRules::VERDICT_DESTROYED ? array() : $survivors,
			array(),
			array(),
			$pricelist
		)['lost']);
		$this->addLine($hour, $Message.' '.$outcome.'<br>'.sprintf($LNG['sys_expe_fight_figures'],
			pretty_number($lostValue), pretty_number(array_sum($stealResource)), $reportID));

		return $verdict;
	}

	/** The Hall of Fame lists expedition fights with the lair ones: the player against the pirates. */
	private function recordInBattleHall($reportID, $fightTime, array $combatResult, array $pirates)
	{
		require_once 'includes/classes/BattleHall.class.php';
		$db = Database::get();

		$db->insert('INSERT INTO %%TOPKB%% SET
		units		= :units,
		rid			= :reportId,
		time		= :time,
		universe	= :universe,
		result		= :result,
		category	= :category,
		kind		= :kind;', array(
			':units'	=> $combatResult['unitLost']['attacker'] + $combatResult['unitLost']['defender'],
			':reportId'	=> $reportID,
			':time'		=> $fightTime,
			':universe'	=> $this->_fleet['fleet_universe'],
			':result'	=> $combatResult['won'],
			':category'	=> BattleHall::pveCategory(!empty($this->senderUser['class_corsair'])),
			':kind'		=> BattleHall::KIND_EXPEDITION,
		));

		$sides = array(
			BattleHall::ROLE_ATTACKER	=> array($this->_fleet['fleet_owner'], $this->senderUser['username']),
			BattleHall::ROLE_DEFENDER	=> array($pirates['id'], $pirates['username']),
		);
		foreach ($sides as $role => list($userID, $userName)) {
			$db->insert('INSERT INTO %%TOPKB_USERS%% SET
			rid			= :reportId,
			role		= :userRole,
			username	= :username,
			uid			= :userId;', array(
				':reportId'	=> $reportID,
				':userRole'	=> $role,
				':username'	=> $userName,
				':userId'	=> $userID,
			));
		}
	}

	/** An hour without pirates: a small find or a flavour line first, then a loaded hold may be robbed. */
	private function carryOn($hour, $event)
	{
		if ($event === ExpeditionRules::EVENT_MINOR_FIND)
		{
			$this->minorFind($hour);
		}
		elseif ($event === ExpeditionRules::EVENT_FLAVOUR)
		{
			$this->addLine($hour, $this->pickLine('sys_expe_flavour_'));
		}
		elseif ($event === ExpeditionRules::EVENT_MINES)
		{
			$this->minefield($hour);
		}
		elseif ($event === ExpeditionRules::EVENT_NEBULA)
		{
			$this->nebula[$hour]	= true;
			$this->addLine($hour, $this->pickLine('sys_expe_nebula_'));
		}
		elseif ($event === ExpeditionRules::EVENT_CURRENT)
		{
			$flight	= max(0, $this->_fleet['fleet_end_time'] - $this->_fleet['fleet_end_stay']);
			$gain	= (int) round($flight * mt_rand(ExpeditionRules::CURRENT_GAIN_MIN, ExpeditionRules::CURRENT_GAIN_MAX) / 100);
			$this->lastHour	= array('current' => $gain);
			$this->addLine($hour, $this->pickLine('sys_expe_current_').' '.sprintf($this->LNG['sys_expe_current_gain'], gmdate('H:i:s', $gain)));
		}
		elseif ($event === ExpeditionRules::EVENT_TOW || $event === ExpeditionRules::EVENT_CONVOY)
		{
			list($min, $max)	= $event === ExpeditionRules::EVENT_TOW ? ExpeditionRules::TOW_DELAY : ExpeditionRules::CONVOY_DELAY;
			$delay	= mt_rand($min, $max);
			$this->lastHour	= array($event => $delay);
			$this->addLine($hour, $this->pickLine('sys_expe_'.$event.'_').' '.sprintf($this->LNG['sys_expe_'.$event.'_delay'], gmdate('H:i:s', $delay)));
		}
		if ($this->cfg['theft_chance_pct'] > 0)
		{
			$this->robbery($hour);
		}
	}

	/** A minefield destroys a few of the smallest ships; the hold keeps what still fits. */
	/** Adds the ships of $before missing from $after to the losses of the trip. */
	private function noteLosses(array $before, array $after)
	{
		if ($this->shipsLost === null)
		{
			return;
		}
		foreach ($before as $shipId => $amount)
		{
			$gone	= $amount - ($after[$shipId] ?? 0);
			if ($gone > 0)
			{
				$this->shipsLost[$shipId]	= ($this->shipsLost[$shipId] ?? 0) + $gone;
			}
		}
	}

	private function minefield($hour)
	{
		global $pricelist;
		$fleetArray	= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$lost		= ExpeditionRules::minefieldLosses($this->ownShips($fleetArray), $pricelist,
			mt_rand((int) (ExpeditionRules::MINES_LOSS_MIN * 1000), (int) (ExpeditionRules::MINES_LOSS_MAX * 1000)) / 1000);
		if (empty($lost))
		{
			// A lone ship slips through.
			$this->addLine($hour, $this->pickLine('sys_expe_calm_'));
			return;
		}
		$names	= array();
		$this->noteLosses($lost, array());
		foreach ($lost as $shipId => $amount)
		{
			$fleetArray[$shipId]	-= $amount;
			if ($fleetArray[$shipId] <= 0)
			{
				unset($fleetArray[$shipId]);
			}
			$names[]	= pretty_number($amount).' '.$this->LNG['tech'][$shipId];
		}
		$this->UpdateFleet('fleet_array', self::packFleet($fleetArray));
		$this->UpdateFleet('fleet_amount', array_sum($fleetArray));
		$cargo	= $this->cargo();
		$room	= max(0, $this->capacity($fleetArray) - $this->_fleet['fleet_resource_darkmatter']);
		if (array_sum($cargo) > $room)
		{
			$keep	= $room / array_sum($cargo);
			$this->setCargo(array_map(function ($carried) use ($keep) { return floor($carried * $keep); }, $cargo));
		}
		$this->addLine($hour, $this->pickLine('sys_expe_mines_').' '.sprintf($this->LNG['sys_expe_mines_lost'], implode(', ', $names)));
	}

	/** A small find goes straight into the free hold: it can be robbed, and it is lost with the fleet. */
	private function minorFind($hour)
	{
		$fleetArray	= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$cargo		= $this->cargo();
		$freeCargo	= $this->capacity($fleetArray) - array_sum($cargo) - $this->_fleet['fleet_resource_darkmatter'];
		$found		= ExpeditionRules::minorFind(ExpeditionRules::effectiveFleetPoints($this->fleetValue(), $this->cfg), $freeCargo, null, $this->cfg);
		if (array_sum($found) <= 0)
		{
			$this->addLine($hour, $this->pickLine('sys_expe_minor_find_no_room_'));
			return;
		}

		foreach ($found as $resourceId => $amount)
		{
			$cargo[$resourceId]	+= $amount;
		}
		$this->setCargo($cargo);
		$resourceId	= key($found);
		$this->addLine($hour, sprintf($this->pickLine('sys_expe_minor_find_'),
			$this->LNG['tech'][$resourceId], pretty_number($found[$resourceId])));
	}

	/** At the end of each hour the fleet keeps going, the reward roll of that hour may turn out a big find. */
	private function spotBigFind($hour)
	{
		if (!ExpeditionRules::bigFindHappens(null, $this->cfg))
		{
			return;
		}
		$this->bigFinds[$hour]	= true;
		$this->addLine($hour, $this->pickLine('sys_expe_big_find_spotted_'));
	}

	private function robbery($hour)
	{
		$cargo		= $this->cargo();
		$capacity	= $this->capacity(FleetFunctions::unserialize($this->_fleet['fleet_array']));
		if (!ExpeditionRules::robberyHappens(array_sum($cargo), $capacity, null, $this->cfg))
		{
			return;
		}

		$share	= ExpeditionRules::robberyShare($this->cfg);
		$taken	= array_map(function ($carried) use ($share) {
			return floor($carried * $share);
		}, $cargo);
		$this->setCargo(array(
			901	=> $cargo[901] - $taken[901],
			902	=> $cargo[902] - $taken[902],
			903	=> $cargo[903] - $taken[903],
		));
		$this->addLine($hour, sprintf($this->LNG['sys_expe_robbery'], pretty_number(array_sum($taken))));
	}

	/** @param array<int, bool> $bigFinds hour => big find spotted, kept because the trip reached the goal */
	private function rewards(array $bigFinds = array())
	{
		global $pricelist, $resource;
		$LNG	= $this->LNG;

		$fleetArray	= FleetFunctions::unserialize($this->_fleet['fleet_array']);
		$fleetPoints	= ExpeditionRules::fleetPoints($fleetArray, $pricelist);
		$rewardPoints	= ExpeditionRules::effectiveFleetPoints($fleetPoints, $this->cfg);
		$rollBudget	= ExpeditionRules::rollBudget($rewardPoints / 10, $this->hours, $this->cfg);
		$maxTier	= ExpeditionRules::maxTier(
			$this->senderUser[$resource[140] ?? 'exploration_radar'] ?? 0,
			$this->senderUser[$resource[142] ?? 'quantum_radar'] ?? 0
		);
		$maxTier	= ExpeditionRules::reachableTier($maxTier, function ($shipId) {
			global $requeriments, $resource;
			foreach ($requeriments[$shipId] ?? array() as $requireId => $level) {
				if ((int) ($this->senderUser[$resource[$requireId] ?? ''] ?? 0) < $level) {
					return false;
				}
			}
			return true;
		});

		// Hidden recovery: what the fights cost, paid with the last roll when it finds ships.
		$lostPoints	= max(0, $this->sentPoints - ExpeditionRules::fleetPoints($this->ownShips($fleetArray), $pricelist));
		$recovered	= array();

		$ships		= array();
		$resources	= array(901 => 0, 902 => 0, 903 => 0);
		// Largest find of the trip (0 small, 1 medium, 2 large or big find): it picks the report's line.
		$findBand	= -1;
		// The universe multiplier applies to ship finds only. Only Explorateur raises the cap.
		$findMultiplier = $this->shipFindMultiplier * $this->cfg['ship_budget_pct'] / 100;
		for ($roll = 1; $roll <= $this->hours; $roll++)
		{
			$kind	= empty($bigFinds[$roll]) ? ExpeditionRules::rewardKind(mt_rand(1, 100), $this->cfg) : ExpeditionRules::REWARD_BIG_FIND;
			if (!empty($this->nebula[$roll]) && empty($bigFinds[$roll]))
			{
				// The nebula blinded this hour's search.
				$kind	= 'nebula';
			}
			if ($roll === $this->hours && $lostPoints > 0 && !$this->noRecovery
				&& ($kind === ExpeditionRules::REWARD_SHIPS || $kind === ExpeditionRules::REWARD_BIG_FIND))
			{
				$recovered	= ExpeditionRules::findShips(ExpeditionRules::recoveryBudget($lostPoints), $maxTier, $pricelist);
			}
			switch($kind)
			{
				case ExpeditionRules::REWARD_BIG_FIND:
					$found	= ExpeditionRules::findShips(
						floor(ExpeditionRules::bigFindBudget($rewardPoints, $this->cfg) * $findMultiplier),
						$maxTier,
						$pricelist
					);
					foreach ($found as $shipId => $amount)
					{
						$ships[$shipId]	= ($ships[$shipId] ?? 0) + $amount;
					}
					$findBand	= $found ? 2 : $findBand;
				break;
				case ExpeditionRules::REWARD_SHIPS:
					// Small, medium or large find.
					$band	= ExpeditionRules::shipBand();
					$found	= ExpeditionRules::findShips(ExpeditionRules::shipBudget($rollBudget * $findMultiplier, null, $band), $maxTier, $pricelist);
					foreach ($found as $shipId => $amount)
					{
						$ships[$shipId]	= ($ships[$shipId] ?? 0) + $amount;
					}
					$findBand	= $found ? max($findBand, $band) : $findBand;
				break;
				case ExpeditionRules::REWARD_RESOURCES:
					foreach (ExpeditionRules::findResources($rollBudget) as $resourceId => $amount)
					{
						$resources[$resourceId]	+= $amount;
					}
				break;
				// A nebula hour or an empty search finds nothing.
			}
		}
		// The report shows the totals only (resources loaded, ships recovered), not each search.

		// Each kind of reward is capped at a share of the fleet's points (15 % by default); resources also
		// need free cargo.
		// The last hour's towed ships and convoy payment count inside the caps below.
		$towed	= !empty($this->lastHour['tow']);
		if ($towed)
		{
			// The report announced a towed hull: at least one Essaim comes home with the fleet.
			$tow	= ExpeditionRules::findShips(ExpeditionRules::TOW_SHARE * $rewardPoints, $maxTier, $pricelist) ?: array(ExpeditionRules::SHIP_LADDER[1] => 1);
			foreach ($tow as $shipId => $amount)
			{
				$ships[$shipId]	= ($ships[$shipId] ?? 0) + $amount;
			}
		}
		if (!empty($this->lastHour['convoy']))
		{
			foreach (ExpeditionRules::convoyPayment(ExpeditionRules::CONVOY_SHARE * $rewardPoints) as $resourceId => $amount)
			{
				$resources[$resourceId]	+= $amount;
			}
		}
		$cap		= ExpeditionRules::rewardCap($this->cfg) * $rewardPoints;
		$cargo		= $this->cargo();
		$freeCargo	= $this->capacity($fleetArray) - array_sum($cargo) - $this->_fleet['fleet_resource_darkmatter'];
		$resources	= ExpeditionRules::capResources($resources, min($cap, $freeCargo));
		$ships		= ExpeditionRules::capShips($ships, $pricelist, ExpeditionRules::rewardCap($this->cfg) * $rewardPoints * $this->shipFindMultiplier);
		// Towed hulls and the recovery after fights are not finds: they get no find line.
		$searched	= !empty($ships) && $findBand >= 0;
		if ($towed && empty($ships))
		{
			$ships	= array(ExpeditionRules::SHIP_LADDER[1] => 1);
		}
		// The recovery is not capped: it only gives back part of what was lost.
		foreach ($recovered as $shipId => $amount)
		{
			$ships[$shipId]	= ($ships[$shipId] ?? 0) + $amount;
		}

		if (array_sum($resources) > 0)
		{
			$this->setCargo(array(
				901	=> $cargo[901] + $resources[901],
				902	=> $cargo[902] + $resources[902],
				903	=> $cargo[903] + $resources[903],
			));
			$this->lines[]	= sprintf($LNG['sys_expe_found_resources'],
				$LNG['tech'][901], pretty_number($resources[901]),
				$LNG['tech'][902], pretty_number($resources[902]),
				$LNG['tech'][903], pretty_number($resources[903])
			);
		}

		$line	= '';
		if ($searched)
		{
			$line	= $this->pickLine('sys_expe_ships_found_'.($findBand + 1).'_');
		}
		elseif (empty($ships) && array_sum($resources) <= 0)
		{
			$line	= $this->pickLine('sys_expe_ships_found_none_');
		}
		if ($line !== '')
		{
			$this->lines[]	= $line;
		}

		if (!empty($ships))
		{
			$foundText	= $LNG['sys_expe_found_ships_total'];
			foreach ($ships as $shipId => $amount)
			{
				$fleetArray[$shipId]	= ($fleetArray[$shipId] ?? 0) + $amount;
				$foundText			   .= '<br>'.$LNG['tech'][$shipId].': '.pretty_number($amount);
			}
			$this->UpdateFleet('fleet_array', self::packFleet($fleetArray));
			$this->UpdateFleet('fleet_amount', array_sum($fleetArray));
			$this->lines[]	= $foundText;
		}
	}

	/** Points (metal + crystal + deuterium) of the fleet's ships now. */
	private function fleetValue()
	{
		global $pricelist;

		return ExpeditionRules::fleetPoints(FleetFunctions::unserialize($this->_fleet['fleet_array']), $pricelist);
	}

	/**
	 * The report's first line: the trip's net balance (fuel paid at launch not counted), then what
	 * the ships and the hold each gained or lost. A losing trip always reads as a loss.
	 */
	private function balanceText(array $balance)
	{
		$LNG	= $this->LNG;
		$percent	= abs($balance['share']) * 100;
		$share		= pretty_number($percent, $percent < 1 ? 2 : 1);
		if ($balance['net'] > 0)
		{
			$text	= sprintf($LNG['sys_expe_balance_gain'], pretty_number($balance['net']), $share);
		}
		elseif ($balance['net'] < 0)
		{
			$text	= sprintf($LNG['sys_expe_balance_loss'], pretty_number(-$balance['net']), $share);
		}
		else
		{
			$text	= $LNG['sys_expe_balance_even'];
		}
		return $text.'<br>'.sprintf($LNG['sys_expe_balance_detail'],
			self::signed($balance['ships']), self::signed($balance['cargo']));
	}

	private static function signed($amount)
	{
		return ($amount > 0 ? '+' : ($amount < 0 ? '−' : '')).pretty_number(abs($amount));
	}

	/**
	 * The owner's fleet points from the last ranking update (every planet, moon and flying fleet),
	 * never below the points of the fleet sent: a player outside the ranking, or one whose fleet grew
	 * since the update, is judged at least on what flies.
	 */
	private function ownerFleetPoints(array $fleetArray)
	{
		global $pricelist;

		$sql	= "SELECT fleet_points FROM %%STATPOINTS%%
		WHERE `stat_type` = :type AND `id_owner` = :owner;";

		$ranked	= (float) $this->db->selectSingle($sql, array(
			':type'		=> 1,
			':owner'	=> $this->_fleet['fleet_owner']
		), 'fleet_points');
		$perPoint	= max(1, (int) $this->config->stat_settings);

		return max($ranked, $this->sentPoints / $perPoint, ExpeditionRules::fleetPoints($fleetArray, $pricelist) / $perPoint);
	}

	/**
	 * The expedition texts of language/fr/EXPEDITION.php, read once per run and added on top of the
	 * player's language: the expedition reports are written in French for everyone.
	 */
	public static function withExpeditionTexts($LNG)
	{
		if (self::$expeditionTexts === null)
		{
			self::$expeditionTexts	= (static function ($file) {
				$LNG	= array();
				if (is_file($file))
				{
					require $file;
				}
				return $LNG;
			})(__DIR__.'/../../../language/fr/EXPEDITION.php');
		}
		if ($LNG instanceof Language)
		{
			$LNG->addData(self::$expeditionTexts);
			return $LNG;
		}
		return array_replace((array) $LNG, self::$expeditionTexts);
	}

	/** A random line of pool $prefix (keys $prefix.'1' to $prefix.N), not yet used in this report while the pool lasts. */
	/** Verdict line of a pirate fight: one of its pool, else the fixed line. */
	private function verdictLine($outcome)
	{
		global $LNG;
		$line	= $this->pickLine('sys_expe_fight_'.$outcome.'_');
		return $line !== '' ? $line : $LNG['sys_expe_fight_'.$outcome];
	}

	private function pickLine($prefix)
	{
		if (!isset(self::$poolSizes[$prefix]))
		{
			for ($count = 0; isset($this->LNG[$prefix.($count + 1)]); $count++);
			self::$poolSizes[$prefix]	= $count;
		}
		$count	= self::$poolSizes[$prefix];
		if ($count === 0)
		{
			return '';
		}
		$free	= $this->fittingLines($prefix, array_diff(range(1, $count), $this->usedLines[$prefix] ?? array()));
		if (empty($free))
		{
			$this->usedLines[$prefix]	= array();
			$free	= $this->fittingLines($prefix, range(1, $count)) ?: range(1, $count);
		}
		$number	= $free[mt_rand(0, count($free) - 1)];
		$this->usedLines[$prefix][]	= $number;
		return $this->LNG[$prefix.$number];
	}

	/** The lines whose conditions (sys_expe_line_tags) hold in this trip right now. */
	private function fittingLines($prefix, array $numbers)
	{
		$tags	= $this->LNG['sys_expe_line_tags'] ?? array();
		return array_values(array_filter($numbers, function ($number) use ($prefix, $tags) {
			foreach ($tags[$prefix.$number] ?? array() as $tag)
			{
				if (!$this->conditionHolds($tag))
				{
					return false;
				}
			}
			return true;
		}));
	}

	private function conditionHolds($tag)
	{
		switch ($tag)
		{
			case 'pirates_none':
				return !$this->metPirates;
			case 'pirates_met':
				return $this->metPirates;
			case 'hold_empty':
				return array_sum($this->cargo()) <= 0;
			case 'hold_loaded':
				return array_sum($this->cargo()) > 0;
			case 'treasure_spotted':
				return !empty(array_filter($this->bigFinds));
			case 'not_first_hour':
				return $this->currentHour > 1;
			case 'several_ships':
				return array_sum($this->ownShips(FleetFunctions::unserialize($this->_fleet['fleet_array']))) > 1;
		}
		return true;
	}

	/** A calm hour: shortly after a pirate encounter or with a treasure waiting, sometimes a line about it. */
	private function calmPool($hour)
	{
		if ($this->lastFight !== null)
		{
			$share	= self::AFTER_FIGHT_SHARE[$hour - $this->lastFight['hour']] ?? 0;
			$pool	= 'sys_expe_calm_after_'.$this->lastFight['kind'].'_';
			if ($share > 0 && isset($this->LNG[$pool.'1']) && mt_rand(1, 100) <= $share)
			{
				return $pool;
			}
		}
		if (!empty(array_filter($this->bigFinds)) && isset($this->LNG['sys_expe_calm_treasure_1']) && mt_rand(1, 100) <= self::TREASURE_CALM_SHARE)
		{
			return 'sys_expe_calm_treasure_';
		}
		return 'sys_expe_calm_';
	}

	private function addLine($hour, $text)
	{
		$this->lines[]	= sprintf($this->LNG['sys_expe_hour'], $hour, $text);
	}

	/** When the event of hour $hour of the hold is played. */
	private function hourTime($hour)
	{
		return ExpeditionRules::hourEventTime($this->_fleet['fleet_start_time'], $this->_fleet['fleet_end_stay'],
			$this->hours, $hour, $this->_fleet['fleet_id']);
	}

	private function cargo()
	{
		return array(
			901	=> $this->_fleet['fleet_resource_metal'],
			902	=> $this->_fleet['fleet_resource_crystal'],
			903	=> $this->_fleet['fleet_resource_deuterium'],
		);
	}

	private function setCargo(array $cargo)
	{
		$this->UpdateFleet('fleet_resource_metal', $cargo[901]);
		$this->UpdateFleet('fleet_resource_crystal', $cargo[902]);
		$this->UpdateFleet('fleet_resource_deuterium', $cargo[903]);
	}

	private function capacity(array $ships)
	{
		global $pricelist;

		$classes	= array();
		foreach (array_keys($ships) as $shipId)
		{
			$classes[$shipId]	= $this->shipClass($shipId);
		}
		return ExpeditionRules::cargoCapacity($ships, $pricelist, $classes, $this->storageFactor);
	}

	/** The fleet's own ships among the combat units: carried ships and emptied containers left out. */
	private function ownShips(array $units)
	{
		$ships	= array();
		foreach (array_filter($units) as $shipId => $amount)
		{
			if ($this->shipClass($shipId) < 1000)
			{
				$ships[$shipId]	= $amount;
			}
		}
		return $ships;
	}

	private function shipClass($shipId)
	{
		if (!isset($this->shipClasses[$shipId]))
		{
			// The cached price list already holds the class of every unit: the table is only read without it.
			if (isset($GLOBALS['pricelist'][$shipId]['shipclass']))
			{
				$this->shipClasses[$shipId]	= (int) $GLOBALS['pricelist'][$shipId]['shipclass'];
			}
			else
			{
				$sql	= "SELECT shipclass FROM %%VARS%% WHERE elementID = :shipID;";
				$this->shipClasses[$shipId]	= (int) $this->db->selectSingle($sql, array(
					':shipID'	=> $shipId
				), 'shipclass');
			}
		}
		return $this->shipClasses[$shipId];
	}

	public static function packFleet(array $fleet)
	{
		$packed	= '';
		foreach ($fleet as $shipId => $amount)
		{
			if ($amount > 0)
			{
				$packed	.= $shipId.','.floatToString($amount).';';
			}
		}
		return $packed;
	}

	// The fleet lands: a short message lists what it brings home, ships and cargo.
	function ReturnEvent()
	{
		$LNG	= $this->getLanguage(NULL, $this->_fleet['fleet_owner']);
		$ships	= array();
		foreach (FleetFunctions::unserialize($this->_fleet['fleet_array']) as $shipId => $count)
		{
			$ships[]	= $LNG['tech'][$shipId].' ×'.pretty_number($count);
		}
		$cargo	= array();
		foreach (array(901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 921 => 'darkmatter') as $resourceId => $field)
		{
			if ($this->_fleet['fleet_resource_'.$field] > 0)
			{
				$cargo[]	= $LNG['tech'][$resourceId].' '.pretty_number($this->_fleet['fleet_resource_'.$field]);
			}
		}
		$lines	= array(sprintf($LNG['sys_expe_back_where'], $this->_fleet['fleet_start_galaxy'], $this->_fleet['fleet_start_system'],
			$this->_fleet['fleet_start_planet']), sprintf($LNG['sys_expe_back_ships'], implode(', ', $ships)));
		if ($cargo)
		{
			$lines[]	= sprintf($LNG['sys_expe_back_cargo'], implode(' · ', $cargo));
		}
		PlayerUtil::sendMessage($this->_fleet['fleet_owner'], 0, $LNG['sys_mess_tower'], MessageKind::FLEET_TYPE, $LNG['sys_mess_fleetback'],
			implode('<br>', $lines), $this->_fleet['fleet_end_time'], NULL, 1, $this->_fleet['fleet_universe'], MessageKind::BACK);
		$this->RestoreFleet();
	}
}
