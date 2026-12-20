<?php

require_once __DIR__.'/ExpeditionRules.class.php';

/**
 * Season 20 expedition settings an administrator can tune per universe (admin page Expéditions).
 *
 * Stored as JSON in %%EXPEDITION_CONFIG%%, one row per universe. A missing row, a missing table
 * or no database at all gives the S20 defaults, which are the ExpeditionRules constants.
 */
class ExpeditionConfig
{
	// Field => array(type, min, max). Every field is a whole number except where 'float'.
	const FIELDS = array(
		'max_hold_hours'		=> array('int', 1, 24),
		'black_hole_per_mille'	=> array('int', 0, 1000),
		'incident_per_mille'	=> array('int', 0, 1000),
		'pirate_per_mille'		=> array('int', 0, 1000),
		'minor_find_per_mille'	=> array('int', 0, 1000),
		'flavour_per_mille'		=> array('int', 0, 1000),
		'mines_per_mille'		=> array('int', 0, 1000),
		'nebula_per_mille'		=> array('int', 0, 1000),
		'current_pct'			=> array('int', 0, 100),
		'tow_pct'				=> array('int', 0, 100),
		'convoy_pct'			=> array('int', 0, 100),
		'find_ships_pct'		=> array('int', 0, 100),
		'find_resources_pct'	=> array('int', 0, 100),
		'minor_find_value_pct'	=> array('float', 0, 10),
		'big_find_pct'			=> array('float', 0, 100),
		'big_find_value_pct'	=> array('float', 0, 100),
		'loot_cap_pct'			=> array('float', 1, 100),
		'retreat_loss_pct'		=> array('int', 1, 100),
		'debris_share_pct'		=> array('int', 0, 100),
		'ransom_pct'			=> array('int', 0, 100),
		'ransom_accept_pct'		=> array('int', 0, 100),
		'theft_chance_pct'		=> array('int', 0, 100),
		'theft_share_pct'		=> array('int', 0, 100),
		'corsair_pct'			=> array('float', 0, 100),
		'ship_budget_pct'		=> array('int', 1, 200),
		'pirate_budget_pct'		=> array('int', 1, 200),
		'diminishing_start_m'	=> array('int', 0, 100000),
		'diminishing_floor_pct'	=> array('int', 0, 100),
	);

	// Per mille at 1 h without a fight. playHour converts the trip incident rate
	// to an hourly rate for the chosen duration and the current combat history.
	const EVENTS = array('black_hole_per_mille', 'incident_per_mille', 'pirate_per_mille', 'minor_find_per_mille', 'flavour_per_mille', 'mines_per_mille', 'nebula_per_mille');
	const FINDS = array('find_ships_pct', 'find_resources_pct');
	// Chances of the last hour's events, in percent of the last hours that have no other event.
	const LAST_HOUR = array('current_pct', 'tow_pct', 'convoy_pct');

	private static $defaults = null;
	private static $cache = array();

	/** The S20 values, read from the ExpeditionRules constants. */
	public static function defaults(): array
	{
		if (self::$defaults === null) {
			self::$defaults = array(
				'max_hold_hours'		=> (int) ExpeditionRules::MAX_HOLD_HOURS,
				'black_hole_per_mille'	=> (int) ExpeditionRules::BLACK_HOLE_PER_MILLE,
				'incident_per_mille'	=> (int) ExpeditionRules::INCIDENT_PER_MILLE,
				'pirate_per_mille'		=> (int) ExpeditionRules::PIRATES_PER_MILLE,
				'minor_find_per_mille'	=> (int) ExpeditionRules::MINOR_FIND_PER_MILLE,
				'flavour_per_mille'		=> (int) ExpeditionRules::FLAVOUR_PER_MILLE,
				'mines_per_mille'		=> (int) ExpeditionRules::MINES_PER_MILLE,
				'nebula_per_mille'		=> (int) ExpeditionRules::NEBULA_PER_MILLE,
				'current_pct'			=> (int) ExpeditionRules::CURRENT_PERCENT,
				'tow_pct'				=> (int) ExpeditionRules::TOW_PERCENT,
				'convoy_pct'			=> (int) ExpeditionRules::CONVOY_PERCENT,
				'find_ships_pct'		=> (int) ExpeditionRules::REWARD_SHIPS_PERCENT,
				'find_resources_pct'	=> (int) ExpeditionRules::REWARD_RESOURCES_PERCENT,
				'minor_find_value_pct'	=> self::number(ExpeditionRules::MINOR_FIND_SHARE * 100),
				'big_find_pct'			=> self::number(ExpeditionRules::BIG_FIND_CHANCE * 100),
				'big_find_value_pct'	=> self::number(ExpeditionRules::BIG_FIND_SHARE * 100),
				'loot_cap_pct'			=> self::number(ExpeditionRules::REWARD_CAP * 100),
				'retreat_loss_pct'		=> (int) round(ExpeditionRules::HEAVY_LOSS * 100),
				'debris_share_pct'		=> (int) round(ExpeditionRules::SALVAGE_SHARE * 100),
				'ransom_pct'			=> (int) round(ExpeditionRules::BRIBE_DEMAND * 100),
				'ransom_accept_pct'		=> (int) ExpeditionRules::BRIBE_ACCEPT_PERCENT,
				'theft_chance_pct'		=> (int) round(ExpeditionRules::ROBBERY_CHANCE * 100),
				'theft_share_pct'		=> (int) round(ExpeditionRules::ROBBERY_SHARE * 100),
				'corsair_pct'			=> self::number(ExpeditionRules::CORSAIR_PERCENT),
				'ship_budget_pct'		=> 105,
				'pirate_budget_pct'		=> 110,
				'diminishing_start_m'	=> (int) ExpeditionRules::DIMINISHING_START_M,
				'diminishing_floor_pct'	=> (int) ExpeditionRules::DIMINISHING_FLOOR_PCT,
			);
		}
		return self::$defaults;
	}

