<?php

/**
 * Card summary of a spy report, computed when the page is shown (nothing is stored):
 * resources as seen, then fleet and defence points (cost / 1000) with their biggest element.
 * A section the probes did not reach is null, never 0.
 */
class SpyReportSummary
{
	/** Ship class icon by element id; a ship missing here uses the generic icon. */
	private const SHIP_CLASS_ICON = array(
		'fregate'			=> array(204, 205, 223, 234, 240, 248),
		'bombardier'		=> array(211),
		'escorte'			=> array(206, 224, 242, 250, 266, 267, 268, 269, 270, 271, 272, 273, 280),
		'cuirasse'			=> array(207, 213, 215, 221, 222, 235, 236, 237, 243, 244, 245, 251, 252, 253),
		'capital'			=> array(214, 216, 218, 225, 233, 246, 247, 254, 255, 274),
		'auxiliaire'		=> array(202, 203, 208, 209, 210, 217, 219, 220, 226, 232, 241, 249),
		'orbital'			=> array(212, 227, 228, 229, 230, 231),
		'chasseur-embarque'	=> array(256, 257, 258, 259, 260, 261, 262, 263, 264, 265),
		'production-masse'	=> array(275, 276, 277, 278, 279),
	);

	private const SHIELD_IDS = array(407, 408, 409, 412);

	/** Defence tiers by unit cost in metal equivalent (4:2:1). */
	private const DEFENCE_LIGHT_BELOW = 10000;
	private const DEFENCE_MEDIUM_BELOW = 100000;

	/** Ranking points of one unit, as the statistics count them (ExpeditionLog::points). */
	public static function elementPoints(int $elementId, array $pricelist, $statSettings): float
	{
		require_once __DIR__.'/ExpeditionLog.class.php';
		return isset($pricelist[$elementId]['cost']) ? ExpeditionLog::points($pricelist[$elementId]['cost'], $statSettings) : 0.0;
	}

	public static function classIcon(int $elementId, array $pricelist): string
	{
		if ($elementId === 502 || $elementId === 503) {
			return 'missile-' . $elementId;
		}
		if (in_array($elementId, self::SHIELD_IDS, true)) {
			return 'bouclier';
		}
		if ($elementId >= 400 && $elementId < 500) {
			$cost = $pricelist[$elementId]['cost'] ?? array();
			$value = SpyReportStore::metalEquivalent(array(
				901 => $cost[901] ?? 0,
				902 => $cost[902] ?? 0,
				903 => $cost[903] ?? 0,
			));
			if ($value < self::DEFENCE_LIGHT_BELOW) {
				return 'def-leger';
			}
			return $value < self::DEFENCE_MEDIUM_BELOW ? 'def-moyen' : 'def-lourd';
		}
		foreach (self::SHIP_CLASS_ICON as $icon => $ids) {
			if (in_array($elementId, $ids, true)) {
				return $icon;
			}
		}
		return 'hors-classe';
	}

	/**
	 * @param array<int, array<int, int|float>> $payload decoded payload
	 * @return array{total: float, top: int, count: float, share: float}|null null when the section was not seen
	 */
	public static function sectionPoints(array $payload, int $classId, array $pricelist, $statSettings): ?array
	{
		if (!array_key_exists($classId, $payload)) {
			return null;
		}
		$total = 0.0;
		$top = 0;
		$topValue = 0.0;
		$topCount = 0;
		foreach ($payload[$classId] as $elementId => $count) {
			$value = (float) $count * self::elementPoints((int) $elementId, $pricelist, $statSettings);
			$total += $value;
			if ($value > $topValue) {
				$topValue = $value;
				$top = (int) $elementId;
				$topCount = $count;
			}
		}
		return array(
			'total'	=> $total,
			'top'	=> $top,
			'count'	=> $topCount,
			'share'	=> $total > 0 ? $topValue / $total : 0.0,
		);
	}

	/**
	 * @param array<int, array<int, int|float>> $payload decoded payload
	 * @return array{resources: array<int, int|float>|null, fleet: array|null, defense: array|null}
	 */
	public static function summarize(array $payload, array $pricelist, $statSettings): array
	{
		$resources = null;
		if (array_key_exists(900, $payload)) {
			$seen = $payload[900];
			$resources = array(
				901 => $seen[901] ?? 0,
				902 => $seen[902] ?? 0,
				903 => $seen[903] ?? 0,
			);
		}
		return array(
			'resources'	=> $resources,
			'fleet'		=> self::sectionPoints($payload, 200, $pricelist, $statSettings),
			'defense'	=> self::sectionPoints($payload, 400, $pricelist, $statSettings),
		);
	}

	/**
	 * Short age of a report: "12 min", "5 h", "1 j 4 h", "6 j".
	 *
	 * @param array<string, string>|ArrayAccess $lang
	 */
	public static function age(int $seconds, $lang): string
	{
		$minutes = intdiv(max(0, $seconds), 60);
		$hours = intdiv($minutes, 60);
		$days = intdiv($hours, 24);
		if ($minutes < 60) {
			return sprintf($lang['spy_age_min'], $minutes);
		}
		if ($hours < 24) {
			return sprintf($lang['spy_age_hour'], $hours);
		}
		if ($days < 3) {
			return sprintf($lang['spy_age_day_hour'], $days, $hours % 24);
		}
		return sprintf($lang['spy_age_day'], $days);
	}

	/** Oldest age shortAge() spells out, in days; older reports read "+30j". */
	public const SHORT_AGE_MAX_DAYS = 30;

	/**
	 * Compact age, three characters at most (a card's report menu): minutes within the first hour, then hours,
	 * then days, then "+30j".
	 *
	 * @param array<string, string> $lang
	 */
	public static function shortAge(int $seconds, $lang): string
	{
		$minutes = intdiv(max(0, $seconds), 60);
		$hours = intdiv($minutes, 60);
		$days = intdiv($hours, 24);
		if ($minutes < 60) {
			return sprintf($lang['spy_age_short_min'], $minutes);
		}
		if ($hours < 24) {
			return sprintf($lang['spy_age_short_hour'], $hours);
		}
		if ($days <= self::SHORT_AGE_MAX_DAYS) {
			return sprintf($lang['spy_age_short_day'], $days);
		}
		return sprintf($lang['spy_age_short_more'], self::SHORT_AGE_MAX_DAYS);
	}
}
