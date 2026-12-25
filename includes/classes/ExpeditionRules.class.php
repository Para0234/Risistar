<?php

require_once __DIR__.'/ExpeditionConfig.class.php';

/**
 * Season 20 expedition rules: hourly loop, radar hold limit (option R), ship find ladder,
 * reward rolls, bribe, robbery and salvage.
 *
 * Numbers come from the roster study (REPORT.md section 4 with Updates 2 to 5).
 * Everything here is free of database access and globals. Random draws go through
 * $rand(min, max); random_int is used when none is given.
 *
 * The constants are the S20 defaults. Methods that use a tunable value take an optional
 * $cfg (ExpeditionConfig settings, missing keys fall back to the defaults); the mission and
 * the fleet pages pass ExpeditionConfig::load($universe) so the admin page applies at once.
 */
class ExpeditionRules
{
	const MAX_HOLD_HOURS = 6;
	// Hold the exploration radar allows at level 0; each level adds one hour, up to MAX_HOLD_HOURS.
	const RADAR_BASE_HOLD_HOURS = 2;

	// Incidents use a trip rate. Other events keep their hourly odds.
	const BLACK_HOLE_PER_MILLE = 0;
	const INCIDENT_PER_MILLE = 50;
	const PIRATES_PER_MILLE = 200;
	// A small find goes straight into the free hold; a flavour hour is one line of text, no effect.
	const MINOR_FIND_PER_MILLE = 100;
	const FLAVOUR_PER_MILLE = 80;
	// Rare hourly events: a minefield (a few of the smallest ships lost), a nebula (that hour's search finds nothing).
	const MINES_PER_MILLE = 5;
	const NEBULA_PER_MILLE = 5;
	// Chances (percent) in the last hour of the stay, when that hour has no other event.
	const CURRENT_PERCENT = 5;
	const TOW_PERCENT = 4;
	const CONVOY_PERCENT = 4;
	// The minefield destroys this share of the fleet's points, smallest ships first.
	const MINES_LOSS_MIN = 0.01;
	const MINES_LOSS_MAX = 0.03;
	// The current shortens the flight home by this share (percent).
	const CURRENT_GAIN_MIN = 10;
	const CURRENT_GAIN_MAX = 30;
	// The towed ships and the convoy's payment are each worth this share of the fleet's points,
	// inside the reward caps; both slow the flight home (seconds).
	const TOW_SHARE = 0.01;
	const CONVOY_SHARE = 0.01;
	const TOW_DELAY = array(900, 2700);
	const CONVOY_DELAY = array(900, 1800);

	const EVENT_BLACK_HOLE = 'black_hole';
	const EVENT_INCIDENT = 'incident';
	const EVENT_PIRATES = 'pirates';
	const EVENT_MINOR_FIND = 'minor_find';
	const EVENT_FLAVOUR = 'flavour';
	const EVENT_MINES = 'mines';
	const EVENT_NEBULA = 'nebula';
	const EVENT_CURRENT = 'current';
	const EVENT_TOW = 'tow';
	const EVENT_CONVOY = 'convoy';
	const EVENT_CONTINUE = 'continue';

	// A small find is worth this share of the fleet's current points, times a draw from 0.5 to 1.5.
	const MINOR_FIND_SHARE = 0.0015;

	// A reward roll is a big find with this chance (0.15 %): ships worth 10 % of the fleet's points,
	// announced when spotted during the hold and paid at the end of it, inside the usual reward cap.
	const BIG_FIND_CHANCE = 0.0015;
	const BIG_FIND_SHARE = 0.10;

	// How a trip ends.
	const OUTCOME_GOAL = 'goal';
	const OUTCOME_BLACK_HOLE = 'black_hole';
	const OUTCOME_INCIDENT = 'incident';
	const OUTCOME_HOME = 'home';
	const OUTCOME_DESTROYED = 'destroyed';
	// A fleet made mostly of capital ships breaks down without enough escort and turns back.
	const OUTCOME_BREAKDOWN = 'breakdown';
	/** The player called the fleet back during the hold (FleetFunctions::SendFleetBack). */
	const OUTCOME_RECALLED = 'recalled';

	// What a pirate encounter leaves the fleet to do.
	const VERDICT_SKIPPED = 'skipped';
	const VERDICT_BRIBED = 'bribed';
	const VERDICT_CONTINUE = 'continue';
	const VERDICT_CONTINUE_NO_RECOVERY = 'continue_no_recovery';
	const VERDICT_HOME = 'home';
	const VERDICT_DESTROYED = 'destroyed';

	// One reward roll per hour held, paid at the goal, out of 100. The other 15 find nothing.
	const REWARD_SHIPS_PERCENT = 85;
	const REWARD_RESOURCES_PERCENT = 0;

	const REWARD_SHIPS = 'ships';
	const REWARD_RESOURCES = 'resources';
	const REWARD_NOTHING = 'nothing';
	const REWARD_BIG_FIND = 'big_find';

