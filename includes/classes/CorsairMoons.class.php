<?php

/**
 * Moons of the Corsair class account: the mobile moon, which moves between its owner's planets and the lairs,
 * and the Bastion, the moon of its home planet, which never moves.
 *
 * A moon away (on its way, or waiting to come back after its destruction) is at no position: its row already
 * holds the coordinates where it shows up, its planet already points to it, and it is there once moon_arrival
 * is past. Nothing has to run on arrival. A planet that gets a moon of its own before the mobile moon arrives sends
 * it back (giveWay()).
 */
class CorsairMoons
{
	public const MOBILE = 1;
	public const BASTION = 2;
	/** Buildings a new mobile moon starts with: Lunar Base, Robotics Factory, Sensor Phalanx, Jump Gate. */
	public const BUILDINGS = [41 => 5, 14 => 4, 42 => 3, 43 => 1];
	/** Corsair Corvettes a new Bastion starts with. */
	public const BASTION_CORVETTES = 1000;
	/** Moon chance a fresh moon is drawn with (PlayerUtil::createMoon). */
	private const MOON_CHANCE = 20;
	/** Galaxy spheres: the mobile moon, and any Corsair moon on its way. */
	public const SPHERE = 'onchbotmond';
	public const SPHERE_AWAY = 'onchbotmond-route';
	public const SPHERE_BASTION = 'onchbotbastion';
	public const SPHERE_HOME = 'onchbotheimat';

	// A planet that may hold the mobile moon: one of its owner's planets or a lair, without a moon; any player's
	// planet too when corsair_moon_stops is 1 (stopParams()).
	private const STOP = 'p.universe = :universe AND p.planet_type = \'1\' AND p.id_luna = 0 AND p.destruyed = 0
		AND p.abandoned_until = 0 AND (p.id_owner = :owner OR p.lair_tier != 0 OR :players = 1)';
	/** corsair_moon_stops: lairs only, or lairs and players' planets. Its owner's planets always. */
	public const STOPS_LAIRS = 0;
	public const STOPS_PLAYERS = 1;

	/** Trip of the mobile moon, in seconds (corsair_moon_trip hours). */
	public static function trip($universe): int
	{
		return 3600 * (int) Config::get($universe)->corsair_moon_trip;
	}

	public static function away(?array $planet, ?int $time = null): bool
	{
		return !empty($planet['moon_arrival']) && $planet['moon_arrival'] > ($time ?? TIMESTAMP);
	}

	/** Factor applied to the moon chance of MissionCaseDestruction::chances(). */
	public static function destroyFactor(array $moon, $universe): float
	{
		$config = Config::get($universe);
		switch ((int) ($moon['moon_role'] ?? 0)) {
			case self::BASTION: return $config->bastion_chance / 100;
			case self::MOBILE: return $config->mobile_moon_chance / 100;
		}
		return 1.0;
	}

	/** True when $moon, once destroyed, comes back where it fell (respawn()) instead of being gone. */
	public static function respawns(array $moon, $universe): bool
	{
		$config = Config::get($universe);
		switch ((int) ($moon['moon_role'] ?? 0)) {
			case self::BASTION: return (bool) $config->bastion_respawn;
			case self::MOBILE: return (bool) $config->mobile_moon_respawn;
		}
		return false;
	}

	private static function stopParams(array $user): array
	{
		return [':universe' => $user['universe'], ':owner' => $user['id'], ':players' => self::playersAllowed($user['universe']) ? 1 : 0];
	}

	/** Players' planets are stops too (corsair_moon_stops). */
	public static function playersAllowed($universe): bool
	{
		return (int) Config::get($universe)->corsair_moon_stops === self::STOPS_PLAYERS;
	}

	/** The planet at those coordinates, for a stop typed by hand; move() still checks it is one. 0 when none. */
	public static function planetAt(array $user, $galaxy, $system, $position): int
	{
		return (int) Database::get()->selectSingle('SELECT id FROM %%PLANETS%% WHERE universe = :universe AND galaxy = :galaxy
			AND `system` = :system AND planet = :planet AND planet_type = \'1\';', [':universe' => $user['universe'],
			':galaxy' => (int) $galaxy, ':system' => (int) $system, ':planet' => (int) $position], 'id');
	}

