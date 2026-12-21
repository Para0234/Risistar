<?php

/**
 * Season 20 combat engine: the level chosen by the staff, the optional timing of real battles and the bench.
 *
 * The two engines share class names, so one request plays every battle at one level:
 * defineLevel() must run before the engine is included (includes/classes/missions/functions/calculateAttack.php).
 */
class CombatEngine
{
	const LEVEL_S19		= 0;
	const LEVEL_S20	= 2;
	const DEFAULT_LEVEL	= self::LEVEL_S20;

	const LEVELS = array(
		self::LEVEL_S19 => 'opbe-s19',
		self::LEVEL_S20 => 'ronch',
	);

	/** Hours the timing of battles stays on once switched on: it turns itself off. */
	const TELEMETRY_HOURS	= 48;
	/** Days a timing row is kept. */
	const TELEMETRY_DAYS	= 14;
	/** Rows read for the summary. */
	const SUMMARY_ROWS		= 5000;
	/** Seconds a bench may run: it stops before the next battle once past it. */
	const BENCH_BUDGET		= 20.0;

	private static $level	= null;

	/**
	 * Public S20 tables for the worker. Use the vars cache loaded by includes/vars.php.
	 * No player data or full configuration objects cross the JSON boundary.
	 */
	public static function simulatorData(): array
	{
		global $CombatCaps, $pricelist, $reslist;
		require_once __DIR__.'/Lairs.class.php';
		require_once __DIR__.'/ExpeditionLog.class.php';
		require_once __DIR__.'/VarsLookup.class.php';
		require_once __DIR__.'/../libs/ronch/constants/battle_constants.php';

		$config = Config::get(ROOT_UNI);
		$noDebris = Lairs::noDebris();
		$units = [];
		foreach (array_merge($reslist['fleet'], $reslist['defense']) as $id) {
			$stats = $CombatCaps[$id];
			$cost = $pricelist[$id]['cost'];
			$units[$id] = [
				'attack' => (float) $stats['attack'],
				'shield' => (float) $stats['shield'],
				'hull' => COST_TO_ARMOUR * ($cost[901] + $cost[902]),
				'cost' => [(int) $cost[901], (int) $cost[902], (int) ($cost[903] ?? 0)],
				'class' => $id > 100 && $id < 300 ? 'Ship' : 'Defense',
				'shipclass' => (int) ($pricelist[$id]['shipclass'] ?? 0),
				'nodebris' => isset($noDebris[$id]),
			];
		}
		foreach (array_keys($units) as $id) {
			$units[$id]['rf'] = array_map('intval', array_intersect_key($CombatCaps[$id]['sd'] ?? [], $units));
			// Ships it brings into the fight, as MissionCaseAttack adds them (the QuatSansDisse's DéDéBé).
			$vars = VarsLookup::get($id);
			if ($vars && !empty($vars['carriercapacity'])) {
				$units[$id]['carries'] = array_map('intval', array_intersect_key(FleetFunctions::unserialize($vars['carriercapacity']), $units));
			}
		}

		$constants = [];
		foreach ([
			'SHIELD_CELLS', 'ROUNDS', 'SHIELDS_TECH_INCREMENT_FACTOR', 'ARMOUR_TECH_INCREMENT_FACTOR',
			'WEAPONS_TECH_INCREMENT_FACTOR', 'COST_TO_ARMOUR', 'MIN_PROB_TO_EXPLODE',
			'DEFENSE_REPAIR_PROB', 'SHIP_REPAIR_PROB', 'USE_RF', 'HIST_BINS', 'HIST_HEAVY',
			'HIST_LAMBDA_EXACT', 'HIST_EXTRA_ROLLS', 'HIST_RANDOM', 'HIST_SMALL_STACK',
			'HIST_DRIZZLE', 'HIST_BOLT_SPLIT', 'HIST_BOLT_GAPS', 'HIST_EXACT_UNITS',
			'HIST_EXACT_HITS', 'HIST_STACK_HITS', 'HIST_QUAD', 'HIST_PMAX', 'HIST_JTRIM',
			'HIST_WALKS', 'HIST_WALK_MIN', 'HIST_NO_BOUNCE', 'REPAIRED_DO_DEBRIS'
		] as $name) {
			$constants[$name] = constant($name);
		}
		return [
			'units' => $units,
			'constants' => $constants,
			'debris' => ['Ship' => $config->Fleet_Cdr / 100, 'Defense' => $config->Defs_Cdr / 100],
			'moon' => ['factor' => (float) $config->moon_factor, 'cap' => (float) $config->moon_chance],
			'loot' => Lairs::LOOT_SHARE,
		];
	}