	// Ships a find can bring, cheapest tier first. Tier 5 is the Pilonneur (245), never the Main Divine (253).
	const SHIP_LADDER = array(
		1 => 240, // Essaim
		2 => 242, // Frelon
		3 => 251, // Épervier
		4 => 252, // Mirage
		5 => 245, // Pilonneur
		6 => 246, // Mastodonte
		7 => 255, // Ragnarok
	);

	// Radar level that opens the Mastodonte (tier 6), the radar's last level. With the quantum radar it
	// also opens the Ragnarok (tier 7).
	const RAGNAROK_RADAR_LEVEL = 5;

	// Find budget multiplier m by hours held. The budget of each hourly roll is expedition points x m / hours.
	// OPBE, 200k points, Pilonneur / Viauldout / Croiseur / GT (45/30/15/10),
	// 50 % debris and x5 flight: keep the hourly balance close between 3 h and 6 h.
	const FIND_MULTIPLIER = array(1 => 0.600, 2 => 1.400, 3 => 2.300, 4 => 3.850, 5 => 5.800, 6 => 8.400);

	// A rung above the last whose budget buys a single ship gives it only this often.
	const SINGLE_SHIP_PERCENT = 50;
	// The lowest rung of the ladder (tier 1) takes a draw from 50 % to 100 % of the ships the budget left
	// can buy, instead of half: the budget is no longer half wasted when the top tier drawn is low.
	const LAST_RUNG_MIN = 0.5;
	const LAST_RUNG_MAX = 1.0;

	// Hidden recovery: a fleet that reaches its goal, with a last reward roll that finds ships, also brings
	// back ships worth a draw from 25 % to 100 % of the value it lost in fights (value at the launch minus
	// value at the goal), on the same ladder as the finds. Not capped, never paid on a retreat.
	const RECOVERY_MIN = 0.25;
	const RECOVERY_MAX = 1.0;

	// Capital breakdown: when capital ships are more than half of the fleet's value, each hour held may
	// end in a breakdown, with chance 30 % x ((share - 50 %) / 50 %)^3: 0.2 % an hour at 60 %, 6.5 % at
	// 80 %, 30 % for a fleet of capital ships only. The fleet turns back (no reward, no recovery) and
	// starts home at a minute drawn between the breakdown and the planned end of the hold.
	const BREAKDOWN_FROM_SHARE = 0.5;
	const BREAKDOWN_MAX_CHANCE = 0.3;
	const BREAKDOWN_POWER = 3;

	// Ships found, and resources found, are each capped at this share of the fleet's points.
	const REWARD_CAP = 0.15;

	// Progressive diminishing returns on expedition rewards past this fleet value (in M of M+C+D points).
	// Set DIMINISHING_START_M to 0 (or DIMINISHING_FLOOR_PCT to 100) in admin to disable.
	const DIMINISHING_START_M = 50;
	const DIMINISHING_FLOOR_PCT = 75;

	// A won fight that costs more than this share of the fleet's points, or a draw, sends it home
	// RETREAT_PERCENT of the time.
	const HEAVY_LOSS = 0.5;
	const RETREAT_PERCENT = 50;

	// Share of the battle debris the survivors may load after a fight, on average: each fight draws between
	// half and one and a half times it. Escaping cargos get the fixed share.
	const SALVAGE_SHARE = 0.25;
	const ESCAPE_SHARE = 0.10;
	const CARGO_RANSOM_SHARE = 0.25;
	const SALVAGE_DRAW_MIN = 0.5;
	const SALVAGE_DRAW_MAX = 1.5;

	const BRIBE_DEMAND = 0.2;
	const BRIBE_ACCEPT_PERCENT = 50;

	// Share of the pirate encounters that are the Corsair (ExpeditionCorsair), in percent.
	const CORSAIR_PERCENT = 0.75;

	const ROBBERY_CHANCE = 0.0;
	const ROBBERY_SHARE = 0.5;


	// Ship find budget: a share of the roll budget by size band, from common to rare.
	const SHIP_BUDGET_WEIGHTS = array(80, 17, 3);
	const SHIP_BUDGET_SHARES = array(0.117, 0.455, 0.91);

	/**
	 * Longest hold the exploration radar allows: 2 h at level 0, then one more hour per level, never
	 * above 6 h (reached at level 4), nor above the configured cap (6 h by default).
	 */
	public static function maxHoldHours($radarLevel, $cfg = null)
	{
		$radarHours = min(self::MAX_HOLD_HOURS, self::RADAR_BASE_HOLD_HOURS + max(0, (int) $radarLevel));
		return (int) max(1, min(self::holdCap($cfg), $radarHours));
	}

	/** The configured hold cap in hours (MAX_HOLD_HOURS by default). */
	public static function holdCap($cfg = null)
	{
		return (int) max(1, self::cfg($cfg)['max_hold_hours']);
	}

	/**
	 * Hours rolled for the trip, from the stay length in seconds and the universe hold speed.
	 * A Daedalus (232) halves the real stay at dispatch, so double it back to keep the chosen hours.
	 */
	/**
	 * When the event of hour $hour (1 = first) of the hold is played: a moment drawn inside that hour, never
	 * in its first or last minute, the same for a fleet on every tick. The goal is still paid at the planned end.
	 */
	public static function hourEventTime($start, $endStay, $hours, $hour, $fleetId)
	{
		$span	= ($endStay - $start) / max(1, (int) $hours);
		$from	= $start + $span * ($hour - 1);
		if ($span < 180) {
			return (int) floor($from + $span / 2);
		}
		$draw	= (crc32('expedition:'.(int) $fleetId.':'.(int) $hour) % 10000) / 10000;
		return (int) floor($from + 60 + ($span - 120) * $draw);
	}