	/** Planets the mobile moon of $user may go to: its owner's first, then the lairs, then players' planets ($anyPlayer: even when they are not stops). */
	public static function destinations(array $user, bool $anyPlayer = false): array
	{
		return Database::get()->select('SELECT p.id, p.id_owner, p.lair_tier, p.name, p.galaxy, p.`system`, p.planet
			FROM %%PLANETS%% p WHERE '.self::STOP.'
			ORDER BY p.id_owner != :owner, p.lair_tier = 0, p.galaxy, p.`system`, p.planet;', ($anyPlayer ? [':players' => 1] : []) + self::stopParams($user));
	}

	/** The mobile moon of $user leaves for planet $targetId. Throws a DomainException with a text key. */
	public static function move(array $user, int $moonId, int $targetId): void
	{
		$db = Database::get();
		$db->beginTransaction();
		try {
			$moon = $db->selectSingle('SELECT id, moon_arrival FROM %%PLANETS%%
				WHERE id = :id AND id_owner = :owner AND planet_type = \'3\' AND moon_role = :mobile FOR UPDATE;',
				[':id' => $moonId, ':owner' => $user['id'], ':mobile' => self::MOBILE]);
			if (!$moon || !Corsairs::hasClass($user)) {
				throw new DomainException('cm_not_allowed');
			}
			if (self::away($moon)) {
				throw new DomainException('cm_away');
			}
			$stop = $db->selectSingle('SELECT p.id, p.id_owner, p.lair_tier, p.name, p.galaxy, p.`system`, p.planet
				FROM %%PLANETS%% p WHERE p.id = :target AND '.self::STOP.' FOR UPDATE;',
				[':target' => $targetId] + self::stopParams($user));
			if (!$stop) {
				throw new DomainException('cm_bad_target');
			}
			self::recallIncoming($moonId, $user);
			self::send($moonId, $user, $stop);
			$db->commit();
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
	}

	/** Called inside move(), with the moon locked against new dispatches. */
	private static function recallIncoming(int $moonId, array $user): void
	{
		// Recall ACS participants (2) before the leader (1), whose recall dissolves the group.
		$flights = Database::get()->select('SELECT fleet_id, fleet_owner, fleet_mess, fleet_mission, fleet_start_id,
			fleet_start_time, fleet_end_galaxy, fleet_end_system, fleet_end_planet
			FROM %%FLEETS%% WHERE fleet_start_id = :moon OR (fleet_end_id = :moon AND fleet_mess != :return)
			ORDER BY fleet_mission DESC, fleet_id FOR UPDATE;', [':moon' => $moonId, ':return' => FLEET_RETURN]);
		foreach ($flights as $flight) {
			if ($flight['fleet_start_id'] == $moonId || $flight['fleet_owner'] == $user['id']
				|| $flight['fleet_mess'] != FLEET_OUTWARD || $flight['fleet_start_time'] <= TIMESTAMP
				|| $flight['fleet_mission'] == 10) {
				throw new DomainException('cm_fleets');
			}
		}

		$notified = [];
		foreach ($flights as $flight) {
			$owner = (int) $flight['fleet_owner'];
			if (!FleetFunctions::SendFleetBack(['id' => $owner], $flight['fleet_id'])) {
				throw new DomainException('cm_fleets');
			}
			if (isset($notified[$owner])) {
				continue;
			}
			$notified[$owner] = true;
			$lang = Database::get()->selectSingle('SELECT lang FROM %%USERS%% WHERE id = :id;', [':id' => $owner], 'lang');
			$lng = new Language($lang);
			$lng->includeData(['L18N', 'INGAME']);
			$text = sprintf($lng['cm_recall'], $flight['fleet_end_galaxy'], $flight['fleet_end_system'], $flight['fleet_end_planet']);
			PlayerUtil::sendMessage($owner, 0, $lng['cm_mobile'], MessageKind::FLEET_TYPE, $lng['cm_mobile'], $text, TIMESTAMP, null, 1, $user['universe']);
		}
	}

	// The moon leaves for $stop, $trip seconds away: the stop is held for it from now on, unless it gets a moon of its
	// own first (giveWay()). The owner of a player's planet is told.
	private static function send(int $moonId, array $user, array $stop, ?int $trip = null): void
	{
		$db = Database::get();
		$arrival = TIMESTAMP + ($trip ?? self::trip($user['universe']));
		$origin = (int) $db->selectSingle('SELECT id FROM %%PLANETS%% WHERE id_luna = :moon;', [':moon' => $moonId], 'id');
		$db->update('UPDATE %%PLANETS%% SET id_luna = 0 WHERE id_luna = :moon;', [':moon' => $moonId]);
		$db->update('UPDATE %%PLANETS%% SET id_luna = :moon WHERE id = :target;', [':moon' => $moonId, ':target' => $stop['id']]);
		// The place as it is now that the stop is held: a lair may have moved since it was chosen, and moves no more (Lairs::place()).
		$db->update('UPDATE %%PLANETS%% m INNER JOIN %%PLANETS%% s ON s.id = :target SET m.galaxy = s.galaxy, m.`system` = s.`system`,
			m.planet = s.planet, m.moon_arrival = :arrival, m.moon_origin = :origin, m.moon_departure = :now WHERE m.id = :moon;',
			[':target' => $stop['id'], ':arrival' => $arrival, ':origin' => $origin, ':now' => TIMESTAMP, ':moon' => $moonId]);
		if ($stop['id_owner'] == $user['id'] || !empty($stop['lair_tier'])) {
			return;
		}
		$player = $db->selectSingle('SELECT lang, timezone FROM %%USERS%% WHERE id = :id;', [':id' => $stop['id_owner']]);
		$corsair = $db->selectSingle('SELECT username FROM %%USERS%% WHERE id = :id;', [':id' => $user['id']], 'username');
		$LNG = new Language($player['lang'] ?? null);
		$LNG->includeData(array('L18N', 'INGAME'));
		PlayerUtil::sendMessage($stop['id_owner'], 0, $corsair, MessageKind::FLEET_TYPE, $LNG['cm_mobile'], sprintf($LNG['cm_message'],
			htmlspecialchars($corsair, ENT_QUOTES, 'UTF-8'), htmlspecialchars($stop['name'], ENT_QUOTES, 'UTF-8'),
			$stop['galaxy'], $stop['system'], $stop['planet'], _date($LNG['php_tdformat'], $arrival, $player['timezone'] ?? null, $LNG)),
			TIMESTAMP, null, 1, $user['universe']);
	}

	/** True when $moonId is a mobile moon on its way: the planet it flies to may still get a moon of its own. */
	public static function onItsWay(int $moonId): bool
	{
		$moon = Database::get()->selectSingle('SELECT moon_arrival, moon_origin FROM %%PLANETS%% WHERE id = :id AND moon_role = :mobile;',
			[':id' => $moonId, ':mobile' => self::MOBILE]);
		return $moon && self::away($moon) && !empty($moon['moon_origin']);
	}

	/**
	 * The planet mobile moon $moonId flies to gets a moon of its own: the mobile moon turns back to the stop it left,
	 * as long again as it has flown, or to the free stop nearest to it when that one is no longer free.
	 * False when $moonId is no mobile moon on its way, or no planet is free: the planet then gets no moon.
	 */
	public static function giveWay(int $moonId): bool
	{
		if (!self::onItsWay($moonId)) {
			return false;
		}
		$db = Database::get();
		$moon = $db->selectSingle('SELECT m.moon_departure, m.moon_origin, u.id, u.universe FROM %%PLANETS%% m
			INNER JOIN %%USERS%% u ON u.id = m.id_owner WHERE m.id = :id;', [':id' => $moonId]);
		$user = ['id' => $moon['id'], 'universe' => $moon['universe']];
		$stop = $db->selectSingle('SELECT p.id, p.id_owner, p.lair_tier, p.name, p.galaxy, p.`system`, p.planet
			FROM %%PLANETS%% p WHERE p.id = :origin AND '.self::STOP.';', [':origin' => $moon['moon_origin']] + self::stopParams($user))
			?: self::nearestStop($user, (int) $moon['moon_origin'], $moonId);
		if (!$stop) {
			return false;
		}
		self::send($moonId, $user, $stop, TIMESTAMP - (int) $moon['moon_departure']);
		return true;
	}

	/**
	 * The free stop nearest to planet $originId, or to the place of moon $moonId when that planet is gone. With none
	 * left, any player's planet without a moon, whatever corsair_moon_stops says: a player's new moon comes first.
	 */
	private static function nearestStop(array $user, int $originId, int $moonId): ?array
	{
		$from = Database::get()->selectSingle('SELECT galaxy, `system`, planet FROM %%PLANETS%% WHERE id IN (:origin, :moon)
			ORDER BY id = :origin DESC LIMIT 1;', [':origin' => $originId, ':moon' => $moonId]);
		$place = fn (array $planet) => [$planet['galaxy'], $planet['system'], $planet['planet']];
		$nearest = null;
		foreach (self::destinations($user) ?: self::destinations($user, true) as $stop) {
			$distance = FleetFunctions::GetTargetDistance($place($from), $place($stop));
			if ($nearest === null || $distance < $nearest[0]) {
				$nearest = [$distance, $stop];
			}
		}
		return $nearest[1] ?? null;
	}

	/**
	 * Planets $planetIds go (abandoned, deleted): a mobile moon over one of them leaves for the first free stop of
	 * its owner instead of going with it. With no free stop it stays where it is, for its owner to move.
	 */
	public static function release(array $planetIds): void
	{
		$planetIds = array_filter(array_map('intval', $planetIds));
		if (!$planetIds) {
			return;
		}
		$moons = Database::get()->select('SELECT m.id, u.id AS owner, u.universe FROM %%PLANETS%% p
			INNER JOIN %%PLANETS%% m ON m.id = p.id_luna INNER JOIN %%USERS%% u ON u.id = m.id_owner
			WHERE p.id IN ('.implode(',', $planetIds).') AND m.moon_role = :mobile;', [':mobile' => self::MOBILE]);
		foreach ($moons as $moon) {
			$user = ['id' => $moon['owner'], 'universe' => $moon['universe']];
			foreach (self::destinations($user) as $stop) {
				if (!in_array((int) $stop['id'], $planetIds, true)) {
					self::send((int) $moon['id'], $user, $stop);
					break;
				}
			}
		}
	}

	/**
	 * Mobile moons on the overview of $user: its own while on its way, and those of other accounts over its
	 * planets, on their way or there.
	 */
	public static function events(array $user): array
	{
		$columns = 'm.id, m.id_owner, m.moon_arrival, u.username, p.name, p.galaxy, p.`system`, p.planet';
		return Database::get()->select('SELECT '.$columns.' FROM %%PLANETS%% p INNER JOIN %%PLANETS%% m ON m.id = p.id_luna
			INNER JOIN %%USERS%% u ON u.id = m.id_owner
			WHERE p.id_owner = :user AND m.id_owner != :user AND m.moon_role = :mobile
			UNION ALL SELECT '.$columns.' FROM %%PLANETS%% m INNER JOIN %%PLANETS%% p ON p.id_luna = m.id
			INNER JOIN %%USERS%% u ON u.id = m.id_owner
			WHERE m.id_owner = :user AND m.moon_role = :mobile AND m.moon_arrival > :now;',
			[':user' => $user['id'], ':mobile' => self::MOBILE, ':now' => TIMESTAMP]);
	}

	/**
	 * A Corsair moon that comes back (respawns()), when it falls, keeps its row and its buildings, loses what it held,
	 * and is away for corsair_moon_respawn hours from $time. Fleets flying to it turn back when they get there (FlyingFleetHandler).
	 */
	public static function respawn(int $moonId, int $time, $universe): void
	{
		global $reslist, $resource;
		// No longer on its way: nothing makes it turn back (giveWay()).
		$fields = ['metal = 0', 'crystal = 0', 'deuterium = 0', "b_hangar_id = ''", 'b_hangar = 0', 'moon_arrival = :arrival',
			'moon_origin = 0'];
		foreach (array_merge($reslist['fleet'], $reslist['defense'], $reslist['missile']) as $element) {
			$fields[] = '`'.$resource[$element].'` = 0';
		}
		Database::get()->update('UPDATE %%PLANETS%% SET '.implode(', ', $fields).' WHERE id = :moon;',
			[':arrival' => $time + 3600 * (int) Config::get($universe)->corsair_moon_respawn, ':moon' => $moonId]);
	}

	/**
	 * Gives a Corsair account the Bastion on its home planet and its mobile moons, up to corsair_mobile_moons, once
	 * (users.corsair_moons_given): a destroyed moon that does not come back is gone for good.
	 * Returns true once all moons have been given, even after a loss.
	 */
	public static function ensure(array $user): bool
	{
		global $LNG;
		if (!Corsairs::hasClass($user)) {
			return false;
		}
		if (!empty($user['corsair_moons_given'])) {
			return true;
		}
		$db = Database::get();
		// Another session may have completed the grant while this one waited.
		if ($db->selectSingle('SELECT corsair_moons_given FROM %%USERS%% WHERE id = :id FOR UPDATE;',
			[':id' => $user['id']], 'corsair_moons_given')) {
			return true;
		}
		$roles = array_count_values(array_map('intval', array_column($db->select('SELECT moon_role FROM %%PLANETS%%
			WHERE id_owner = :owner AND moon_role != 0;', [':owner' => $user['id']]), 'moon_role')));
		$mobiles = $roles[self::MOBILE] ?? 0;
		if (!isset($roles[self::BASTION]) && $mobiles === 0) {
			$home = $db->selectSingle('SELECT galaxy, `system`, planet, id_luna FROM %%PLANETS%% WHERE id = :id;',
				[':id' => $user['id_planet']]);
			$moonId = !$home || !empty($home['id_luna']) ? ($home['id_luna'] ?? 0) : PlayerUtil::createMoon($user['universe'],
				$home['galaxy'], $home['system'], $home['planet'], $user['id'], self::MOON_CHANCE, null, $LNG['cm_bastion']);
			if ($moonId) {
				$db->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id AND id_owner = :owner AND moon_role = 0;',
					[':role' => self::BASTION, ':id' => $moonId, ':owner' => $user['id']]);
				if ($db->rowCount() > 0) {
					self::equip((int) $moonId, self::BASTION);
				}
			}
		}
		$wanted = (int) Config::get($user['universe'])->corsair_mobile_moons;
		while ($mobiles < $wanted && self::addMobile($user)) {
			$mobiles++;
		}
		// No free stop yet: the next try gives the missing ones.
		if ($mobiles < $wanted) {
			return false;
		}
		$db->update('UPDATE %%USERS%% SET corsair_moons_given = 1 WHERE id = :id;', [':id' => $user['id']]);
		return true;
	}

	/** A new mobile moon for $user at its first free stop, with its BUILDINGS. False when no stop is free. */
	public static function addMobile(array $user): bool
	{
		global $LNG;
		$stop = self::destinations($user)[0] ?? null;
		$moonId = $stop ? PlayerUtil::createMoon($user['universe'], $stop['galaxy'], $stop['system'], $stop['planet'],
			$user['id'], self::MOON_CHANCE, null, $LNG['cm_mobile']) : false;
		if (!$moonId) {
			return false;
		}
		Database::get()->update('UPDATE %%PLANETS%% SET moon_role = :role WHERE id = :id;', [':role' => self::MOBILE, ':id' => $moonId]);
		self::equip((int) $moonId, self::MOBILE);
		return true;
	}

	// Raises the BUILDINGS of moon $moonId to their levels (never lowers one) and grants starting supplies.
	private static function equip(int $moonId, int $role): void
	{
		global $resource;
		$db = Database::get();
		$moon = $db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $moonId]);
		$added = 0;
		$fields = [];
		foreach (self::BUILDINGS as $element => $level) {
			$current = (int) $moon[$resource[$element]];
			$added += max(0, $level - $current);
			$fields[] = '`'.$resource[$element].'` = '.max($level, $current);
		}
		$fields[] = 'field_current = field_current + '.$added;
		$fields[] = 'deuterium = deuterium + '.($role === self::BASTION ? 1000000 : 200000);
		if ($role === self::BASTION) {
			foreach ([280 => self::BASTION_CORVETTES, 210 => 100, 209 => 100] as $id => $count) {
				$column = $resource[$id];
				$fields[] = "$column = $column + $count";
			}
		}
		$db->update('UPDATE %%PLANETS%% SET '.implode(', ', $fields).' WHERE id = :id;', [':id' => $moonId]);
	}

	/** Whole-number settings of the Corsair moons and their bounds. */
	private const NUMBERS = ['corsair_mobile_moons' => [0, 10], 'mobile_moon_chance' => [0, 100], 'bastion_chance' => [0, 100],
		'corsair_moon_respawn' => [1, 168], 'corsair_moon_trip' => [1, 168], 'corsair_daily_corvettes' => [0, 10000]];
	/** Yes/no settings: whether a destroyed moon of each kind comes back (respawns()), whether the bash rule holds the Corsair. */
	private const SWITCHES = ['mobile_moon_respawn', 'bastion_respawn', 'corsair_bash'];

	/** Saves the NUMBERS, the SWITCHES and the stops of the mobile moons (STOPS_*) from $input. */
	public static function saveSettings($universe, array $input): void
	{
		if (!Corsairs::enabled($universe)) {
			throw new DomainException('lairs_module_off');
		}
		$config = Config::get($universe);
		foreach (self::NUMBERS as $key => list($min, $max)) {
			$value = trim((string) ($input[$key] ?? ''));
			if (!preg_match('/^\d{1,5}$/', $value) || $value < $min || $value > $max) {
				throw new DomainException('cm_bad_number');
			}
			$config->$key = (int) $value;
		}
		foreach (self::SWITCHES as $key) {
			$config->$key = empty($input[$key]) ? 0 : 1;
		}
		$stops = (string) ($input['corsair_moon_stops'] ?? '');
		if (!in_array($stops, [(string) self::STOPS_LAIRS, (string) self::STOPS_PLAYERS], true)) {
			throw new DomainException('cm_bad_stops');
		}
		$config->corsair_moon_stops = (int) $stops;
		$config->save();
	}

	/** The Solde Impériale, paid each night: corsair_daily_corvettes Corsair Corvettes on the Bastion of each Corsair account. */
	public static function payDaily($universe): void
	{
		global $resource;
		$corvettes = (int) Config::get($universe)->corsair_daily_corvettes;
		if ($corvettes === 0 || !Corsairs::enabled($universe)) {
			return;
		}
		$column = '`'.$resource[280].'`';
		Database::get()->update('UPDATE %%PLANETS%% m INNER JOIN %%USERS%% u ON u.id = m.id_owner
			SET m.'.$column.' = m.'.$column.' + :corvettes
			WHERE m.universe = :universe AND m.moon_role = :bastion AND u.class_corsair = 1;',
			[':corvettes' => $corvettes, ':universe' => $universe, ':bastion' => self::BASTION]);
	}

	/** One more mobile moon for the Corsair account $userId, beyond corsair_mobile_moons. */
	public static function addFor($universe, $userId): void
	{
		$user = Database::get()->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id AND universe = :universe;',
			[':id' => (int) $userId, ':universe' => $universe]);
		if (!$user || !Corsairs::hasClass($user)) {
			throw new DomainException('cm_not_corsair');
		}
		if (!self::addMobile($user)) {
			throw new DomainException('cm_no_stop');
		}
	}

	/** Corsair accounts of a universe, for the admin page. */
	public static function corsairs($universe): array
	{
		return array_column(Database::get()->select('SELECT id, username FROM %%USERS%%
			WHERE universe = :universe AND class_corsair = 1 ORDER BY username;', [':universe' => $universe]), 'username', 'id');
	}

	/** Mobile moon and Bastion of the Corsair accounts of a universe, for the admin page. */
	public static function moons($universe): array
	{
		return Database::get()->select('SELECT m.id, m.name, m.galaxy, m.`system`, m.planet, m.moon_role, m.moon_arrival,
			u.username FROM %%PLANETS%% m INNER JOIN %%USERS%% u ON u.id = m.id_owner
			WHERE m.universe = :universe AND m.moon_role != 0 ORDER BY u.username, m.moon_role;', [':universe' => $universe]);
	}
}
