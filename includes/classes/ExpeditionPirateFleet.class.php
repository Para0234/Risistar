<?php

/**
 * Pirate budgets follow the ships in combat. Template and ambush odds follow the
 * owner's ranked fleet, so splitting it or changing radar cannot lower the risk.
 */
class ExpeditionPirateFleet
{
	// Budget shares in percent. Templates with explicit cargo use their own split.
	const TEMPLATES = array(
		'convoy' => array(202 => 25, 203 => 30, 240 => 35, 251 => 10),
		'scout' => array(240 => 65, 202 => 10, 203 => 15, 242 => 10),
		'raiders' => array(240 => 40, 251 => 30, 203 => 20, 242 => 10),
		'swarm' => array(240 => 60, 242 => 20, 245 => 20),
		'rampart' => array(245 => 50, 242 => 30, 240 => 20),
		'vanguard' => array(252 => 42, 245 => 38, 240 => 20),
		'armada' => array(245 => 30, 242 => 25, 252 => 25, 240 => 20),
		'strike' => array(252 => 55, 245 => 45),
		'blades' => array(251 => 40, 252 => 30, 245 => 30),
		'guard' => array(242 => 55, 245 => 45),
		'bastion' => array(245 => 55, 240 => 45),
		'giant' => array(246 => 50, 245 => 25, 251 => 25),
		'titan' => array(255 => 60, 245 => 20, 251 => 20),
		'lames' => array(251 => 100),
		'essaims' => array(240 => 100),
		'defenseurs' => array(242 => 100),
		'pilonneurs' => array(245 => 100),
		'mirages' => array(252 => 100),
		'pinata' => array(203 => 100),
	);

	// Relative weights at full strength.
	const TEMPLATE_ODDS = array(
		'convoy' => 3, 'scout' => 4, 'raiders' => 28,
		'swarm' => 18, 'rampart' => 50, 'vanguard' => 8, 'armada' => 9, 'strike' => 7, 'blades' => 14, 'guard' => 44, 'bastion' => 5,
		'giant' => 8, 'titan' => 2, 'lames' => 8, 'essaims' => 4, 'defenseurs' => 26, 'pilonneurs' => 3, 'mirages' => 2, 'pinata' => 12,
	);

	const LIGHT = array('convoy', 'scout', 'raiders');
	const CAPITAL = array('giant', 'titan');
	const CARGO = array(203 => 2, 202 => 1);
	const PINATA = 'pinata';

	// Relative weights in basis points at full strength.
	const SIZE_BANDS = array(25 => 150, 36 => 450, 42 => 900, 46 => 2200, 50 => 2810, 54 => 1700, 59 => 800, 66 => 350, 75 => 500, 112 => 100, 125 => 40);
	const STRENGTH = 121;

	// Each ship's count is rounded at random (the average spend is the budget). The leftover goes down this
	// ladder, Épervier, Frelon, then Essaim (rounded at random); a budget too small for any ship meets one Essaim.
	const FILLER = 251;
	const FILLER_LADDER = array(251, 242, 240);
	const FALLBACK = array(240 => 1);

	// Dark matter ships and the Corsair Corvette: their value above SURCHARGE_FREE percent of the
	// expedition's points adds SURCHARGE_RATE percent of itself to the pirate budget's base.
	const SURCHARGE_SHIPS = array(234, 235, 236, 237, 280);
	const SURCHARGE_FREE = 25;
	const SURCHARGE_RATE = 50;

	// Kamikaze probes and the admin ship do not count toward the expedition's points.
	const IGNORED_SHIPS = array(226, 238);

	// Integer weights preserve small probabilities at the start of each ramp.
	const RAMP_SCALE = 110000;
	const REGULAR_RANGE = array(5000, 60000);
	const CAPITAL_RANGE = array(40000, 150000);

	private static function ramp($points, array $range)
	{
		list($start, $end) = $range;
		$progress = max(0, min(1, ($points - $start) / ($end - $start)));
		return (int) round(self::RAMP_SCALE * $progress);
	}

	public static function templateWeights($ownerFleetPoints, $percent)
	{
		$regular = self::ramp($ownerFleetPoints, self::REGULAR_RANGE);
		$weights = array();
		foreach (self::TEMPLATE_ODDS as $name => $weight) {
			if ($percent > 75 && ($name === 'convoy' || $name === self::PINATA)) {
				continue;
			}
			$scale = in_array($name, self::LIGHT, true) ? self::RAMP_SCALE : $regular;
			if (in_array($name, self::CAPITAL, true)) {
				$scale = self::ramp($ownerFleetPoints, self::CAPITAL_RANGE);
			}
			if ($scale > 0) {
				$weights[$name] = $weight * $scale;
			}
		}
		return $weights;
	}