	public static function holdHours($staySeconds, $haltSpeed, $hasDaedalus = false, $cfg = null)
	{
		$effectiveStay = max(0, $staySeconds) * ($hasDaedalus ? 2 : 1);
		$hours = (int) round($effectiveStay * max(0, $haltSpeed) / 3600);
		return (int) max(1, min(self::holdCap($cfg), $hours));
	}

	/**
	 * Highest ladder tier a find can reach, unlocked directly by the exploration radar (one tier
	 * per radar level: level 0 gives tier 1, level 5 tier 6) regardless of the trip's chosen
	 * duration or of the configured hold cap. Tier 7 (Ragnarok, 255) needs radar level 5 and the
	 * quantum radar (142).
	 */
	public static function maxTier($radarLevel, $quantumRadar = 0)
	{
		$radarLevel = max(0, (int) $radarLevel);
		$topTier = count(self::SHIP_LADDER);
		if ($radarLevel >= self::RAGNAROK_RADAR_LEVEL && (int) $quantumRadar > 0) {
			return $topTier;
		}
		return (int) min($topTier - 1, 1 + $radarLevel);
	}

	/**
	 * Lowers the radar's top tier to the last ladder ship whose other requirements (a drive level,
	 * from vars_requriements) the player meets: a ship above an unmet one stays closed too.
	 * The Essaim (tier 1) is always open.
	 *
	 * @param callable(int): bool $meets whether the player meets the requirements of a ship
	 */
	public static function reachableTier($maxTier, callable $meets)
	{
		$maxTier = (int) max(1, min(count(self::SHIP_LADDER), (int) $maxTier));
		for ($tier = 2; $tier <= $maxTier; $tier++) {
			if (!$meets(self::SHIP_LADDER[$tier])) {
				return $tier - 1;
			}
		}
		return $maxTier;
	}

	/** Equal hourly hazard for a given trip rate. A fight doubles the rate for the remaining rolls. */
	public static function incidentChance($hours, $hadFight, $cfg = null)
	{
		$rate = min(1, self::cfg($cfg)['incident_per_mille'] / 1000 * ($hadFight ? 2 : 1));
		return 1 - pow(1 - $rate, 1 / max(1, $hours));
	}

	public static function incidentDetour($kind, $outwardSeconds, $rand = null)
	{
		$rand = self::rng($rand);
		if ($kind === 1) {
			return $rand(900, 1800);
		}
		if ($kind === 2) {
			return max(900, min(7200, (int) round($outwardSeconds * $rand(30, 100) / 100)));
		}
		return 0;
	}

	/** A draw in (0, 1000], with fractional per mille for long trips. */
	public static function hourEvent($roll, $cfg = null)
	{
		$cfg = self::cfg($cfg);
		$blackHole = $cfg['black_hole_per_mille'];
		$incident = $blackHole + $cfg['incident_per_mille'];
		$pirates = $incident + $cfg['pirate_per_mille'];
		$minorFind = $pirates + $cfg['minor_find_per_mille'];
		$flavour = $minorFind + $cfg['flavour_per_mille'];
		$mines = $flavour + $cfg['mines_per_mille'];
		$nebula = $mines + $cfg['nebula_per_mille'];
		if ($roll <= $blackHole) {
			return self::EVENT_BLACK_HOLE;
		}
		if ($roll <= $incident) {
			return self::EVENT_INCIDENT;
		}
		if ($roll <= $pirates) {
			return self::EVENT_PIRATES;
		}
		if ($roll <= $minorFind) {
			return self::EVENT_MINOR_FIND;
		}
		if ($roll <= $flavour) {
			return self::EVENT_FLAVOUR;
		}
		if ($roll <= $mines) {
			return self::EVENT_MINES;
		}
		if ($roll <= $nebula) {
			return self::EVENT_NEBULA;
		}
		return self::EVENT_CONTINUE;
	}

	/** The event of a last hour that has none: a current, a derelict to tow, a convoy to escort, or none (null). */
	public static function lastHourEvent($roll, $cfg = null)
	{
		$cfg = self::cfg($cfg);
		$current = $cfg['current_pct'];
		$tow = $current + $cfg['tow_pct'];
		$convoy = $tow + $cfg['convoy_pct'];
		if ($roll <= $current) {
			return self::EVENT_CURRENT;
		}
		if ($roll <= $tow) {
			return self::EVENT_TOW;
		}
		return $roll <= $convoy ? self::EVENT_CONVOY : null;
	}