	/** The port owns the version string. Engine levels select implementations, not revisions. */
	public static function simulatorVersion(): ?string
	{
		static $version;
		if (!isset($version)) {
			$path = __DIR__.'/../../scripts/game/combat/engine.js';
			$header = is_readable($path) ? file_get_contents($path, false, null, 0, 4096) : '';
			$version = preg_match("/const ENGINE_VERSION\\s*=\\s*['\"]([^'\"]+)/", $header, $match) ? $match[1] : '';
		}
		return $version ?: null;
	}

	/** The level the staff chose (the default when the setting is missing or unknown). */
	public static function chosenLevel(): int
	{
		try {
			$config	= Config::get(ROOT_UNI);
			$level	= isset($config->combat_engine_level) ? (int) $config->combat_engine_level : self::DEFAULT_LEVEL;
		} catch (Throwable $e) {
			$level	= self::DEFAULT_LEVEL;
		}
		return isset(self::LEVELS[$level]) ? $level : self::DEFAULT_LEVEL;
	}

	/**
	 * Selects the engine directory, once per request, before the engine loads.
	 * @param int|null $forced a level to use instead of the chosen one (bench)
	 * @return int the level this request plays at
	 */
	public static function defineLevel(?int $forced = null): int
	{
		if (self::$level !== null) {
			return self::$level;
		}
		$level	= $forced ?? self::chosenLevel();
		return self::$level = isset(self::LEVELS[$level]) ? $level : self::DEFAULT_LEVEL;
	}

	public static function telemetryUntil(): int
	{
		try {
			$config	= Config::get(ROOT_UNI);
			return isset($config->combat_telemetry_until) ? (int) $config->combat_telemetry_until : 0;
		} catch (Throwable $e) {
			return 0;
		}
	}