	/**
	 * Every field clamped to its range; a missing or non-numeric field keeps its default.
	 * When the events add up to more than 1,000, or the finds to more than 100, the later
	 * fields are cut (flavour, then small finds, pirates, incident; resources before ships).
	 */
	public static function sanitize(array $input): array
	{
		$settings = self::defaults();
		foreach (self::FIELDS as $field => list($type, $min, $max)) {
			$value = self::parse($input[$field] ?? null);
			if ($value === null) {
				continue;
			}
			$value = max($min, min($max, $value));
			$settings[$field] = $type === 'int' ? (int) round($value) : self::number($value);
		}

		$settings = self::capSum($settings, self::EVENTS, 1000);
		$settings = self::capSum($settings, self::LAST_HOUR, 100);
		return self::capSum($settings, self::FINDS, 100);
	}

	/**
	 * Errors that would make sanitize() change what the administrator typed.
	 *
	 * @return array<int, array{0: string, 1: string}> (error key, field or group)
	 */
	public static function validate(array $input): array
	{
		$errors = array();
		foreach (self::FIELDS as $field => list($type, $min, $max)) {
			$value = self::parse($input[$field] ?? null);
			if ($value === null || $value < $min || $value > $max || ($type === 'int' && floor($value) != $value)) {
				$errors[] = array('range', $field);
			}
		}
		if (empty($errors)) {
			if (array_sum(array_map(function ($field) use ($input) { return self::parse($input[$field]); }, self::EVENTS)) > 1000) {
				$errors[] = array('events_sum', 'events');
			}
			if (array_sum(array_map(function ($field) use ($input) { return self::parse($input[$field]); }, self::FINDS)) > 100) {
				$errors[] = array('finds_sum', 'finds');
			}
			if (array_sum(array_map(function ($field) use ($input) { return self::parse($input[$field]); }, self::LAST_HOUR)) > 100) {
				$errors[] = array('last_hour_sum', 'last_hour');
			}
		}
		return $errors;
	}

	/** Settings of the universe, read once per request. */
	public static function load(int $universe): array
	{
		if (isset(self::$cache[$universe])) {
			return self::$cache[$universe];
		}

		$settings = self::defaults();
		if (self::databaseAvailable()) {
			try {
				$stored = Database::get()->selectSingle(
					'SELECT settings FROM %%EXPEDITION_CONFIG%% WHERE universe = :universe;',
					array(':universe' => $universe),
					'settings'
				);
				$decoded = is_string($stored) ? json_decode($stored, true) : null;
				if (is_array($decoded)) {
					$settings = self::sanitize($decoded);
				}
			} catch (Throwable $e) {
				// Table not created yet (upgrade pending): play with the defaults.
				$settings = self::defaults();
			}
		}
		return self::$cache[$universe] = $settings;
	}

	/** Sanitizes and stores the settings of the universe; returns what was stored. */
	public static function save(int $universe, array $input): array
	{
		$settings = self::sanitize($input);
		Database::get()->insert(
			'INSERT INTO %%EXPEDITION_CONFIG%% (universe, settings, updated_at) VALUES (:universe, :settings, :updated)
			ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_at = VALUES(updated_at);',
			array(
				':universe'	=> $universe,
				':settings'	=> json_encode($settings),
				':updated'	=> defined('TIMESTAMP') ? TIMESTAMP : time(),
			)
		);
		return self::$cache[$universe] = $settings;
	}

	/** Drops the universe's settings: it plays with the S20 defaults again. */
	public static function reset(int $universe): array
	{
		Database::get()->delete(
			'DELETE FROM %%EXPEDITION_CONFIG%% WHERE universe = :universe;',
			array(':universe' => $universe)
		);
		return self::$cache[$universe] = self::defaults();
	}

	/** Calm per mille on a one-hour trip with no prior fight (admin preview). */
	public static function calmPerMille(array $settings): int
	{
		$settings = self::sanitize($settings);
		return 1000 - array_sum(array_map(function ($field) use ($settings) { return $settings[$field]; }, self::EVENTS));
	}

	/** Share of the reward rolls that find nothing, in percent. */
	public static function nothingPercent(array $settings): int
	{
		$settings = self::sanitize($settings);
		return 100 - array_sum(array_map(function ($field) use ($settings) { return $settings[$field]; }, self::FINDS));
	}

	/** Forgets what load() read, so the next call reads the database again. */
	public static function clearCache(): void
	{
		self::$cache = array();
	}

	private static function capSum(array $settings, array $fields, $total)
	{
		$left = $total;
		foreach ($fields as $field) {
			$settings[$field] = min($settings[$field], $left);
			$left -= $settings[$field];
		}
		return $settings;
	}

	/** A number from a form or JSON value ("2,5" is read as 2.5), or null. */
	private static function parse($value)
	{
		if (is_int($value) || is_float($value)) {
			return is_finite((float) $value) ? $value + 0 : null;
		}
		if (!is_string($value)) {
			return null;
		}
		$value = str_replace(',', '.', trim($value));
		return is_numeric($value) && is_finite((float) $value) ? $value + 0 : null;
	}

	/** Two decimals at most; a whole value stays an int-looking float (15.0). */
	private static function number($value)
	{
		return round((float) $value, 2);
	}

	private static function databaseAvailable()
	{
		if (!class_exists('Database', false)) {
			return false;
		}
		// Database::get() requires the config file: without it there is nothing to read.
		return defined('DATABASE_CONFIG_FILE') || is_file('includes/config.php');
	}
}