	public static function sizeWeights($ownerFleetPoints)
	{
		$weights = array();
		foreach (self::SIZE_BANDS as $size => $weight) {
			$scale = $size > 75 ? self::ramp($ownerFleetPoints, self::CAPITAL_RANGE) : self::RAMP_SCALE;
			if ($scale > 0) {
				$weights[$size] = $weight * $scale;
			}
		}
		return $weights;
	}

	public static function rollTemplate($ownerFleetPoints, $percent, $rand = null)
	{
		return self::pick(self::templateWeights($ownerFleetPoints, $percent), $rand);
	}

	public static function rollSize($ownerFleetPoints, $rand = null)
	{
		return (int) self::pick(self::sizeWeights($ownerFleetPoints), $rand);
	}

	/**
	 * @param array $unpackedFleet ship => amount, with carried ships unpacked
	 * @param int $percent pirate budget in percent of the expedition's points
	 * @return array<int, int> pirate ship => amount
	 */
	/** The fleet's value the pirates scale on: metal + crystal + deuterium, the ignored ships left out. */
	public static function fleetValue(array $unpackedFleet, array $pricelist, array $only = array())
	{
		$value = 0;
		foreach ($unpackedFleet as $shipId => $amount) {
			if ($amount <= 0 || in_array($shipId, self::IGNORED_SHIPS) || !isset($pricelist[$shipId])
				|| ($only && !in_array($shipId, $only))) {
				continue;
			}
			$value += $amount * self::cost($pricelist, $shipId);
		}
		return $value;
	}

	public static function generate(array $unpackedFleet, array $pricelist, $percent, $templateName, $rand = null)
	{
		$value = self::fleetValue($unpackedFleet, $pricelist);
		$surchargedValue = self::fleetValue($unpackedFleet, $pricelist, self::SURCHARGE_SHIPS);

		$surcharge = max(0, $surchargedValue - $value * self::SURCHARGE_FREE / 100) * self::SURCHARGE_RATE / 100;
		$budget = ($value + $surcharge) * $percent / 100 * self::STRENGTH / 100;
		if ($templateName === self::PINATA) {
			return self::pinata($budget, $pricelist, $rand);
		}

		$fleet = array();
		$remaining = $budget;
		$shares = self::TEMPLATES[$templateName];
		if (!array_intersect_key($shares, self::CARGO)) {
			$shipsShare = (100 - array_sum(self::CARGO)) / 100;
			$shares = array_map(fn ($share) => $share * $shipsShare, $shares) + self::CARGO;
		}
		foreach ($shares as $shipId => $share) {
			if (!isset($pricelist[$shipId])) {
				continue;
			}
			$cost = self::cost($pricelist, $shipId);
			$amount = self::roundAtRandom($budget * $share / 100 / $cost, $rand);
			$fleet[$shipId] = ($fleet[$shipId] ?? 0) + $amount;
			$remaining -= $amount * $cost;
		}
		$ladder = array_values(array_filter(self::FILLER_LADDER, function ($shipId) use ($pricelist) { return isset($pricelist[$shipId]); }));
		foreach ($ladder as $i => $shipId) {
			if ($remaining <= 0) {
				break;
			}
			$cost = self::cost($pricelist, $shipId);
			$amount = $i === count($ladder) - 1 ? self::roundAtRandom($remaining / $cost, $rand) : (int) floor($remaining / $cost);
			$fleet[$shipId] = ($fleet[$shipId] ?? 0) + $amount;
			$remaining -= $amount * $cost;
		}

		$fleet = array_filter($fleet);
		return $fleet ?: self::FALLBACK;
	}

	/** Transporters for the whole budget, their number rounded at random; one Essaim when none fits. */
	private static function pinata($budget, array $pricelist, $rand)
	{
		$shipId = key(self::TEMPLATES[self::PINATA]);
		if (!isset($pricelist[$shipId])) {
			return self::FALLBACK;
		}
		$amount = self::roundAtRandom($budget / self::cost($pricelist, $shipId), $rand);
		return $amount > 0 ? array($shipId => $amount) : self::FALLBACK;
	}

	/** Floor, plus one with a chance equal to the fractional part: the average stays exact. */
	public static function roundAtRandom($amount, $rand = null)
	{
		$rand = $rand === null ? 'random_int' : $rand;
		$whole = (int) floor($amount);
		$fraction = $amount - $whole;
		if ($fraction > 0 && $rand(1, 1000000) <= (int) round($fraction * 1000000)) {
			$whole++;
		}
		return $whole;
	}

	private static function pick(array $odds, $rand)
	{
		$rand = $rand === null ? 'random_int' : $rand;
		$roll = $rand(1, array_sum($odds));
		foreach ($odds as $key => $weight) {
			$roll -= $weight;
			if ($roll <= 0) {
				return $key;
			}
		}
		return array_key_last($odds);
	}

	private static function cost(array $pricelist, $shipId)
	{
		$resources = $pricelist[$shipId]['cost'];
		return $resources[901] + $resources[902] + $resources[903];
	}
}