	/**
	 * Keeps the measures of one battle while the timing is on. Never lets a failure reach the battle.
	 * @param array $stats	combatBattleStats(): engine, ms, peakMb, players, stacks and units per side, rounds
	 * @param string $source 'game' or 'bench'
	 */
	public static function record(array $stats, string $source = 'game'): void
	{
		$now	= defined('TIMESTAMP') ? TIMESTAMP : time();
		if ($source === 'game' && self::telemetryUntil() <= $now) {
			return;
		}
		$nested = false;
		try {
			$db = Database::get();
			if ($db->getTransactionDepth() > 0) {
				$db->beginTransaction();
				$nested = true;
			}
			$db->insert('INSERT INTO %%COMBAT_TELEMETRY%% SET `time` = :time, `source` = :source, `level` = :level,
				`engine` = :engine, `ms` = :ms, `peak_mb` = :peak, `units` = :units,
				`stacks` = :stacks, `players` = :players, `rounds` = :rounds;', array(
				':time'		=> $now,
				':source'	=> $source,
				':level'	=> self::$level ?? self::chosenLevel(),
				':engine'	=> (string) ($stats['engine'] ?? ''),
				':ms'		=> (float) ($stats['ms'] ?? 0),
				':peak'		=> (float) ($stats['peakMb'] ?? 0),
				':units'	=> min(4294967295, (float) ($stats['attackerUnits'] ?? 0) + (float) ($stats['defenderUnits'] ?? 0)),
				':stacks'	=> min(65535, (int) ($stats['attackerStacks'] ?? 0) + (int) ($stats['defenderStacks'] ?? 0)),
				':players'	=> min(255, (int) ($stats['attackerPlayers'] ?? 0) + (int) ($stats['defenderPlayers'] ?? 0)),
				':rounds'	=> min(255, (int) ($stats['rounds'] ?? 0)),
			));
			if ($nested) {
				$db->commit();
			}
		} catch (Throwable $e) {
			if ($nested) {
				$db->rollBack();
			}
			error_log('Combat timing not stored: '.$e->getMessage());
		}
	}

	/**
	 * The latest timing rows, summed up per source, level and size of battle.
	 */
	public static function summary(): array
	{
		$rows	= Database::get()->select('SELECT `source`, `level`, `ms`, `peak_mb`, `units`
			FROM %%COMBAT_TELEMETRY%% ORDER BY `id` DESC LIMIT '.self::SUMMARY_ROWS.';');
		$groups	= array();
		foreach ($rows as $row) {
			if ((int) $row['level'] === 1) {
				$row['level'] = self::LEVEL_S20;
			}
			$size	= $row['units'] <= 1000 ? 0 : ($row['units'] <= 20000 ? 1 : 2);
			$groups[$row['source'].'|'.$row['level'].'|'.$size][]	= $row;
		}
		ksort($groups);
		$out	= array();
		foreach ($groups as $key => $list) {
			list($source, $level, $size)	= explode('|', $key);
			$ms	= array_map('floatval', array_column($list, 'ms'));
			sort($ms);
			$out[]	= array(
				'source'	=> $source,
				'level'		=> (int) $level,
				'size'		=> (int) $size,
				'battles'	=> count($ms),
				'median'	=> $ms[(int) floor((count($ms) - 1) / 2)],
				'p90'		=> $ms[(int) floor((count($ms) - 1) * 0.9)],
				'max'		=> end($ms),
				'peak'		=> max(array_map('floatval', array_column($list, 'peak_mb'))),
			);
		}
		return $out;
	}

	/** Only combat data may leave the player rows (which also contain account credentials). */
	private static function composition(array $side): array
	{
		$fleets = array();
		foreach ($side as $id => $fleet) {
			$player = (array) ($fleet['player'] ?? array());
			$techs = array_intersect_key($player, array_flip(array(
				'id', 'simulated', 'military_tech', 'defence_tech', 'shield_tech', 'npc_class_pirate',
			)));
			$techs['factor'] = array_intersect_key((array) ($player['factor'] ?? array()), array_flip(array('Attack', 'Defensive', 'Shield')));
			$fleets[$id] = array('player' => $techs, 'unit' => $fleet['unit'] ?? array());
		}
		return $fleets;
	}

	public static function recordFailures(array $failures, string $source, array $attackers, array $defenders, $fleetTF, $defTF): void
	{
		$input = json_encode(array(
			'attackers' => self::composition($attackers), 'defenders' => self::composition($defenders),
			'FleetTF' => $fleetTF, 'DefTF' => $defTF,
		), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		foreach ($failures as $failure) {
			error_log('Combat engine failure: '.json_encode(array('source' => $source, 'attempt' => $failure[':attempt'], 'seed' => $failure[':seed'], 'error' => $failure[':error'])));
			$nested = false;
			try {
				$db = Database::get();
				if ($db->getTransactionDepth() > 0) {
					$db->beginTransaction();
					$nested = true;
				}
				$db->insert('INSERT INTO %%COMBAT_FAILURES%% SET `time` = :time, `level` = :level,
					`source` = :source, `attempt` = :attempt, `seed` = :seed, `error` = :error, `composition` = :input;',
					$failure + array(':level' => self::defineLevel(), ':source' => $source, ':input' => $input));
				if ($nested) {
					$db->commit();
				}
			} catch (Throwable $e) {
				if ($nested) {
					$db->rollBack();
				}
				error_log('Combat failure not stored: '.json_encode($failure + array('source' => $source)).' '.$input);
			}
		}
	}

	public static function failures(int $before = 0): array
	{
		$where = $before > 0 ? ' WHERE id < '.$before : '';
		return Database::get()->select('SELECT * FROM %%COMBAT_FAILURES%%'.$where.' ORDER BY id DESC LIMIT 51;');
	}

	public static function clear(): void
	{
		Database::get()->delete('DELETE FROM %%COMBAT_TELEMETRY%%;');
	}

	/** Deletes the timing rows older than TELEMETRY_DAYS (cleaner cronjob). */
	public static function purge(int $now): void
	{
		Database::get()->delete('DELETE FROM %%COMBAT_FAILURES%% WHERE `time` < :before;', array(
			':before' => $now - self::TELEMETRY_DAYS * 86400,
		));
		Database::get()->delete('DELETE FROM %%COMBAT_TELEMETRY%% WHERE `time` < :before;', array(
			':before'	=> $now - self::TELEMETRY_DAYS * 86400,
		));
	}

	/**
	 * Fixed battles of the bench, from small to the heaviest kind a season sees: name => array(attacker, defender),
	 * each side unit id => amount. Only units every universe has.
	 */
	const BENCH = array(
		'small'		=> array(array(204 => 120, 206 => 40, 207 => 20), array(204 => 100, 205 => 50, 215 => 15)),
		'medium'	=> array(array(204 => 1500, 206 => 600, 207 => 300, 213 => 100), array(204 => 1200, 205 => 800, 215 => 200, 221 => 150)),
		'large'		=> array(array(204 => 12000, 206 => 5000, 207 => 2500, 213 => 1500, 215 => 1500, 223 => 6000, 224 => 2000, 202 => 3000),
			array(204 => 10000, 205 => 6000, 207 => 3000, 221 => 2500, 222 => 1500, 224 => 3000, 213 => 1000, 203 => 2000)),
		'huge'		=> array(array(204 => 150000, 206 => 40000, 207 => 20000, 213 => 8000, 215 => 8000, 223 => 60000, 224 => 14000),
			array(204 => 120000, 205 => 50000, 207 => 15000, 221 => 10000, 222 => 5000, 224 => 12000)),
		'defence'	=> array(array(204 => 15000, 206 => 4000, 207 => 3000, 211 => 1500, 213 => 1000),
			array(401 => 60000, 402 => 30000, 403 => 5000, 404 => 1500, 406 => 400, 204 => 3000)),
		'expedition'	=> array(array(202 => 300, 203 => 200, 204 => 800, 206 => 300, 207 => 150, 215 => 60),
			array(204 => 600, 205 => 300, 206 => 200, 224 => 80)),
	);
	const BENCH_RUNS = 3;

	/**
	 * Plays the bench battles at the level of this request (defineLevel() first) and returns their times.
	 * No fleet, planet or report of the game is read or written.
	 * @return array list of array(name, units, runs, ms (median), max, peak, engine), 'stopped' => bool
	 */
	public static function bench(): array
	{
		require_once ROOT_PATH.'includes/classes/missions/functions/calculateAttack.php';
		$config		= Config::get(ROOT_UNI);
		$started	= microtime(true);
		$out		= array('rows' => array(), 'stopped' => false);
		foreach (self::BENCH as $name => $sides) {
			$times	= array();
			$peak	= 0.0;
			$last	= null;
			for ($run = 0; $run < self::BENCH_RUNS; $run++) {
				if (microtime(true) - $started > self::BENCH_BUDGET) {
					$out['stopped']	= true;
					break;
				}
				$attackers	= array(1 => self::benchFleet(1001, $sides[0]));
				$defenders	= array(0 => self::benchFleet(2001, $sides[1]));
				if (calculateAttack($attackers, $defenders, $config->Fleet_Cdr, $config->Defs_Cdr, 20261215 + $run, 'bench') === null) {
					$out['rows'][] = array('name' => $name, 'failed' => true);
					continue 2;
				}
				$last		= calculateAttackStats();
				$times[]	= (float) $last['ms'];
				$peak		= max($peak, (float) $last['peakMb']);
			}
			if ($times) {
				sort($times);
				$out['rows'][]	= array(
					'failed' => false,
					'name'		=> $name,
					'units'		=> array_sum($sides[0]) + array_sum($sides[1]),
					'runs'		=> count($times),
					'ms'		=> $times[(int) floor((count($times) - 1) / 2)],
					'max'		=> end($times),
					'peak'		=> $peak,
					'engine'	=> $last['engine'],
				);
			}
			if ($out['stopped']) {
				break;
			}
		}
		return $out;
	}

	private static function benchFleet(int $key, array $units): array
	{
		return array(
			'fleetDetail'	=> array(
				'fleet_start_galaxy' => 1, 'fleet_start_system' => 1, 'fleet_start_planet' => 1, 'fleet_start_type' => 1,
				'fleet_end_galaxy' => 1, 'fleet_end_system' => 1, 'fleet_end_planet' => 2, 'fleet_end_type' => 1,
				'fleet_resource_metal' => 0, 'fleet_resource_crystal' => 0, 'fleet_resource_deuterium' => 0,
			),
			'player'		=> array(
				'id' => $key, 'simulated' => true, 'username' => 'bench '.$key,
				'military_tech' => 12, 'defence_tech' => 12, 'shield_tech' => 12, 'dm_attack' => 0, 'dm_defensive' => 0,
				'factor' => array('Attack' => 0, 'Defensive' => 0, 'Shield' => 0),
			),
			'unit'			=> array_filter($units, static function ($id) { return isset($GLOBALS['pricelist'][$id], $GLOBALS['CombatCaps'][$id]); }, ARRAY_FILTER_USE_KEY),
		);
	}
}