	/**
	 * The ships a minefield destroys: $share of the fleet's points, the cheapest ships first, the last
	 * count rounded at random. At least one ship always survives.
	 *
	 * @return array<int, int> ship => amount lost
	 */
	public static function minefieldLosses(array $ships, array $pricelist, $share, $rand = null)
	{
		$rand = self::rng($rand);
		$costs = array();
		foreach ($ships as $shipId => $amount) {
			if ($amount > 0 && isset($pricelist[$shipId])) {
				$costs[$shipId] = self::points($pricelist[$shipId]['cost']);
			}
		}
		asort($costs);
		$target = self::fleetPoints($ships, $pricelist) * $share;
		$left = array_sum(array_intersect_key($ships, $costs));
		$lost = array();
		foreach ($costs as $shipId => $cost) {
			if ($target <= 0 || $left <= 1 || $cost <= 0) {
				break;
			}
			$wanted = $target / $cost;
			$take = $wanted >= $ships[$shipId] ? (int) $ships[$shipId] : (int) floor($wanted) + ($rand(0, 999999) < ($wanted - floor($wanted)) * 1000000 ? 1 : 0);
			$take = min($take, $left - 1);
			if ($take > 0) {
				$lost[$shipId] = $take;
				$left -= $take;
				$target -= $take * $cost;
			}
			if ($take < $ships[$shipId]) {
				break;
			}
		}
		return $lost;
	}

	/** The convoy's payment: $value resources, half metal, 30 % crystal, 20 % deuterium. */
	public static function convoyPayment($value)
	{
		return array(901 => floor($value * 0.5), 902 => floor($value * 0.3), 903 => floor($value * 0.2));
	}

	/**
	 * Plays one hour of the hold. A capital breakdown is drawn first (with $breakdownChance, see
	 * breakdownChance), then the hour's event: a black hole or an incident ends the trip;
	 * $onPirates($hour) resolves an encounter and returns a VERDICT_* value; $onContinue($hour, $event)
	 * runs on the hours without pirates the fleet carries on through (calm, small find or flavour).
	 * $onCarryOn($hour), when given, runs at the end of the hour when the fleet keeps going, pirate
	 * hours included.
	 *
	 * @return array{outcome: string|null, event: string|null, hadFight: bool} outcome null: the fleet carries on
	 */
	public static function playHour($hour, callable $onPirates, callable $onContinue, $rand = null, $cfg = null, $onCarryOn = null, $breakdownChance = 0.0, $hours = 1, $hadFight = false)
	{
		$rand = self::rng($rand);
		$cfg = self::cfg($cfg);
		if ($breakdownChance > 0 && $rand(1, 1000000) <= (int) round($breakdownChance * 1000000)) {
			return array('outcome' => self::OUTCOME_BREAKDOWN, 'event' => null, 'hadFight' => $hadFight);
		}
		$cfg['incident_per_mille'] = round(self::incidentChance($hours, $hadFight, $cfg) * 1000000) / 1000;
		$event = self::hourEvent($rand(1, 1000000) / 1000, $cfg);
		if ($event === self::EVENT_CONTINUE && $hour >= $hours && $cfg['current_pct'] + $cfg['tow_pct'] + $cfg['convoy_pct'] > 0) {
			$event = self::lastHourEvent($rand(1, 100), $cfg) ?? $event;
		}
		$outcome = null;
		if ($event === self::EVENT_BLACK_HOLE) {
			$outcome = self::OUTCOME_BLACK_HOLE;
		} elseif ($event === self::EVENT_INCIDENT) {
			$outcome = self::OUTCOME_INCIDENT;
		} elseif ($event === self::EVENT_PIRATES) {
			$verdict = $onPirates($hour);
			if ($verdict === self::VERDICT_SKIPPED) {
				$event = self::EVENT_CONTINUE;
				$onContinue($hour, $event);
			} elseif ($verdict !== self::VERDICT_BRIBED) {
				$hadFight = true;
			}
			if ($verdict === self::VERDICT_DESTROYED) {
				$outcome = self::OUTCOME_DESTROYED;
			} elseif ($verdict === self::VERDICT_HOME) {
				$outcome = self::OUTCOME_HOME;
			}
		} else {
			$onContinue($hour, $event);
		}
		if ($outcome === null && $onCarryOn !== null) {
			$onCarryOn($hour);
		}
		return array('outcome' => $outcome, 'event' => $event, 'hadFight' => $hadFight);
	}

	/**
	 * Plays the hours held one after the other (playHour) until one ends the trip.
	 *
	 * @return array{outcome: string, hours: int, events: array<int, string>}
	 */
	public static function runHours($hours, callable $onPirates, callable $onContinue, $rand = null, $cfg = null, $onCarryOn = null, $breakdownChance = 0.0)
	{
		$rand = self::rng($rand);
		$events = array();
		$hadFight = false;
		for ($hour = 1; $hour <= $hours; $hour++) {
			$played = self::playHour($hour, $onPirates, $onContinue, $rand, $cfg, $onCarryOn, $breakdownChance, $hours, $hadFight);
			$hadFight = $played['hadFight'];
			if ($played['event'] !== null) {
				$events[$hour] = $played['event'];
			}
			if ($played['outcome'] !== null) {
				return array('outcome' => $played['outcome'], 'hours' => $hour, 'events' => $events);
			}
		}
		return array('outcome' => self::OUTCOME_GOAL, 'hours' => (int) $hours, 'events' => $events);
	}

