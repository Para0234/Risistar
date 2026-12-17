<?php

final class SimulatorTools
{
	/** Fuel saved by the Ravitailleur and the Corsair class, in % of the plain consumption. */
	public static function fuelReduction(array $user): float
	{
		return (float) (100 - FleetFunctions::fuelPercent($user));
	}

	/**
	 * $pilot: drive levels (115, 117, 118), flight time reduction and fuel reduction in %, typed by the player
	 * to plan a flight of someone else; null keeps the player's own.
	 */
	public static function flight(array $user, array $ships, string $from, string $to, int $speed, ?array $pilot = null): array
	{
		global $resource;
		if ($pilot !== null) {
			foreach ([115, 117, 118] as $id) $user[$resource[$id]] = (int) $pilot[$id];
			$user['factor']['FlyTime'] = -(float) $pilot['flybonus'] / 100;
			$ownFuel = abs((float) $pilot['fuelbonus'] - self::fuelReduction($user)) < 0.05;
			if (!$ownFuel) {
				// plain consumption, then the typed reduction
				$user[$resource[ClassAbilities::SUPPLIER]] = 0;
				$user['class_corsair'] = 0;
			}
		}
		$config = Config::get();
		foreach ([$from,$to] as $coords) {
			if (!preg_match('/^(\d+):(\d+):(\d+)$/D', $coords, $parts)) return [];
			if ($parts[1] < 1 || $parts[1] > $config->max_galaxy ||
				$parts[2] < 1 || $parts[2] > $config->max_system ||
				$parts[3] < 1 || $parts[3] > FleetFunctions::expeditionPosition()) return [];
		}
		if (!$ships || !FleetFunctions::CheckUserSpeed($speed / 10)) return [];
		$quote = FleetFunctions::flightQuote($ships, $user, array_map('intval', explode(':',$from)), array_map('intval', explode(':',$to)), $speed / 10);
		$fuel = $quote['consumption'];
		if ($pilot !== null && !$ownFuel) $fuel = ceil($fuel * (100 - min(100, (float) $pilot['fuelbonus'])) / 100);
		return [
			'time' => pretty_fly_time($quote['duration']),
			'fuel' => pretty_number($fuel),
			'seconds' => $quote['duration'],
		];
	}

	/**
	 * Timestamp of a "dd/mm hh:mm[:ss]" time in the player's time zone, null when it is not one. Without a year,
	 * the date is the next one: a date more than six months ago is taken in the coming year.
	 */
	public static function localTime(string $value, string $zone): ?int
	{
		try {
			$zone = new DateTimeZone($zone !== '' ? $zone : date_default_timezone_get());
		} catch (Exception $e) {
			$zone = new DateTimeZone(date_default_timezone_get());
		}
		$value = trim(preg_replace('/\s+/', ' ', $value));
		if (!preg_match('#^(\d{1,2})/(\d{1,2})(?:/(\d{4}))? (\d{1,2}):(\d{2})(?::(\d{2}))?$#D', $value, $m)) return null;
		[$day, $month, $hour, $minute, $second] = [(int)$m[1], (int)$m[2], (int)$m[4], (int)$m[5], (int)($m[6] ?? 0)];
		$now = (new DateTime('@'.TIMESTAMP))->setTimezone($zone);
		$year = ($m[3] ?? '') !== '' ? (int)$m[3] : (int)$now->format('Y');
		if ($hour > 23 || $minute > 59 || $second > 59) return null;
		foreach ([$year, $year + 1] as $candidate) {
			if (!checkdate($month, $day, $candidate)) continue;
			$date = (clone $now)->setDate($candidate, $month, $day)->setTime($hour, $minute, $second);
			if (($m[3] ?? '') !== '' || $date->getTimestamp() >= TIMESTAMP - 182 * 86400) return $date->getTimestamp();
		}
		return null;
	}

	/** Moon destruction, as MissionCaseDestruction draws it: the moon, then the destroying ships. */
	public static function moon(int $diameter, int $moonDestroyers, int $deathStars): array
	{
		self::requireMission('MissionCaseDestruction');
		$chances = MissionCaseDestruction::chances($diameter, $moonDestroyers, $deathStars);
		return [
			'destruction'=>str_replace('.', ',', (string) $chances['moon']).' %',
			'fleetloss'=>min(100, $chances['fleet']).' %',
		];
	}

	private static function requireMission(string $class): void
	{
		require_once __DIR__.'/class.MissionFunctions.php';
		require_once __DIR__.'/missions/Mission.interface.php';
		require_once __DIR__.'/missions/'.$class.'.class.php';
	}

