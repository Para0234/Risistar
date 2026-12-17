<?php

class PlayerPlacement
{
	public const HOME_POSITION = 6;

	private const RESERVED_GALAXY = 1;
	private const RESERVE_MIN_SYSTEMS = 100;
	// Draw weight of a free system: 10, 100 or 1000 when the nearest human planet is
	// 1, 2 or 3+ systems away, so new players rarely land next to someone.
	private const NEIGHBOUR_WEIGHT_BASE = 10;
	private const MAX_NEIGHBOUR_DISTANCE = 3;

	// Keyed by galaxy, then system. Reserve individual positions as a list.
	// A system whose home position is reserved takes no new home.
	private const RESERVED_POSITIONS = [];

	// Placement rules of a universe: its size and the spawn_* settings of the universe admin page.
	public static function rules(Config $config): array
	{
		return [
			'galaxies' => (int) $config->max_galaxy,
			'systems' => (int) $config->max_system,
			'positions' => (int) $config->max_planets,
			'center' => (int) $config->spawn_center,
			'width' => (int) $config->spawn_width,
			'grow' => (int) $config->spawn_grow,
			'fill' => (int) $config->spawn_fill,
			'reserved' => (int) $config->spawn_reserved,
			'neighbours' => (int) $config->spawn_neighbours,
			'one_per_system' => (int) $config->spawn_one_per_system,
		];
	}

	// Called with the universe registration lock held.
	public static function assign($universe, array $rules, ?callable $random = null): array
	{
		$db = Database::get();
		$params = [':uni' => $universe];
		$planets = $db->select('SELECT p.galaxy, p.`system`, p.planet, p.id_owner, p.destruyed, u.is_corsair, u.class_corsair
			FROM %%PLANETS%% p LEFT JOIN %%USERS%% u ON u.id = p.id_owner
			WHERE p.universe = :uni AND p.planet_type = 1', $params);
		if (!Corsairs::enabled($universe)) {
			$planets = array_map(fn ($planet) => ['is_corsair' => 0, 'class_corsair' => 0] + $planet, $planets);
		}
		$zones = $db->select('SELECT galaxy, expansions FROM %%PLACEMENT_ZONES%% WHERE universe = :uni', $params);
		$saved = array_column($zones, 'expansions', 'galaxy');
		$expansions = $saved;
		$result = self::draw($planets, $rules,
			self::RESERVED_POSITIONS, $random, $expansions);
		foreach ($expansions as $galaxy => $count) {
			if ($count > ($saved[$galaxy] ?? 0)) {
				$db->insert('INSERT INTO %%PLACEMENT_ZONES%% (universe, galaxy, expansions)
					VALUES (:uni, :galaxy, :count) ON DUPLICATE KEY UPDATE expansions = VALUES(expansions)',
					$params + [':galaxy' => $galaxy, ':count' => $count]);
			}
		}
		return $result;
	}

	public static function center(array $rules): int
	{
		return min($rules['center'], intdiv($rules['systems'] + 1, 2));
	}

	/**
	 * Zone bounds after $count growths. Growth that would pass one edge of the galaxy goes to the other side.
	 *
	 * @return array{int, int}
	 */
	public static function bounds(array $rules, int $count): array
	{
		$systems = $rules['systems'];
		$center = self::center($rules);
		$half = $rules['width'] + $rules['grow'] * $count;
		$low = $center - $half;
		$high = $center + $half;
		if ($low < 1) {
			$high += 1 - $low;
			$low = 1;
		}
		if ($high > $systems) {
			$low -= $high - $systems;
			$high = $systems;
		}
		return [max(1, $low), $high];
	}

	/**
	 * Systems that never take a new home, keyed by galaxy: [first, last]. Players can still colonise them.
	 *
	 * @return array<int, array{int, int}>
	 */
	public static function reservedSystems(array $rules): array
	{
		$systems = $rules['systems'];
		// Small galaxies (tests, private universes) keep every system.
		if (!$rules['reserved'] || $systems < self::RESERVE_MIN_SYSTEMS) {
			return [];
		}
		$center = self::center($rules);
		return [self::RESERVED_GALAXY => [
			max(1, $center - $rules['reserved']),
			min($systems, $center + $rules['reserved']),
		]];
	}

	public static function draw(array $planets, array $rules,
		array $reservedPositions = self::RESERVED_POSITIONS,
		?callable $random = null, array &$expansions = []): array
	{
		$random ??= 'random_int';
		$home = min($rules['positions'], self::HOME_POSITION);
		$reservedRanges = self::reservedSystems($rules);
		$taken = $human = $reservedSystems = [];
		foreach ($planets as $planet) {
			$g = $planet['galaxy'];
			$s = $planet['system'];
			$taken[$g][$s][$planet['planet']] = true;
			// NPC and Corsair-class systems take no new home.
			if (!empty($planet['is_corsair']) || !empty($planet['class_corsair'])) {
				$reservedSystems[$g][] = $s;
			} elseif ($planet['id_owner'] > 0 && empty($planet['destruyed'])) {
				$human[$g][$s] = true;
			}
		}

		for ($g = 1; $g <= $rules['galaxies']; $g++) {
			$excluded = array_flip($reservedSystems[$g] ?? []);
			[$reservedLow, $reservedHigh] = $reservedRanges[$g] ?? [0, -1];
			while (true) {
				[$low, $high] = self::bounds($rules, $expansions[$g] ?? 0);
				$eligible = $occupied = 0;
				$free = [];
				for ($s = $low; $s <= $high; $s++) {
					if (isset($excluded[$s]) || ($s >= $reservedLow && $s <= $reservedHigh)
						|| in_array($home, $reservedPositions[$g][$s] ?? [])) {
						continue;
					}
					// Count each eligible system once if it contains an active human planet,
					// including colonies. Systems with a taken home position still count.
					$eligible++;
					if (isset($human[$g][$s])) {
						$occupied++;
						if ($rules['one_per_system']) {
							continue;
						}
					}
					if (!isset($taken[$g][$s][$home])) {
						$free[] = $s;
					}
				}
				$atBounds = !$rules['grow'] || ($low === 1 && $high === $rules['systems']);
				if ($free && ($atBounds || 100 * $occupied < $rules['fill'] * $eligible)) {
					if (!$rules['neighbours']) {
						return [$g, $free[$random(1, count($free)) - 1], $home];
					}
					$weights = [];
					foreach ($free as $s) {
						$distance = self::MAX_NEIGHBOUR_DISTANCE;
						foreach (array_keys($human[$g] ?? []) as $neighbour) {
							$distance = min($distance, abs($neighbour - $s));
						}
						$weights[$s] = self::NEIGHBOUR_WEIGHT_BASE ** $distance;
					}
					$ticket = $random(1, array_sum($weights));
					foreach ($weights as $s => $weight) {
						$ticket -= $weight;
						if ($ticket <= 0) {
							return [$g, $s, $home];
						}
					}
				}
				if ($atBounds) {
					break;
				}
				$expansions[$g] = ($expansions[$g] ?? 0) + 1;
			}
		}
		throw new RuntimeException('No assignable home planet remains.');
	}
}