	/**
	 * A small find: 0.15 % (by default) of the fleet's current points, times a draw from 0.5 to 1.5,
	 * in one resource (metal 1 in 2, crystal 1 in 3, deuterium 1 in 6), cut to the free hold.
	 * No free hold: nothing, without a draw.
	 *
	 * @return array<int, float> resource => amount, empty when there is no room
	 */
	public static function minorFind($fleetPoints, $freeCargo, $rand = null, $cfg = null)
	{
		if ($freeCargo < 1) {
			return array();
		}
		$rand = self::rng($rand);
		$value = self::cfg($cfg)['minor_find_value_pct'] / 100 * max(0, $fleetPoints) * $rand(500, 1500) / 1000;
		$kind = $rand(1, 6);
		$resourceId = $kind === 1 ? 903 : ($kind <= 3 ? 902 : 901);
		return array($resourceId => floor(min($value, $freeCargo)));
	}

	/** Whether a reward roll is a big find (0.15 % by default). */
	public static function bigFindHappens($rand = null, $cfg = null)
	{
		$chance = self::cfg($cfg)['big_find_pct'] / 100;
		if ($chance <= 0) {
			return false;
		}
		$rand = self::rng($rand);
		return $rand(1, 1000000) <= (int) round($chance * 1000000);
	}

	/** Ship budget of a big find: a share of the fleet's points (10 % by default). */
	public static function bigFindBudget($fleetPoints, $cfg = null)
	{
		return $fleetPoints * self::cfg($cfg)['big_find_value_pct'] / 100;
	}

	/**
	 * Big finds spotted during the hold are paid at its end: only a trip that reaches the goal keeps
	 * them. A black hole, a destroyed fleet, an incident or a forced return loses them all.
	 *
	 * @param array<int, bool> $spotted hour => big find
	 * @return array<int, bool>
	 */
	public static function bigFindsKept(array $spotted, $outcome)
	{
		return $outcome === self::OUTCOME_GOAL ? array_filter($spotted) : array();
	}

	/**
	 * The trip's balance in points (metal + crystal + deuterium): the fleet and cargo at the end
	 * minus the fleet and cargo at the start of the hold. A lost fleet ends with nothing.
	 *
	 * @return array{net: float, share: float, ships: float, cargo: float}
	 */
	public static function tripBalance($pointsBefore, $cargoBefore, $pointsAfter, $cargoAfter)
	{
		$ships = $pointsAfter - $pointsBefore;
		$cargo = $cargoAfter - $cargoBefore;
		$net = $ships + $cargo;
		return array(
			'net' => $net,
			'share' => $pointsBefore > 0 ? $net / $pointsBefore : 0,
			'ships' => $ships,
			'cargo' => $cargo,
		);
	}

	/** @param int $roll a draw from 1 to 100 */
	public static function rewardKind($roll, $cfg = null)
	{
		$cfg = self::cfg($cfg);
		if ($roll <= $cfg['find_ships_pct']) {
			return self::REWARD_SHIPS;
		}
		if ($roll <= $cfg['find_ships_pct'] + $cfg['find_resources_pct']) {
			return self::REWARD_RESOURCES;
		}
		return self::REWARD_NOTHING;
	}

	/** Metal + crystal + deuterium: the one measure for pirates, rewards and found ships. */
	public static function points(array $cost)
	{
		return $cost[901] + $cost[902] + $cost[903];
	}

	public static function fleetPoints(array $fleet, array $pricelist)
	{
		$points = 0;
		foreach ($fleet as $shipId => $amount) {
			if ($amount > 0 && isset($pricelist[$shipId])) {
				$points += $amount * self::points($pricelist[$shipId]['cost']);
			}
		}
		return $points;
	}

	public static function expeditionPoints(array $fleet, array $pricelist)
	{
		return self::fleetPoints($fleet, $pricelist) / 10;
	}

	/**
	 * Effective fleet points used to size expedition rewards (progressive "income-tax" curve).
	 *
	 * - Up to the threshold S (diminishing_start_m * 1,000,000): every point counts at 100 %.
	 * - Above S: each additional ship counts progressively less, smoothly trending from 100 %
	 *   at F = S down toward the floor rate f = diminishing_floor_pct / 100 as F grows, without
	 *   ever dropping below f (so adding ships always increases expected finds, with no hard cliff).
	 *
	 * Because the marginal weight at any size x >= S is w(x) = f + (1 - f) * (S / x),
	 * integrating w(x) from S to F gives:
	 *     F_eff(F) = S + integral_S^F [f + (1 - f) * S / x] dx
	 *              = f * F + (1 - f) * S * (1 + ln(F / S))
	 *
	 * Pirates still scale on the actual fleet sent; only reward budgets and caps use this value.
	 */
	public static function effectiveFleetPoints($fleetPoints, $cfg = null)
	{
		$points = max(0.0, (float) $fleetPoints);
		$settings = self::cfg($cfg);
		$start = (float) $settings['diminishing_start_m'] * 1000000.0;
		$floor = max(0.0, min(1.0, (float) $settings['diminishing_floor_pct'] / 100.0));
		if ($start <= 0.0 || $floor >= 1.0 || $points <= $start) {
			return $points;
		}
		return $floor * $points + (1.0 - $floor) * $start * (1.0 + log($points / $start));
	}

