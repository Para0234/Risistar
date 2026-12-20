<?php

/**
 * The fleet map of the admin panel (Flottes › Carte): the universe's planets, its flights live or replayed from
 * %%LOG_FLEETS%%, and the battle report of each fight. Read only, one universe at a time.
 */
final class FleetMap
{
	/** Flight flags sent to scripts/admin/fleetMap.js. */
	public const RECALLED	= 1;
	public const DESTROYED	= 2;
	public const ONE_WAY	= 4;

	/** Flights last a few days at most: those that left earlier are over when a replay starts. */
	private const LONGEST_FLIGHT = 10 * 86400;

	private const COLUMNS = 'l.fleet_id, l.fleet_owner, l.fleet_mission, l.fleet_amount, l.fleet_group,
		l.fleet_start_galaxy, l.fleet_start_system, l.fleet_start_planet, l.fleet_start_type,
		l.fleet_end_galaxy, l.fleet_end_system, l.fleet_end_planet, l.fleet_end_type, l.fleet_target_owner,
		l.start_time, l.fleet_start_time, l.fleet_end_stay, l.fleet_end_time';

	/** Planets and moons standing now, with their owners and alliances. */
	public static function universe(int $universe): array
	{
		$db		= Database::get();
		$planets	= $db->select('SELECT id, id_owner, galaxy, `system`, planet, planet_type, name, lair_tier, moon_role,
			moon_arrival, moon_departure, moon_origin
			FROM %%PLANETS%% WHERE universe = :universe AND destruyed = 0 AND id_owner > 0;', [':universe' => $universe]);
		$users	= $db->select('SELECT u.id, u.username, u.ally_id, a.ally_tag, u.urlaubs_modus, u.onlinetime
			FROM %%USERS%% u LEFT JOIN %%ALLIANCE%% a ON a.id = u.ally_id WHERE u.universe = :universe;', [':universe' => $universe]);

		$players = [];
		foreach ($users as $user) {
			$state = $user['urlaubs_modus'] ? 'v' : ($user['onlinetime'] < TIMESTAMP - INACTIVE ? 'i' : '');
			$players[$user['id']] = [$user['username'], (string) ($user['ally_tag'] ?? ''), $state];
		}
		return [
			'players'	=> (object) $players,
			'planets'	=> array_map(static fn($p) => [(int) $p['id'], (int) $p['id_owner'], (int) $p['galaxy'], (int) $p['system'],
				(int) $p['planet'], (int) $p['planet_type'], $p['name'], (int) $p['lair_tier'], (int) $p['moon_role'],
				CorsairMoons::away($p) ? [(int) $p['moon_arrival'], (int) $p['moon_departure'], (int) $p['moon_origin']] : null], $planets),
		];
	}

	/** The fleets now in flight. */
	public static function live(int $universe): array
	{
		$rows = Database::get()->select('SELECT '.self::COLUMNS.', l.hasCanceled, 0 AS fleet_state, l.fleet_mess, NULL AS outcome
			FROM %%FLEETS%% l WHERE l.fleet_universe = :universe;', [':universe' => $universe]);
		return self::pack($rows);
	}

	/** Every flight in the air at some point between $from and $to, the fleets still flying included. */
	public static function between(int $universe, int $from, int $to): array
	{
		$rows = Database::get()->select('SELECT '.self::COLUMNS.', l.hasCanceled, l.fleet_state, l.fleet_mess, NULL AS outcome
			FROM %%LOG_FLEETS%% l
			WHERE l.fleet_id >= :first AND l.fleet_universe = :universe AND l.start_time < :to AND l.fleet_end_time >= :from;', [
			':first'	=> self::firstIdSince($from - self::LONGEST_FLIGHT),
			':universe'	=> $universe,
			':from'		=> $from,
			':to'		=> $to,
		]);
		$lost = array_column(Database::get()->select('SELECT fleet_id, outcome, ended_at FROM %%EXPEDITION_LOG%%
			WHERE universe = :universe AND ended_at >= :from AND outcome IN (:destroyed, :blackHole);', [
			':universe'		=> $universe,
			':from'			=> $from - self::LONGEST_FLIGHT,
			':destroyed'	=> ExpeditionRules::OUTCOME_DESTROYED,
			':blackHole'	=> ExpeditionRules::OUTCOME_BLACK_HOLE,
		]), null, 'fleet_id');
		foreach ($rows as &$row) {
			if ($row['fleet_mission'] == 15 && isset($lost[$row['fleet_id']])) {
				$loss = $lost[$row['fleet_id']];
				$row['outcome'] = $loss['outcome'];
				$row['fleet_end_stay'] = $row['fleet_end_time'] = $loss['ended_at'];
			}
		}
		unset($row);
		return self::pack($rows);
	}

	/** Ids follow the launches, and the log has no index on time: the first one launched at $time or later. */
	private static function firstIdSince(int $time): int
	{
		$db		= Database::get();
		$low	= 1;
		$high	= (int) $db->selectSingle('SELECT MAX(fleet_id) AS id FROM %%LOG_FLEETS%%;', [], 'id') + 1;
		while ($low < $high) {
			$middle	= intdiv($low + $high, 2);
			$row	= $db->selectSingle('SELECT fleet_id, start_time FROM %%LOG_FLEETS%% WHERE fleet_id >= :id ORDER BY fleet_id LIMIT 1;',
				[':id' => $middle]);
			if (!$row || $row['start_time'] >= $time) {
				$high = $middle;
			} else {
				$low = (int) $row['fleet_id'] + 1;
			}
		}
		return $low;
	}

	private static function pack(array $rows): array
	{
		$flights = [];
		foreach ($rows as $row) {
			$flights[] = self::flight($row);
		}
		return ['flights' => $flights, 'fights' => self::fights($flights)];
	}

	/**
	 * [id, owner, mission, from [g,s,p,type], to [g,s,p,type], target owner, departure, arrival, end of the stay,
	 *  return, flags, ships, group]
	 */
	public static function flight(array $row): array
	{
		$mission	= (int) $row['fleet_mission'];
		$recalled	= !empty($row['hasCanceled']);
		$amount		= (float) $row['fleet_amount'];
		$flags		= 0;
		if ($recalled) {
			$flags |= self::RECALLED;
		}
		// The log marks a fleet lost in a fight and a recalled one alike (fleet_state 2); only the second is cancelled.
		if ((!$recalled && $row['fleet_state'] == FLEET_HOLD) || $row['outcome'] === ExpeditionRules::OUTCOME_DESTROYED
			|| $row['outcome'] === ExpeditionRules::OUTCOME_BLACK_HOLE) {
			$flags |= self::DESTROYED;
		}
		// Deployments and missiles never come back, nor does a lone colonizer unless the mission sent it back.
		if (!$recalled && $row['fleet_mess'] != FLEET_RETURN && (in_array($mission, [4, 10], true) || ($mission === 7 && $amount <= 1))) {
			$flags |= self::ONE_WAY;
		}
		return [
			(int) $row['fleet_id'], (int) $row['fleet_owner'], $mission,
			[(int) $row['fleet_start_galaxy'], (int) $row['fleet_start_system'], (int) $row['fleet_start_planet'], (int) $row['fleet_start_type']],
			[(int) $row['fleet_end_galaxy'], (int) $row['fleet_end_system'], (int) $row['fleet_end_planet'], (int) $row['fleet_end_type']],
			(int) $row['fleet_target_owner'],
			(int) $row['start_time'], (int) $row['fleet_start_time'], max((int) $row['fleet_end_stay'], $recalled ? 0 : (int) $row['fleet_start_time']),
			(int) $row['fleet_end_time'], $flags, $amount, (int) $row['fleet_group'],
		];
	}

	/**
	 * The battle reports of these flights: [report id, time, flight id]. A report keeps the second of the impact and the
	 * players' ids; when one player has several fights in reach, its own coordinates decide, then for expeditions the
	 * second each one plays its hours. A report that still fits several expeditions is left out.
	 */
	private static function fights(array $flights): array
	{
		$byOwner	= [];
		$from		= PHP_INT_MAX;
		$to			= 0;
		foreach ($flights as $flight) {
			if (in_array($flight[2], [1, 2, 9, 15], true) && $flight[7] <= TIMESTAMP) {
				$byOwner[$flight[1]][]	= $flight;
				$from	= min($from, $flight[7]);
				$to		= max($to, $flight[2] === 15 ? $flight[8] : $flight[7]);
			}
		}
		if (!$byOwner) {
			return [];
		}
		$reports = Database::get()->select('SELECT rid, time, attacker FROM %%RW%% WHERE time BETWEEN :from AND :to ORDER BY time;',
			[':from' => $from, ':to' => $to]);
		$found	= [];
		$unsure	= [];
		foreach ($reports as $report) {
			$near = [];
			foreach (array_filter(explode(',', $report['attacker'])) as $owner) {
				foreach ($byOwner[$owner] ?? [] as $flight) {
					if ($flight[2] === 15 ? $flight[7] <= $report['time'] && $report['time'] <= $flight[8] : $flight[7] == $report['time']) {
						$near[] = $flight;
					}
				}
			}
			if ($near) {
				$found[$report['rid']] = [(int) $report['time'], $near];
				if (count($near) > 1) {
					$unsure[] = $report['rid'];
				}
			}
		}
		$hoursConfig = ExpeditionConfig::load(Universe::getEmulated());
		foreach (array_chunk($unsure, 200) as $rids) {
			$names = array_map(static fn($i) => ':rid'.$i, array_keys($rids));
			foreach (Database::get()->select('SELECT rid, raport FROM %%RW%% WHERE rid IN ('.implode(', ', $names).');', array_combine($names, $rids)) as $row) {
				[$time, $near]	= $found[$row['rid']];
				$target	= array_map('intval', (CombatReportCodec::decode($row['raport']) ?: [])['koords'] ?? []);
				$near	= array_values(array_filter($near, static fn($flight) => $flight[4] === $target));
				// Allied fleets of one attack share the target and the second: any of them leads to the report.
				if (count($near) > 1 && $near[0][2] === 15) {
					$near = array_values(array_filter($near, static fn($flight) => self::playsAt($flight, $time, $hoursConfig)));
					$near = count($near) === 1 ? $near : [];
				}
				$found[$row['rid']][1] = $near;
			}
		}
		$fights = [];
		foreach ($found as $rid => [$time, $near]) {
			if ($near) {
				$fights[] = [(string) $rid, $time, $near[0][0]];
			}
		}
		return $fights;
	}

	/** True when one of the hours of expedition $flight is played at $time. */
	private static function playsAt(array $flight, int $time, array $config): bool
	{
		$hours = ExpeditionRules::holdHours($flight[8] - $flight[7], Config::get(Universe::getEmulated())->halt_speed, false, $config);
		for ($hour = 1; $hour <= $hours; $hour++) {
			if (ExpeditionRules::hourEventTime($flight[7], $flight[8], $hours, $hour, $flight[0]) === $time) {
				return true;
			}
		}
		return false;
	}

	/** The ships and cargo of one flight, as it stands now or as the log keeps it. */
	public static function cargo(int $universe, int $id): array
	{
		$columns	= 'fleet_array, fleet_resource_metal, fleet_resource_crystal, fleet_resource_deuterium, fleet_resource_darkmatter';
		$params		= [':id' => $id, ':universe' => $universe];
		$row		= Database::get()->selectSingle('SELECT '.$columns.' FROM %%FLEETS%% WHERE fleet_id = :id AND fleet_universe = :universe;', $params)
			?: Database::get()->selectSingle('SELECT '.$columns.' FROM %%LOG_FLEETS%% WHERE fleet_id = :id AND fleet_universe = :universe;', $params);
		if (!$row) {
			return [];
		}
		return [
			'ships'	=> self::named(FleetFunctions::unserialize($row['fleet_array'])),
			'cargo'	=> self::named([901 => $row['fleet_resource_metal'], 902 => $row['fleet_resource_crystal'],
				903 => $row['fleet_resource_deuterium'], 921 => $row['fleet_resource_darkmatter']]),
		];
	}

	/** A report in short: who won, each side's ships before and after, the losses, loot and debris. */
	public static function fight(string $rid, array $user): array
	{
		$report = ShowRaportPage::visibleReport($rid, $user);
		if ($report === null) {
			return ['refused' => $GLOBALS['LNG']['sys_raport_lost_contact']];
		}
		if (empty($report['rounds'])) {
			return [];
		}
		$last	= $report['rounds'][array_key_last($report['rounds'])];
		$sides	= [];
		foreach (['attacker', 'defender'] as $n => $side) {
			$before	= self::ships($report['rounds'][0][$side] ?? []);
			$after	= self::ships($last[$side] ?? []);
			$names	= [];
			foreach ($report['rounds'][0][$side] ?? [] as $player) {
				$names[$player['userID']] = $report['players'][$player['userID']]['name'] ?? '';
			}
			$ships = [];
			foreach (self::named($before) as $id => [$name, $amount]) {
				$ships[] = [$name, $amount, (float) ($after[$id] ?? 0)];
			}
			$sides[] = ['names' => implode(' & ', array_filter($names)), 'lost' => (float) $report['units'][$n], 'ships' => $ships];
		}
		return [
			'result'	=> $report['result'],
			'sides'		=> $sides,
			'loot'		=> self::named((array) $report['steal']),
			'debris'	=> self::named((array) $report['debris']),
		];
	}

	/** @return array<int, float> */
	private static function ships(array $fleets): array
	{
		$ships = [];
		foreach ($fleets as $fleet) {
			foreach ($fleet['ships'] as $id => $ship) {
				$ships[$id] = ($ships[$id] ?? 0) + $ship[0];
			}
		}
		return $ships;
	}

	/** id => [name, amount], without the empty ones. */
	private static function named(array $amounts): array
	{
		global $LNG;
		$named = [];
		foreach ($amounts as $id => $amount) {
			if ($amount > 0) {
				$named[$id] = [$LNG['tech'][$id] ?? (string) $id, (float) $amount];
			}
		}
		return $named;
	}
}