	/** Minimum single salvo, shields at full charge. Use the mission's damage routine, including its rounding per stack. */
	public static function missiles(array $defenses, int $interceptors, int $attack, int $shield, int $primary = 401): ?int
	{
		require_once __DIR__.'/missions/functions/calculateMIPAttack.php';
		if (!$defenses) return 0;
		$capacity = self::domes($defenses);
		$low = 0;
		$high = 1;
		$count = array_sum($defenses);
		$clears = static fn($n) => array_sum(calculateMIPAttack($shield, $attack, $n, $defenses, $primary, 0)) == $count;
		while (!$clears($high)) {
			if ($high >= 2 ** 52) return null;
			$low = $high;
			$high *= 2;
		}
		while ($high - $low > 1) {
			$mid = intdiv($high + $low, 2);
			if ($clears($mid)) $high = $mid;
			else $low = $mid;
		}
		return $high + $interceptors + $capacity;
	}

	/** Missiles the domes stop at full charge. */
	private static function domes(array $defenses): int
	{
		self::requireMission('MissionCaseMIP');
		$capacity = 0;
		foreach (MissionCaseMIP::DOME_MISSILES as $id=>$capacityPerShield) {
			if (($defenses[$id] ?? 0) === 1) $capacity += $capacityPerShield;
		}
		return $capacity;
	}

	/**
	 * A strike of $missiles, as MissionCaseMIP resolves it: domes at full charge, then the interceptors, then the
	 * rest hits the main target first. Returns the missiles stopped and the defences destroyed.
	 */
	public static function strike(array $defenses, int $interceptors, int $attack, int $shield, int $primary, int $missiles): array
	{
		require_once __DIR__.'/missions/functions/calculateMIPAttack.php';
		$capacity = self::domes($defenses);
		$left = max(0, $missiles - $capacity);
		if ($left <= $interceptors) return [$missiles, []];
		if (!$defenses) return [$capacity + $interceptors, []];
		return [$capacity + $interceptors, array_filter(calculateMIPAttack($shield, $attack, $left, $defenses, $primary, $interceptors))];
	}

	public static function costs(array $user, array $planet, int $id, int $from, int $to, bool $batch): array
	{
		global $resource, $reslist;
		require_once 'includes/classes/class.BuildFunctions.php';
		if ($to <= $from || (!$batch && $to > 255)) return [];
		if (in_array($id, $reslist['tech']) && !isset($planet[$resource[31].'_inter'])) {
			$planet[$resource[31].'_inter'] = ResourceUpdate::getNetworkLevel($user, $planet);
		}
		$rows = $total = [];
		$seconds = 0;
		for ($n = $from + 1; $n <= $to; $n++) {
			$level = $batch ? $to - $from : $n;
			$price = BuildFunctions::getElementPrice($user, $planet, $id, false, $level);
			$time = $batch ? $level * BuildFunctions::getBuildingTime($user, $planet, $id)
				: BuildFunctions::getBuildingTime($user, $planet, $id, $price);
			if (!is_finite($time) || $time > PHP_INT_MAX - $seconds) break;
			$seconds += $time;
			foreach ($price as $key=>$value) $total[$key] = ($total[$key] ?? 0) + $value;
			$rows[$level] = ['price'=>$price, 'time'=>self::shortTime($time)];
			if ($batch) break;
		}
		if (count($rows) > 1) $rows['total'] = ['price'=>$total,'time'=>self::shortTime($seconds)];
		return $rows;
	}

	/**
	 * Boîte aux Lettres from level $from to $to, as DmMailCronjob runs at 23 h: each level gives 100 x level dark
	 * matter, and a night with all of it unspent fills the gauge to the next level: one night per level at best.
	 *
	 * @return array<int, array{dm: int, nights: int}>
	 */
	public static function mailbox(int $from, int $to): array
	{
		$rows = [];
		require_once __DIR__.'/cronjob/DmMailCronjob.class.php';
		for ($n = max($from + 1, 2); $n <= $to; $n++) {
			$rows[$n] = ['dm' => DmMailCronjob::amount($n), 'nights' => $n - max($from, 1)];
		}
		return $rows;
	}

	/**
	 * What the browser needs to count a planet's production as ResourceUpdate::ReBuildCache does, at full
	 * production: the formulas of the vars (as JavaScript), the bonuses and the speeds of the universe.
	 * Null when a formula is not one the browser can run.
	 *
	 * @param list<int> $ids producing elements to simulate
	 * @param array $planet the planet or moon simulated, for its basic income
	 */
	public static function productionModel(array $ids, array $planet): ?array
	{
		global $ProdGrid, $resource, $reslist;
		$config = Config::get();
		$formulas = [];
		foreach ($ids as $id) {
			foreach (array_filter((array) ($ProdGrid[$id]['production'] ?? [])) as $res => $php) {
				$js = self::jsFormula((string) $php);
				if ($js === null) return null;
				$formulas[$id][$res] = $js;
			}
		}
		$basic = [];
		foreach ($reslist['resstype'][1] as $res) $basic[$res] = ResourceUpdate::basicIncomeOf($planet, $config, $res) * $config->resource_multiplier;
		foreach ($reslist['resstype'][2] as $res) $basic[$res] = ResourceUpdate::basicIncomeOf($planet, $config, $res) * $config->energySpeed;
		$position = [];
		foreach (ResourceUpdate::POSITION_BONUS as $planet => $bonus) {
			$position[$planet] = array_combine(array_keys(ResourceUpdate::RESOURCE_TECHS), $bonus);
		}
		return [
			'formulas' => $formulas,
			'full' => ResourceUpdate::FULL_PRODUCTION,
			'energy' => (int) $reslist['resstype'][2][0],
			'energyTech' => ResourceUpdate::ENERGY_TECH,
			'position' => $position,
			'techs' => ResourceUpdate::RESOURCE_TECHS,
			'techBonus' => ResourceUpdate::RESOURCE_TECH_BONUS,
			'resourceSpeed' => (float) $config->resource_multiplier,
			'energySpeed' => (float) $config->energySpeed,
			'basic' => $basic,
		];
	}