	/** Budget of one roll: expedition points x m(hours) / hours. */
	public static function rollBudget($expeditionPoints, $hours, $cfg = null)
	{
		$hours = (int) max(1, min(self::holdCap($cfg), (int) $hours));
		return $expeditionPoints * self::findMultiplier($hours) / $hours;
	}

	/**
	 * m(hours) from FIND_MULTIPLIER. Past the table (a cap raised above 6 h), each extra hour
	 * adds what the last listed hour added, so the hourly rate keeps rising slowly.
	 */
	public static function findMultiplier($hours)
	{
		$hours = (int) max(1, $hours);
		$last = max(array_keys(self::FIND_MULTIPLIER));
		if ($hours <= $last) {
			return self::FIND_MULTIPLIER[$hours];
		}
		$step = self::FIND_MULTIPLIER[$last] - self::FIND_MULTIPLIER[$last - 1];
		return self::FIND_MULTIPLIER[$last] + ($hours - $last) * $step;
	}

	/** Ships found, and resources found, are each capped at this share of the fleet's points. */
	public static function rewardCap($cfg = null)
	{
		return self::cfg($cfg)['loot_cap_pct'] / 100;
	}

	/**
	 * Multiplier of the ships an expedition finds for a player's MoreFound bonus (Explorateur: +0.01 a level):
	 * it raises the ship budget of each roll and the share of the fleet's points the found ships may reach.
	 * Never below 1.
	 */
	public static function shipFindMultiplier($moreFound)
	{
		return 1 + max(0, (float) $moreFound);
	}

	/** Draw a budget band by weight, then apply its share to the roll. */
	public static function shipBudget($rollBudget, $rand = null, $band = null)
	{
		$band = $band ?? self::shipBand($rand);
		return floor($rollBudget * self::SHIP_BUDGET_SHARES[$band]);
	}

	/** Size band of a ship find (0 small, 1 medium, 2 large, see SHIP_BUDGET_WEIGHTS); the report's text follows it. */
	public static function shipBand($rand = null)
	{
		$rand = self::rng($rand);
		$roll = $rand(1, array_sum(self::SHIP_BUDGET_WEIGHTS));
		foreach (self::SHIP_BUDGET_WEIGHTS as $band => $weight) {
			$roll -= $weight;
			if ($roll <= 0) {
				return $band;
			}
		}
		return 0;
	}

	/**
	 * Draws a top tier from 1 to maxTier, then walks down the ladder. Each tier takes half of the
	 * ships the budget left could buy (rungAmount), so a find's size
	 * barely varies; the top tier and the budget band make the luck. The last tier (1) takes a draw
	 * from 50 % to 100 % of what is left (lastRungAmount).
	 *
	 * @return array<int, int> ship => amount
	 */
	public static function findShips($budget, $maxTier, array $pricelist, $rand = null)
	{
		$rand = self::rng($rand);
		$maxTier = (int) max(1, min(count(self::SHIP_LADDER), (int) $maxTier));
		$found = array();
		for ($tier = $rand(1, $maxTier); $tier >= 1; $tier--) {
			$shipId = self::SHIP_LADDER[$tier];
			if (!isset($pricelist[$shipId])) {
				continue;
			}
			$cost = self::points($pricelist[$shipId]['cost']);
			if ($cost <= 0 || $budget < $cost) {
				continue;
			}
			$affordable = (int) min(floor($budget / $cost), PHP_INT_MAX);
			$amount = $tier === 1
				? self::lastRungAmount($affordable, $rand)
				: self::rungAmount($affordable, $rand);
			if ($amount > 0) {
				$found[$shipId] = $amount;
				$budget -= $amount * $cost;
			}
		}
		return $found;
	}

	/**
	 * Ships a rung above the last takes out of $affordable: half of them. When the budget buys a
	 * single ship, it comes only SINGLE_SHIP_PERCENT of the time.
	 */
	public static function rungAmount($affordable, $rand = null)
	{
		$affordable = (int) $affordable;
		if ($affordable !== 1) {
			return intdiv($affordable, 2);
		}
		return self::rng($rand)(1, 100) <= self::SINGLE_SHIP_PERCENT ? 1 : 0;
	}

	/**
	 * Ships the last rung takes out of $affordable: a draw from LAST_RUNG_MIN to LAST_RUNG_MAX of them,
	 * the fraction rounded up at random, never more than $affordable.
	 */
	public static function lastRungAmount($affordable, $rand = null)
	{
		$rand = self::rng($rand);
		$share = $rand((int) round(self::LAST_RUNG_MIN * 1000), (int) round(self::LAST_RUNG_MAX * 1000)) / 1000;
		$amount = $affordable * $share;
		$whole = (int) floor($amount);
		$fraction = $amount - $whole;
		if ($fraction > 0 && $rand(1, 1000000) <= (int) round($fraction * 1000000)) {
			$whole++;
		}
		return (int) min($affordable, $whole);
	}

	/** Budget of the hidden recovery: a draw from 25 % to 100 % of the points lost in fights. */
	public static function recoveryBudget($lostPoints, $rand = null)
	{
		if ($lostPoints <= 0) {
			return 0;
		}
		$rand = self::rng($rand);
		$share = $rand((int) round(self::RECOVERY_MIN * 1000), (int) round(self::RECOVERY_MAX * 1000)) / 1000;
		return floor($lostPoints * $share);
	}

	/** Share of the fleet's points held by its capital ships (0 to 1). */
	public static function capitalShare(array $fleet, array $pricelist, array $capitalShips)
	{
		$total = self::fleetPoints($fleet, $pricelist);
		if ($total <= 0) {
			return 0.0;
		}
		$capitals = array_intersect_key($fleet, array_flip($capitalShips));
		return self::fleetPoints($capitals, $pricelist) / $total;
	}

	/** Chance of a breakdown in each hour held, for a fleet whose capital ships hold $capitalShare of its points. */
	public static function breakdownChance($capitalShare)
	{
		if ($capitalShare <= self::BREAKDOWN_FROM_SHARE) {
			return 0.0;
		}
		$excess = min(1, ($capitalShare - self::BREAKDOWN_FROM_SHARE) / (1 - self::BREAKDOWN_FROM_SHARE));
		return self::BREAKDOWN_MAX_CHANCE * pow($excess, self::BREAKDOWN_POWER);
	}

	/**
	 * Seconds a broken-down fleet still waits before it starts home: a whole number of minutes drawn
	 * uniformly from 0 to the minutes left of the planned hold.
	 */
	public static function breakdownDelay($secondsLeft, $rand = null)
	{
		$rand = self::rng($rand);
		return 60 * $rand(0, (int) max(0, intdiv((int) $secondsLeft, 60)));
	}

	/** Resource base: the roll budget / 250, at least 200 (the small-fleet bonus is already in the budget). */
	public static function resourceBase($rollBudget)
	{
		return max(floor($rollBudget / 250), 200);
	}

	/** @return array<int, float> resource => amount (one resource per find) */
	public static function findResources($rollBudget, $rand = null)
	{
		$rand = self::rng($rand);
		$size = $rand(0, 100);
		if ($size > 10) {
			$factor = $rand(10, 50);
		} elseif ($size > 0) {
			$factor = $rand(50, 100);
		} else {
			$factor = $rand(100, 200);
		}

		$resourceId = 901;
		$divisor = 1;
		if ($rand(1, 2) === 1) {
			$kind = $rand(1, 6);
			if ($kind === 1) {
				$resourceId = 903;
				$divisor = 3;
			} elseif ($kind <= 3) {
				$resourceId = 902;
				$divisor = 2;
			}
		}
		return array($resourceId => floor($factor / $divisor * self::resourceBase($rollBudget)));
	}

	/** Keeps found ships, in the order found, while their points fit under $cap. */
	public static function capShips(array $found, array $pricelist, $cap)
	{
		$kept = array();
		foreach ($found as $shipId => $amount) {
			$cost = self::points($pricelist[$shipId]['cost']);
			$amount = (int) min($amount, floor(max(0, $cap) / $cost));
			if ($amount > 0) {
				$kept[$shipId] = $amount;
				$cap -= $amount * $cost;
			}
		}
		return $kept;
	}

	/** Scales found resources down, in proportion, so their sum fits under $limit. */
	public static function capResources(array $found, $limit)
	{
		$total = array_sum($found);
		if ($total <= 0) {
			return array_map(function () { return 0; }, $found);
		}
		$ratio = min(1, max(0, $limit) / $total);
		return array_map(function ($amount) use ($ratio) { return floor($amount * $ratio); }, $found);
	}

	/**
	 * Hold of the given ships with the cargo bonus. Carried ships and containers (shipclass 1000
	 * and up) add nothing.
	 *
	 * @param array<int, int> $shipClasses ship => shipclass
	 */
	public static function cargoCapacity(array $ships, array $pricelist, array $shipClasses, $storageFactor = 0)
	{
		$capacity = 0;
		foreach ($ships as $shipId => $amount) {
			if ($amount > 0 && ($shipClasses[$shipId] ?? 0) < 1000 && isset($pricelist[$shipId])) {
				$capacity += $amount * $pricelist[$shipId]['capacity'] * (1 + $storageFactor);
			}
		}
		return $capacity;
	}

	/** Cargo is cut, in proportion, to what the surviving ships can hold. */
	public static function fitCargo(array $cargo, $capacity)
	{
		return self::capResources($cargo, $capacity);
	}