	/**
	 * A production formula of the vars in JavaScript: its variables read from v, pow() as Math.pow. Null for
	 * anything else than numbers, + - * /, brackets and these.
	 */
	public static function jsFormula(string $php): ?string
	{
		$names = 'BuildLevelFactor|BuildLevel|BuildTemp|BuildEnergy';
		$js = preg_replace(['/\$('.$names.')\b/', '/\bpow\(/'], ['v.$1', 'Math.pow('], rtrim(trim($php), "; \t\n"));
		$rest = preg_replace('/Math\.pow\(|v\.(?:'.$names.')\b|\d+(?:\.\d+)?|[-+*\/(),\s]/', '', $js);
		return $rest === '' && $js !== '' ? $js : null;
	}

	/**
	 * Fields and highest temperature of a new colony by position, from PlanetData, as the colonisation preview
	 * of the fleet page counts the fields.
	 *
	 * @return array<int, array{fields: array{0: int, 1: int}, temp: array{0: int, 1: int}}>
	 */
	public static function colonies(): array
	{
		require_once 'includes/pages/game/ShowFleetStep2Page.class.php';
		$planetFields = $planetTemperatures = [];
		require 'includes/PlanetData.php';
		$rows = [];
		foreach ($planetTemperatures as $position => $temperature) {
			$rows[$position] = [
				'fields' => ShowFleetStep2Page::positionFieldRange($position, (float) Config::get()->planet_factor),
				'temp' => $temperature,
			];
		}
		return $rows;
	}

	/**
	 * Fewest probes per part of a spy report by gap between the sender's and the target's spy level, from
	 * MissionCaseSpy: from the gap where the target hides all but the resources to the one where one probe sees
	 * everything. A gap past either end reads as that end.
	 *
	 * @return array{minLevel: int, gaps: array<int, array<string, ?int>>}
	 */
	public static function probes(): array
	{
		self::requireMission('MissionCaseSpy');
		$min = MissionCaseSpy::MIN_LEVEL;
		$row = static fn(int $gap) => MissionCaseSpy::probesNeeded($min + max(0, $gap), $min + max(0, -$gap));
		$gaps = [0 => $row(0)];
		for ($gap = -1; $gap > -100 && count(array_filter($gaps[$gap + 1])) > 1; $gap--) $gaps[$gap] = $row($gap);
		for ($gap = 1; $gap < 100 && max($gaps[$gap - 1]) > 1; $gap++) $gaps[$gap] = $row($gap);
		ksort($gaps);
		return ['minLevel' => $min, 'gaps' => $gaps];
	}

	/** A duration without its leading zero units, so the cost table fits a phone: 6s, 1m 48s, 1h 05m 39s. */
	public static function shortTime(float $seconds): string
	{
		global $LNG;
		$seconds = (int) floor($seconds);
		// Past two months, in words down to the hour: 44 millénaires, 748 ans, 10 mois, 9 jours, 8 heures.
		// Above: mégannées (a million years) and éons (a billion).
		// A year has 365 days, a month a twelfth of it (730 hours).
		if ($seconds >= 60 * 86400) {
			$hours = intdiv($seconds, 3600);
			$inYear = $hours % 8760;
			$words = [];
			$years = intdiv($hours, 8760);
			foreach ([[intdiv($years, 1000000000), 'eon'], [intdiv($years, 1000000) % 1000, 'megayear'],
				[intdiv($years, 1000) % 1000, 'millennium'], [$years % 1000, 'year'],
				[intdiv($inYear, 730), 'month'], [intdiv($inYear % 730, 24), 'day'], [$inYear % 730 % 24, 'hour']] as [$value, $unit]) {
				if ($value > 0) {
					$words[] = pretty_number($value).' '.$LNG['long_time'][$unit][$value > 1 ? 1 : 0];
				}
			}
			return implode(', ', $words);
		}
		$parts = [
			[intdiv($seconds, 86400), $LNG['short_day']],
			[intdiv($seconds, 3600) % 24, $LNG['short_hour']],
			[intdiv($seconds, 60) % 60, $LNG['short_minute']],
			[$seconds % 60, $LNG['short_second']],
		];
		while (count($parts) > 1 && $parts[0][0] === 0) array_shift($parts);
		$out = [];
		foreach ($parts as $i => [$value, $unit]) $out[] = ($i ? sprintf('%02d', $value) : $value).$unit;
		return implode(' ', $out);
	}
}