	/**
	 * A share of the battle debris, limited to the survivors' free cargo, in the debris' metal:crystal
	 * ratio. Escaping cargos load at most the configured share, without the usual random draw.
	 *
	 * @return array{901: float, 902: float, 903: int}
	 */
	public static function salvage($freeCargo, array $debris, $cfg = null, $rand = null, $escaping = false)
	{
		$rand = self::rng($rand);
		$draw = $escaping ? 1 : $rand((int) round(self::SALVAGE_DRAW_MIN * 1000), (int) round(self::SALVAGE_DRAW_MAX * 1000)) / 1000;
		// Never more than the debris of the fight, whatever the setting and the draw.
		$share = min(1, self::cfg($cfg)['debris_share_pct'] / 100 * $draw);
		$offer = array(
			901 => floor($debris[901] * $share),
			902 => floor($debris[902] * $share),
		);
		$ratio = 0;
		if ($freeCargo > 0 && $offer[901] + $offer[902] > 0) {
			$ratio = min(1, $freeCargo / ($offer[901] + $offer[902]));
		}
		return array(901 => floor($offer[901] * $ratio), 902 => floor($offer[902] * $ratio), 903 => 0);
	}

	/**
	 * A critical retreat evacuates the same transporters as a wipe, plus any
	 * surviving combat ships. Pick from the engaged fleet, large holds first.
	 * Null means ordinary combat losses, with no evacuation.
	 */
	public static function escapeFleet(array $engaged, array $survivors, array $pricelist): ?array
	{
		$limit = self::fleetPoints($engaged, $pricelist) * self::ESCAPE_SHARE;
		if ($survivors && self::fleetPoints($survivors, $pricelist) >= $limit) {
			return null;
		}
		$cargos = array(203 => $engaged[203] ?? 0, 202 => $engaged[202] ?? 0);
		return array_diff_key($survivors, $cargos) + self::capShips(array_filter($cargos), $pricelist, $limit);
	}

	public static function canBribe($percent)
	{
		return $percent >= 30 && $percent <= 75;
	}

	/** Fleet points here are M + C + D in cargo units, before the ranking divisor. */
	public static function bribeDemand(array $pirateFleet, array $pricelist, $cfg = null, $cargoSum = 0)
	{
		$price = self::cfg($cfg)['ransom_pct'] / 100 * self::fleetPoints($pirateFleet, $pricelist);
		return max(floor($price), floor(self::CARGO_RANSOM_SHARE * $cargoSum));
	}

	/** Pirates take the bribe half the time by default, when the cargo covers it. */
	public static function bribeAccepted($carried, $demand, $rand = null, $cfg = null)
	{
		if ($demand <= 0 || $carried < $demand) {
			return false;
		}
		$rand = self::rng($rand);
		return $rand(1, 100) <= self::cfg($cfg)['ransom_accept_pct'];
	}

	/** Takes $amount from the cargo, in proportion to each resource. */
	public static function takeFromCargo(array $cargo, $amount)
	{
		$total = array_sum($cargo);
		if ($total <= 0) {
			return $cargo;
		}
		$remaining = min($total, $amount);
		foreach ($cargo as $id => $carried) {
			if ($total <= 0) {
				break;
			}
			$taken = $carried == $total ? $remaining : floor($remaining * ($carried / $total));
			$cargo[$id] -= $taken;
			$remaining -= $taken;
			$total -= $carried;
		}
		return $cargo;
	}

	/** On an hour without pirates the fleet carries on, a loaded hold is robbed with configured chance x fill. */
	public static function robberyHappens($carried, $capacity, $rand = null, $cfg = null)
	{
		if ($carried <= 0 || $capacity <= 0) {
			return false;
		}
		$rand = self::rng($rand);
		$chance = self::cfg($cfg)['theft_chance_pct'] / 100 * min(1, $carried / $capacity);
		return $chance > 0 && $rand(1, 1000000) <= (int) round($chance * 1000000);
	}

	/** Share of each carried resource a robbery takes (half by default). */
	public static function robberyShare($cfg = null)
	{
		return self::cfg($cfg)['theft_share_pct'] / 100;
	}

	/**
	 * After a fight: a wiped fleet is destroyed; a lost fight with survivors sends it home. A win or a
	 * draw carries on when the losses stay under the retreat threshold; above it, the fleet goes home
	 * RETREAT_PERCENT of the time (or finishes without hidden recovery in the last hour) and carries on
	 * otherwise. $lossShare is the share of the value sent that is lost since the launch, all fights
	 * counted (half by default).
	 *
	 * @param string $won 'a' attacker (the expedition) won, 'r' defender won, 'w' draw
	 */
	public static function fightVerdict($won, $lossShare, $survivors, $cfg = null, $rand = null, $lastHour = false)
	{
		if ($survivors <= 0) {
			return self::VERDICT_DESTROYED;
		}
		if ($won === 'r') {
			return self::VERDICT_HOME;
		}
		if ($lossShare <= self::cfg($cfg)['retreat_loss_pct'] / 100) {
			return self::VERDICT_CONTINUE;
		}
		$rand = self::rng($rand);
		if ($rand(1, 100) > self::RETREAT_PERCENT) {
			return self::VERDICT_CONTINUE;
		}
		return $lastHour ? self::VERDICT_CONTINUE_NO_RECOVERY : self::VERDICT_HOME;
	}

	/** Settings to play with: the given ones over the S20 defaults. */
	private static function cfg($cfg)
	{
		$defaults = ExpeditionConfig::defaults();
		return is_array($cfg) ? $cfg + $defaults : $defaults;
	}

	private static function rng($rand)
	{
		return $rand === null ? 'random_int' : $rand;
	}
}
