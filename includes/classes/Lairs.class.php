<?php

require_once __DIR__.'/ExpeditionLog.class.php';

class Lairs
{
	public const POSITIONS = 15;
	// Lair attacks per player over a rolling 24 hours, all lairs together. Each lair takes one of them per player.
	public const DAILY_ATTACKS = 3;
	// The depot holds this share of the raid value.
	public const DEPOT_FACTOR = 1.2;
	// Highest garrison combat bonus of a milestone, in %.
	public const MAX_BONUS = 1000;
	// Hour of the server day at which every lair draws its doctrine for the next day, unless staff set another.
	public const RENEWAL_HOUR = 23;
	public const MAX_DOCTRINES = 8;
	// Force factor of a doctrine: its combat ships are worth value x curve force x this factor.
	public const MAX_DOCTRINE_FORCE = 100;
	// Ship that carries the whole depot, on top of every doctrine.
	public const CARGO_SHIP = 203;
	// Dépôt de Faction every lair has at level 1, so that friends of the lair account can hold there.
	public const HOLD_BUILDING = 34;
	// Share of the depot a winning attacker takes.
	public const LOOT_SHARE = 0.5;
	public const MAX_MILESTONES = 12;
	// The name is the account name and the name of every lair planet, whose column holds 20 characters.
	public const NAME_LENGTH = 20;
	// Season days the admin page projects the curve on.
	public const PROJECTION_DAYS = [1, 7, 14, 30, 60, 100];
	// Ships no lair ever holds, each with the ship that takes its place at about the same value:
	// the Corvette corsaire (280) gives way to Traqueurs (215).
	public const NPC_ONLY_SHIPS = [280 => 215];

	// Galaxy spheres of the lair planets (s_piratenplanetNN), by family of the planet's own image.
	public const SPHERES = [
		'trocken' => [1, 7, 10, 14, 15, 16], 'wuesten' => [1, 7, 10, 14, 15, 16], 'dschjungel' => [3, 6, 12, 20],
		'normaltemp' => [5, 6, 13, 19], 'wasser' => [4, 11, 18], 'eis' => [2, 8, 9, 11, 17],
	];

	private const DEPOT_FIELDS = [901 => 'metal', 902 => 'crystal', 903 => 'deuterium'];

	// The galaxy sphere of a lair planet, from the family of its image; its ground view stays the classic one.
	public static function sphere(string $image, int $planetId): string
	{
		$pool = self::SPHERES[PlayerUtil::imageFamily($image)] ?? self::SPHERES['normaltemp'];
		return sprintf('piratenplanet%02d', $pool[$planetId % count($pool)]);
	}

	// Missions a lair planet takes: attacks and spies, and none while the module is off. Its debris stays open.
	public static function missions($universe = 0): array
	{
		return Corsairs::enabled($universe) ? [1, 2, 6] : [];
	}

	// Positions 1-5 lean to crystal, 6-10 to metal and 11-15 to deuterium.
	public static function leaning(int $position): int
	{
		return $position <= 5 ? 902 : ($position <= 10 ? 901 : 903);
	}

	public static function templates($universe): array
	{
		$rows = Database::get()->select('SELECT * FROM %%LAIR_TEMPLATES%% WHERE universe = :universe ORDER BY tier;',
			[':universe' => $universe]);
		return array_column($rows, null, 'tier');
	}

	// The single lair template of a universe, or null.
	public static function settings($universe): ?array
	{
		$templates = self::templates($universe);
		return $templates ? reset($templates) : null;
	}

	public static function template($tier)
	{
		return Database::get()->selectSingle('SELECT * FROM %%LAIR_TEMPLATES%% WHERE tier = :tier;', [':tier' => $tier]);
	}

	public static function doctrines($tier): array
	{
		return Database::get()->select('SELECT * FROM %%LAIR_DOCTRINES%% WHERE tier = :tier ORDER BY slot;', [':tier' => $tier]);
	}

	// The lair account receives its combat and spy reports like any defender. It logs in once an admin gives it
	// a password (the one set here is not a hash) and its address cannot receive mail. It is left out of the
	// inactivity reminder and the ranking. A name already used in the universe leaves the lairs without an account.
	public static function createAccounts($universe): void
	{
		$db = Database::get();
		$config = Config::get($universe);
		foreach (self::templates($universe) as $tier => $template) {
			if ($db->selectSingle('SELECT id FROM %%USERS%% WHERE universe = :universe AND username = :name;',
				[':universe' => $universe, ':name' => $template['name']])) {
				continue;
			}
			$db->insert('INSERT INTO %%USERS%% SET username = :name, password = :password, email = :mail, email_2 = :mail,
				lang = :lang, universe = :universe, ip_at_reg = :ip, register_time = :time, onlinetime = :time,
				dpath = :dpath, timezone = :timezone, is_corsair = 1, inactive_mail = 1;', [
				':name' => $template['name'], ':password' => '!', ':mail' => 'lair'.$tier.'@corsairs.invalid',
				':lang' => $config->lang, ':universe' => $universe, ':ip' => '127.0.0.1', ':time' => TIMESTAMP,
				':dpath' => DEFAULT_THEME, ':timezone' => $config->timezone,
			]);
			$db->update('UPDATE %%LAIR_TEMPLATES%% SET owner_id = :owner WHERE tier = :tier;',
				[':owner' => $db->lastInsertId(), ':tier' => $tier]);
		}
	}

	// A new universe starts with the settings and doctrines of another one, without lairs.
	public static function copyTemplates($from, $to): void
	{
		$db = Database::get();
		$db->insert('INSERT INTO %%LAIR_TEMPLATES%% (universe, name, scaling, value, curve, leaning, renewal_hour)
			SELECT :to, name, scaling, value, curve, leaning, renewal_hour FROM %%LAIR_TEMPLATES%%
			WHERE universe = :from ORDER BY tier LIMIT 1;', [':to' => $to, ':from' => $from]);
		$db->insert('INSERT INTO %%LAIR_DOCTRINES%% (tier, slot, name, min_day, force_factor, garrison)
			SELECT copy.tier, d.slot, d.name, d.min_day, d.force_factor, d.garrison FROM %%LAIR_DOCTRINES%% d
			INNER JOIN %%LAIR_TEMPLATES%% source ON source.tier = d.tier AND source.universe = :from
			INNER JOIN %%LAIR_TEMPLATES%% copy ON copy.universe = :to;',
			[':to' => $to, ':from' => $from]);
		self::createAccounts($to);
	}

	// Ships of a doctrine, as entered, except that NPC_ONLY_SHIPS give way to their stand-in.
	public static function garrison(array $doctrine): array
	{
		global $reslist;
		$ships = array_map('floatval', FleetFunctions::unserialize($doctrine['garrison']));
		return self::withoutNpcShips(array_filter(array_intersect_key($ships, array_flip($reslist['fleet']))));
	}

	// Each NPC-only ship turns into its stand-in at about the same value, at least one of them.
	public static function withoutNpcShips(array $ships): array
	{
		foreach (self::NPC_ONLY_SHIPS as $ship => $standIn) {
			if (!isset($ships[$ship])) {
				continue;
			}
			$unit = self::shipCost([$standIn => 1]);
			$count = $unit > 0 ? max(1, round(self::shipCost([$ship => $ships[$ship]]) / $unit)) : $ships[$ship];
			unset($ships[$ship]);
			$ships[$standIn] = ($ships[$standIn] ?? 0) + $count;
		}
		return $ships;
	}

	// Value of ships in metal + 2 crystal + 4 deuterium.
	public static function shipCost(array $ships): float
	{
		global $pricelist;
		$cost = 0;
		foreach ($ships as $element => $count) {
			foreach (ExpeditionLog::METAL_EQUIVALENT as $resource => $units) {
				$cost += $count * ($pricelist[$element]['cost'][$resource] ?? 0) * $units;
			}
		}
		return $cost;
	}

	// The same ships in the same proportions, worth about $target. Every ship type keeps at least one unit.
	public static function scaleGarrison(array $ships, float $target): array
	{
		$cost = self::shipCost($ships);
		if ($cost <= 0) {
			return $ships;
		}
		$scaled = [];
		foreach ($ships as $element => $count) {
			$scaled[$element] = max(1, (int) round($count * $target / $cost));
		}
		return $scaled;
	}

	// Milestones "day:value:force:bonus;..." as [day, value, force, bonus] by day; a point without its bonus
	// (a curve of three columns) has a bonus of 0. Malformed points are skipped.
	public static function curve(string $curve): array
	{
		$points = [];
		foreach (explode(';', $curve) as $point) {
			$parts = explode(':', trim($point));
			if (count($parts) === 3) {
				$parts[] = '0';
			}
			if (count($parts) !== 4 || count(array_filter($parts, 'is_numeric')) !== 4) {
				continue;
			}
			[$day, $value, $force, $bonus] = [(int) $parts[0], (float) $parts[1], (float) $parts[2], (float) $parts[3]];
			if ($day >= 1 && $value > 0 && $force > 0 && $bonus >= 0) {
				$points[$day] = [$day, $value, $force, $bonus];
			}
		}
		ksort($points);
		return array_values($points);
	}

	public static function serializeCurve(array $points): string
	{
		return implode(';', array_map(fn ($point) => (int) $point[0].':'.number_format($point[1], 0, '.', '').':'
			.self::decimal($point[2]).':'.rtrim(rtrim(number_format($point[3] ?? 0, 2, '.', ''), '0'), '.'), $points));
	}

	private static function decimal(float $number): string
	{
		$text = rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.');
		return strpos($text, '.') === false ? $text.'.0' : $text;
	}

	// Value, garrison force and garrison combat bonus on a season day. Before the first milestone and after
	// the last one the curve stays flat; between two of them the value grows geometrically, the force and
	// the bonus linearly.
	public static function interpolate(array $points, int $day): ?array
	{
		if (!$points) {
			return null;
		}
		$last = end($points);
		if ($day <= $points[0][0] || $day >= $last[0]) {
			$point = $day <= $points[0][0] ? $points[0] : $last;
			return ['value' => $point[1], 'force' => $point[2], 'bonus' => $point[3] ?? 0.0];
		}
		for ($n = 1; $points[$n][0] < $day; $n++);
		[$d0, $v0, $f0, $b0] = $points[$n - 1] + [3 => 0.0];
		[$d1, $v1, $f1, $b1] = $points[$n] + [3 => 0.0];
		$share = ($day - $d0) / ($d1 - $d0);
		return ['value' => $v0 * ($v1 / $v0) ** $share, 'force' => $f0 + ($f1 - $f0) * $share,
			'bonus' => $b0 + ($b1 - $b0) * $share];
	}

	// Raid value of a season day, the garrison force, which is null when the doctrines are taken as entered,
	// and the garrison combat bonus in %, 0 without the curve.
	public static function strength(array $template, int $day): array
	{
		if (!empty($template['scaling'])) {
			$point = self::interpolate(self::curve((string) $template['curve']), $day);
			if ($point) {
				return ['value' => round($point['value']), 'force' => $point['force'], 'bonus' => $point['bonus']];
			}
		}
		return ['value' => (float) $template['value'], 'force' => null, 'bonus' => 0.0];
	}

	// The garrison fights with its weapons, shields and armour raised by the bonus, in %, the way techs
	// raise them (+10 % a level).
	public static function combatFactor(array $factor, float $bonus): array
	{
		foreach (['Attack', 'Shield', 'Defensive'] as $key) {
			$factor[$key] = ($factor[$key] ?? 0) + $bonus / 100;
		}
		return $factor;
	}

	// Combat ships a doctrine puts on a lair: worth value x curve force x doctrine force with auto-scaling,
	// else the entered counts.
	public static function scaledGarrison(array $doctrine, array $strength): array
	{
		$ships = self::garrison($doctrine);
		return $strength['force'] === null ? $ships
			: self::scaleGarrison($ships, $strength['value'] * $strength['force'] * self::doctrineForce($doctrine));
	}

	public static function doctrineForce(array $doctrine): float
	{
		$force = (float) ($doctrine['force_factor'] ?? 1);
		return $force > 0 ? $force : 1.0;
	}

	// Cargo ships that hold the whole depot, at the capacity the ship has in the game data.
	public static function cargo(array $depot): array
	{
		global $pricelist;
		$capacity = (float) ($pricelist[self::CARGO_SHIP]['capacity'] ?? 0);
		$units = array_sum($depot);
		return $capacity > 0 && $units > 0 ? [self::CARGO_SHIP => (int) ceil($units / $capacity)] : [];
	}

	// Combat ships plus the cargo ships of the depot.
	public static function withCargo(array $ships, array $depot): array
	{
		foreach (self::cargo($depot) as $ship => $count) {
			$ships[$ship] = ($ships[$ship] ?? 0) + $count;
		}
		return $ships;
	}

	// Most a raid can take, as a share of the raid value: LOOT_SHARE of the depot plus the debris of the
	// whole garrison, at the universe debris rate of ships ($debrisRate, Fleet_Cdr / 100). Ships flagged
	// nodebris leave none.
	public static function maxRaid(array $ships, float $value, float $debrisRate, array $noDebris = []): float
	{
		global $pricelist;
		if ($value <= 0) {
			return 0.0;
		}
		$debris = [901 => 0, 902 => 0];
		foreach (array_diff_key($ships, $noDebris) as $element => $count) {
			foreach (array_keys($debris) as $resource) {
				$debris[$resource] += $count * ($pricelist[$element]['cost'][$resource] ?? 0) * $debrisRate;
			}
		}
		return (self::LOOT_SHARE * self::DEPOT_FACTOR * $value + ExpeditionLog::metalEquivalent($debris)) / $value;
	}

	// The depot holds DEPOT_FACTOR times the raid value, a third of it in each resource. The leaning
	// share of the whole moves to the resource of the position. The value stays exact: metal takes
	// the rounding.
	public static function depot(array $template, int $position): array
	{
		$total = round(self::DEPOT_FACTOR * (float) $template['value']);
		$share = (float) $template['leaning'];
		$depot = [];
		foreach (ExpeditionLog::METAL_EQUIVALENT as $id => $units) {
			$value = $total / 3 * (1 - $share) + ($id === self::leaning($position) ? $total * $share : 0);
			$depot[$id] = floor($value / $units);
		}
		$depot[901] = $total - ExpeditionLog::metalEquivalent([902 => $depot[902], 903 => $depot[903]]);
		return $depot;
	}

	// Lair day of a time, as a server date: a lair day starts at the renewal hour. From 12:00 on, the renewal
	// opens the next calendar day (23:00 on the 9th starts the 10th); before 12:00, the day it falls on
	// (06:00 on the 9th starts the 9th). At 0 the lair days are the calendar days.
	public static function lairDate(int $time, int $hour = 0): string
	{
		$now = (int) date('G', $time);
		$shift = $hour >= 12 && $now >= $hour ? '+1 day' : ($hour > 0 && $hour < 12 && $now < $hour ? '-1 day' : null);
		$date = date('Y-m-d', $time);
		return $shift === null ? $date : date('Y-m-d', strtotime($shift, (int) strtotime($date.' 12:00')));
	}

	// Season day of a time, counted in lair days: day 1 is the day of $start.
	public static function seasonDay(int $time, int $start, int $hour = 0): int
	{
		$day = DateTime::createFromFormat('!Y-m-d', self::lairDate($time, $hour));
		$first = DateTime::createFromFormat('!Y-m-d', date('Y-m-d', $start));
		return max(1, (int) $first->diff($day)->format('%r%a') + 1);
	}

	// Doctrine period of a time: one lair day, so every lair draws once a day at the renewal hour.
	public static function rotationSlot(int $time, int $hour = 0): string
	{
		return self::lairDate($time, $hour);
	}

	// Renewal hour of a template, server time.
	public static function renewalHour(array $template): int
	{
		$hour = (int) ($template['renewal_hour'] ?? self::RENEWAL_HOUR);
		return $hour >= 0 && $hour <= 23 ? $hour : self::RENEWAL_HOUR;
	}

	// Next renewal after a time.
	public static function nextRenewal(int $time, int $hour): int
	{
		$next = (int) strtotime(date('Y-m-d', $time).sprintf(' %02d:00', $hour));
		return $next > $time ? $next : (int) strtotime(date('Y-m-d', (int) strtotime('tomorrow', $time)).sprintf(' %02d:00', $hour));
	}

	// Index of the doctrine a lair holds in a rotation slot, the same for every call of that slot.
	public static function draw(string $slot, int $planetId, int $tier, int $count): int
	{
		return $count > 0 ? (int) (hexdec(substr(md5($slot.':'.$planetId.':'.$tier), 0, 7)) % $count) : 0;
	}

	// Doctrines in the rotation on a season day. Should none have started yet, the earliest ones stand in.
	public static function activeDoctrines(array $doctrines, int $day): array
	{
		$active = array_values(array_filter($doctrines, fn ($doctrine) => (int) $doctrine['min_day'] <= $day));
		if (!$active && $doctrines) {
			$first = min(array_map(fn ($doctrine) => (int) $doctrine['min_day'], $doctrines));
			$active = array_values(array_filter($doctrines, fn ($doctrine) => (int) $doctrine['min_day'] === $first));
		}
		return $active;
	}

	// What a lair holds at a time: its template, season day, strength, doctrine and garrison.
	public static function state(array $planet, int $time): ?array
	{
		$template = self::template($planet['lair_tier']);
		if (!$template) {
			return null;
		}
		$hour = self::renewalHour($template);
		$day = self::seasonDay($time, self::start($template['universe']), $hour);
		$strength = self::strength($template, $day);
		$doctrines = self::activeDoctrines(self::doctrines($planet['lair_tier']), $day);
		$doctrine = $doctrines
			? $doctrines[self::draw(self::rotationSlot($time, $hour), (int) $planet['id'], (int) $planet['lair_tier'], count($doctrines))]
			: null;
		$depot = self::depot(['value' => $strength['value']] + $template, (int) ($planet['planet'] ?? 0));
		return [
			'template'	=> $template,
			'day'		=> $day,
			'strength'	=> $strength,
			'doctrine'	=> $doctrine,
			'depot'		=> $depot,
			'garrison'	=> $doctrine ? self::withCargo(self::scaledGarrison($doctrine, $strength), $depot) : [],
		];
	}

	public static function doctrine(array $planet, int $time): ?array
	{
		$state = self::state($planet, $time);
		return $state ? $state['doctrine'] : null;
	}

	// Midnight of season day 1: the date staff set, else the day the first player registered, else today.
	public static function start($universe): int
	{
		$start = (int) Config::get($universe)->lair_start;
		if ($start <= 0) {
			$start = (int) Database::get()->selectSingle('SELECT MIN(register_time) AS first FROM %%USERS%%
				WHERE universe = :universe AND authlevel = :player AND is_corsair = 0 AND class_corsair = 0;',
				[':universe' => $universe, ':player' => AUTH_USR], 'first');
		}
		return (int) strtotime('today', $start > 0 ? $start : TIMESTAMP);
	}

	public static function noDebris(): array
	{
		$rows = Database::get()->select('SELECT elementID FROM %%VARS%% WHERE nodebris = 1;');
		return array_flip(array_column($rows, 'elementID'));
	}

	// Puts the lair back to its strength and doctrine at $time, and returns its template with the raid
	// value and the garrison combat bonus of that time, or false without one. Only the lair planet is reset.
	// Fleets stationed there keep their losses.
	public static function reset(array $planet, ?int $time = null)
	{
		global $reslist, $resource;
		$state = self::state($planet, $time ?? TIMESTAMP);
		if (!$state) {
			return false;
		}
		$template = ['value' => $state['strength']['value'], 'bonus' => $state['strength']['bonus']] + $state['template'];
		$fields = [];
		$params = [':planetId' => $planet['id']];
		foreach (array_merge($reslist['fleet'], $reslist['defense'], $reslist['missile']) as $element) {
			$fields[] = '`'.$resource[$element].'` = :'.$resource[$element];
			$params[':'.$resource[$element]] = $state['garrison'][$element] ?? 0;
		}
		foreach ($state['depot'] as $element => $amount) {
			$fields[] = '`'.self::DEPOT_FIELDS[$element].'` = :'.self::DEPOT_FIELDS[$element];
			$params[':'.self::DEPOT_FIELDS[$element]] = $amount;
		}
		Database::get()->update('UPDATE %%PLANETS%% SET '.implode(', ', $fields).' WHERE id = :planetId;', $params);
		return $template;
	}

	// Lairs and Onchbot planets reserve their system. Each tier has one stratum per lair over all
	// systems in order, and each new lair takes a random free system of its emptiest stratum.
	public static function plan(array $planets, array $wanted, int $galaxies, int $systems, int $positions, ?callable $random = null): array
	{
		$random ??= 'random_int';
		$positions = min($positions, self::POSITIONS);
		$count = $galaxies * $systems;
		$taken = $blocked = $lairs = [];
		foreach ($planets as $planet) {
			$index = ($planet['galaxy'] - 1) * $systems + $planet['system'] - 1;
			$taken[$index][$planet['planet']] = true;
			if (!empty($planet['lair_tier']) || !empty($planet['class_corsair'])) {
				$blocked[$index] = true;
			}
			if (!empty($planet['lair_tier'])) {
				$lairs[$planet['lair_tier']][] = [$index, (int) $planet['planet']];
			}
		}

		$plan = [];
		foreach ($wanted as $tier => $amount) {
			$strata = count($lairs[$tier] ?? []) + $amount;
			$filled = array_fill(0, $strata, 0);
			$leanings = [901 => 0, 902 => 0, 903 => 0];
			foreach ($lairs[$tier] ?? [] as [$index, $position]) {
				$filled[min($strata - 1, intdiv($index * $strata, $count))]++;
				$leanings[self::leaning($position)]++;
			}
			for ($n = 0; $n < $amount; $n++) {
				$spot = self::spot($taken, $blocked, $filled, $leanings, $count, $positions, $random);
				if ($spot === null) {
					break;
				}
				[$index, $position, $stratum] = $spot;
				$filled[$stratum]++;
				$leanings[self::leaning($position)]++;
				$taken[$index][$position] = $blocked[$index] = true;
				$plan[] = [$tier, intdiv($index, $systems) + 1, $index % $systems + 1, $position];
			}
		}
		return $plan;
	}

	// The least used leaning comes first, then the emptiest stratum.
	private static function spot(array $taken, array $blocked, array $filled, array $leanings, int $count, int $positions, callable $random)
	{
		$strata = count($filled);
		foreach (self::leastFirst($leanings, $random) as $leaning) {
			$slots = array_filter(range(1, $positions), fn ($position) => self::leaning($position) === $leaning);
			foreach (self::leastFirst($filled, $random) as $stratum) {
				$options = [];
				$last = intdiv(($stratum + 1) * $count + $strata - 1, $strata);
				for ($index = intdiv($stratum * $count + $strata - 1, $strata); $index < $last; $index++) {
					$free = isset($blocked[$index]) ? [] : array_values(array_diff($slots, array_keys($taken[$index] ?? [])));
					if ($free) {
						$options[$index] = $free;
					}
				}
				if ($options) {
					$index = array_keys($options)[$random(0, count($options) - 1)];
					return [$index, $options[$index][$random(0, count($options[$index]) - 1)], $stratum];
				}
			}
		}
		return null;
	}

	// Keys by ascending count, ties in random order.
	private static function leastFirst(array $counts, callable $random): array
	{
		$order = [];
		foreach ($counts as $key => $count) {
			$order[$key] = [$count, $random(0, 1 << 30)];
		}
		asort($order);
		return array_keys($order);
	}

	// Busy lairs stay. The others go from the most common leaning first.
	public static function surplus(array $lairs, int $amount, ?callable $random = null): array
	{
		$random ??= 'random_int';
		$leanings = [901 => 0, 902 => 0, 903 => 0];
		$free = [];
		foreach ($lairs as $lair) {
			$leaning = self::leaning((int) $lair['planet']);
			$leanings[$leaning]++;
			if (empty($lair['busy'])) {
				$free[$leaning][] = $lair;
			}
		}
		$chosen = [];
		while (count($chosen) < $amount && ($free = array_filter($free))) {
			$order = self::leastFirst(array_intersect_key($leanings, $free), $random);
			$leaning = end($order);
			$pick = $random(0, count($free[$leaning]) - 1);
			$chosen[] = $free[$leaning][$pick];
			array_splice($free[$leaning], $pick, 1);
			$leanings[$leaning]--;
		}
		return $chosen;
	}

	// A lair is busy while a fleet of another account flies to it or holds there, while debris
	// lies on its field, or while a moon (the mobile moon of a Corsair) is over it.
	public static function lairs($universe): array
	{
		return Database::get()->select('SELECT p.id, p.id_owner, p.galaxy, p.`system`, p.planet, p.lair_tier,
			(EXISTS (SELECT 1 FROM %%FLEETS%% f WHERE f.fleet_end_id = p.id AND f.fleet_owner != p.id_owner
				AND f.fleet_mess != :return) OR p.der_metal > 0 OR p.der_crystal > 0 OR p.id_luna != 0) AS busy
			FROM %%PLANETS%% p INNER JOIN %%LAIR_TEMPLATES%% t ON t.tier = p.lair_tier
			WHERE p.universe = :universe AND p.planet_type = 1
			ORDER BY p.galaxy, p.`system`, p.planet;', [':universe' => $universe, ':return' => FLEET_RETURN]);
	}

	// Brings the universe to $target lairs: creates the missing ones, removes free ones in surplus.
	public static function sync($universe, $target, ?callable $random = null): array
	{
		return self::locked($universe, function () use ($universe, $target, $random) {
			$db = Database::get();
			$config = Config::get($universe);
			$template = self::required($universe);
			$tier = (int) $template['tier'];
			$lairs = self::lairs($universe);
			$result = ['created' => 0, 'removed' => 0, 'kept' => 0, 'missing' => 0];
			// Lairs never share a system, so there are never more than there are systems.
			$target = max(0, min($config->max_galaxy * $config->max_system, 65535, (int) $target));
			$db->update('UPDATE %%LAIR_TEMPLATES%% SET target = :target WHERE tier = :tier;', [':target' => $target, ':tier' => $tier]);
			$surplus = count($lairs) - $target;
			if ($surplus > 0) {
				$removed = self::surplus($lairs, $surplus, $random);
				foreach ($removed as $lair) {
					self::remove($lair);
				}
				$result['removed'] = count($removed);
				$result['kept'] = $surplus - count($removed);
			} elseif ($surplus < 0) {
				$plan = self::plan(self::occupancy($universe), [$tier => -$surplus], $config->max_galaxy, $config->max_system,
					$config->max_planets, $random);
				foreach ($plan as [, $galaxy, $system, $position]) {
					self::create($universe, $template, $galaxy, $system, $position);
				}
				$result['created'] = count($plan);
				$result['missing'] = -$surplus - count($plan);
			}
			return $result;
		});
	}

	public static function add($universe, int $galaxy, int $system, int $position): int
	{
		return self::locked($universe, function () use ($universe, $galaxy, $system, $position) {
			$template = self::required($universe);
			if ($position > self::POSITIONS || !PlayerUtil::checkPosition($universe, $galaxy, $system, $position)) {
				throw new DomainException('lairs_bad_position');
			}
			$conflicts = Database::get()->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% p
				LEFT JOIN %%USERS%% u ON u.id = p.id_owner
				WHERE p.universe = :universe AND p.galaxy = :galaxy AND p.`system` = :system
				AND (p.planet = :position OR p.lair_tier != 0 OR u.class_corsair = 1);',
				[':universe' => $universe, ':galaxy' => $galaxy, ':system' => $system, ':position' => $position], 'n');
			if ($conflicts) {
				throw new DomainException('lairs_position_taken');
			}
			$planetId = self::create($universe, $template, $galaxy, $system, $position);
			Database::get()->update('UPDATE %%LAIR_TEMPLATES%% SET target = target + 1 WHERE tier = :tier;', [':tier' => $template['tier']]);
			return $planetId;
		});
	}

	public static function drop($universe, int $planetId): void
	{
		self::locked($universe, function () use ($universe, $planetId) {
			$lair = current(array_filter(self::lairs($universe), fn ($lair) => $lair['id'] == $planetId));
			if (!$lair) {
				throw new DomainException('lairs_unknown_lair');
			}
			if ($lair['busy']) {
				throw new DomainException('lairs_busy');
			}
			self::remove($lair);
			Database::get()->update('UPDATE %%LAIR_TEMPLATES%% SET target = GREATEST(target, 1) - 1 WHERE tier = :tier;',
				[':tier' => $lair['lair_tier']]);
		});
	}

	// Names the lair account and every lair planet, sets season day 1 and, when given, the renewal hour:
	// the hour of the server day, 0 to 23, at which every lair draws its doctrine and takes the strength of
	// the next lair day. All or none; existing lairs change at once. The name stays unique among the
	// accounts of the universe. Day 1 comes from a YYYY-MM-DD date, or from the first registration with an
	// empty one.
	public static function saveSeason($universe, string $name, string $date, $hour = null): void
	{
		$name = self::checkName($name);
		$start = self::checkDate($date);
		$hour = $hour === null ? null : self::checkHour($hour);
		self::locked($universe, function () use ($universe, $name, $start, $hour) {
			self::applyName($universe, $name);
			if ($hour !== null) {
				self::applyHour($universe, $hour);
			}
			self::applyStart($universe, $start);
		});
	}

	private static function checkHour($hour): int
	{
		$hour = trim((string) $hour);
		if (!ctype_digit($hour) || (int) $hour > 23) {
			throw new DomainException('lairs_bad_hour');
		}
		return (int) $hour;
	}

	private static function applyHour($universe, int $hour): void
	{
		Database::get()->update('UPDATE %%LAIR_TEMPLATES%% SET renewal_hour = :hour WHERE tier = :tier;',
			[':hour' => $hour, ':tier' => self::required($universe)['tier']]);
	}

	// $milestones lists ['day' => ..., 'value' => ..., 'force' => ..., 'bonus' => ...]; empty rows are dropped
	// and a missing bonus is 0. Existing lairs take the new strength at once.
	public static function saveScaling($universe, $scaling, $value, array $milestones, $leaning): void
	{
		$scaling = (int) (bool) $scaling;
		$value = round((float) $value);
		$leaning = (float) $leaning;
		if ($value < 0 || $value > 1e15 || $leaning < 0 || $leaning > 1) {
			throw new DomainException('lairs_bad_scaling');
		}
		$points = [];
		foreach ($milestones as $row) {
			$fields = array_map(fn ($key) => trim(str_replace(',', '.', (string) ($row[$key] ?? ''))), ['day', 'value', 'force', 'bonus']);
			if (implode('', $fields) === '') {
				continue;
			}
			[$day, $pointValue, $force, $bonus] = $fields;
			$bonus = $bonus === '' ? '0' : $bonus;
			if (!ctype_digit($day) || !is_numeric($pointValue) || !is_numeric($force) || !is_numeric($bonus)) {
				throw new DomainException('lairs_bad_curve');
			}
			[$day, $pointValue, $force, $bonus] = [(int) $day, round((float) $pointValue), round((float) $force, 4), round((float) $bonus, 2)];
			if ($day < 1 || $day > 65535 || $pointValue < 1 || $pointValue > 1e15 || $force <= 0 || $force > 1000
				|| $bonus < 0 || $bonus > self::MAX_BONUS || isset($points[$day])) {
				throw new DomainException('lairs_bad_curve');
			}
			$points[$day] = [$day, $pointValue, $force, $bonus];
		}
		ksort($points);
		$curve = self::serializeCurve(array_values($points));
		if (($scaling && !$points) || count($points) > self::MAX_MILESTONES || strlen($curve) > 255) {
			throw new DomainException('lairs_bad_curve');
		}
		self::locked($universe, function () use ($universe, $scaling, $value, $curve, $leaning) {
			$template = self::required($universe);
			Database::get()->update('UPDATE %%LAIR_TEMPLATES%% SET scaling = :scaling, value = :value, curve = :curve,
				leaning = :leaning WHERE tier = :tier;',
				[':scaling' => $scaling, ':value' => $value, ':curve' => $curve, ':leaning' => $leaning, ':tier' => $template['tier']]);
			self::resetAll($universe);
		});
	}

	// $doctrines lists ['name' => ..., 'min_day' => ..., 'force' => ..., 'garrison' => [ship => count]] in slot
	// order; empty ones are dropped. A missing force is 1. NPC_ONLY_SHIPS are refused. At least one doctrine runs
	// from day 1. Existing lairs change at once.
	public static function saveDoctrines($universe, array $doctrines): void
	{
		global $reslist;
		$rows = [];
		foreach ($doctrines as $doctrine) {
			$name = trim((string) ($doctrine['name'] ?? ''));
			$ships = [];
			foreach ($reslist['fleet'] as $element) {
				$count = (int) ($doctrine['garrison'][$element] ?? 0);
				if ($count < 0 || ($count > 0 && isset(self::NPC_ONLY_SHIPS[$element]))) {
					throw new DomainException('lairs_bad_doctrines');
				}
				if ($count > 0) {
					$ships[] = $element.','.$count;
				}
			}
			if (!$ships && $name === '') {
				continue;
			}
			$garrison = implode(';', $ships);
			$minDay = (int) ($doctrine['min_day'] ?? 1);
			$force = trim(str_replace(',', '.', (string) ($doctrine['force'] ?? '1')));
			$force = $force === '' ? 1.0 : (is_numeric($force) ? round((float) $force, 2) : 0.0);
			if (!$ships || $name === '' || mb_strlen($name) > 32 || strlen($garrison) > 255 || $minDay < 1 || $minDay > 65535
				|| $force <= 0 || $force > self::MAX_DOCTRINE_FORCE) {
				throw new DomainException('lairs_bad_doctrines');
			}
			$rows[] = [$name, $minDay, $garrison, $force];
		}
		if (!$rows || count($rows) > self::MAX_DOCTRINES || min(array_column($rows, 1)) !== 1) {
			throw new DomainException('lairs_bad_doctrines');
		}
		self::locked($universe, function () use ($universe, $rows) {
			$db = Database::get();
			$tier = self::required($universe)['tier'];
			$db->delete('DELETE FROM %%LAIR_DOCTRINES%% WHERE tier = :tier;', [':tier' => $tier]);
			foreach ($rows as $slot => [$name, $minDay, $garrison, $force]) {
				$db->insert('INSERT INTO %%LAIR_DOCTRINES%% SET tier = :tier, slot = :slot, name = :name, min_day = :minDay,
					force_factor = :force, garrison = :garrison;', [':tier' => $tier, ':slot' => $slot + 1, ':name' => $name,
					':minDay' => $minDay, ':force' => $force, ':garrison' => $garrison]);
			}
			self::resetAll($universe);
		});
	}

	private static function checkName(string $name): string
	{
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > self::NAME_LENGTH || !PlayerUtil::isNameValid($name)) {
			throw new DomainException('lairs_bad_name');
		}
		return $name;
	}

	private static function checkDate(string $date): int
	{
		if ($date === '') {
			return 0;
		}
		$day = DateTime::createFromFormat('!Y-m-d', $date);
		if (!$day || $day->format('Y-m-d') !== $date) {
			throw new DomainException('lairs_bad_date');
		}
		return $day->getTimestamp();
	}

	private static function applyName($universe, string $name): void
	{
		$db = Database::get();
		$template = self::required($universe);
		if ($name === $template['name']) {
			return;
		}
		if ($db->selectSingle('SELECT id FROM %%USERS%% WHERE universe = :universe AND username = :name AND id != :owner;',
			[':universe' => $universe, ':name' => $name, ':owner' => $template['owner_id']])) {
			throw new DomainException('lairs_name_taken');
		}
		$db->update('UPDATE %%LAIR_TEMPLATES%% SET name = :name WHERE tier = :tier;', [':name' => $name, ':tier' => $template['tier']]);
		$db->update('UPDATE %%USERS%% SET username = :name WHERE id = :owner AND universe = :universe AND is_corsair = 1;',
			[':name' => $name, ':owner' => $template['owner_id'], ':universe' => $universe]);
		$db->update('UPDATE %%PLANETS%% SET name = :name WHERE lair_tier = :tier AND universe = :universe;',
			[':name' => $name, ':tier' => $template['tier'], ':universe' => $universe]);
	}

	private static function applyStart($universe, int $start): void
	{
		$config = Config::get($universe);
		$config->lair_start = $start;
		$config->save();
		self::resetAll($universe);
	}

	private static function resetAll($universe): void
	{
		foreach (self::lairs($universe) as $lair) {
			self::reset($lair);
		}
	}

	private static function required($universe): array
	{
		$template = self::settings($universe);
		if (!$template) {
			throw new DomainException('lairs_no_template');
		}
		return $template;
	}

	// Registration takes the same universe row lock before it draws a home planet.
	private static function locked($universe, callable $work)
	{
		if (!Corsairs::enabled($universe)) {
			throw new DomainException('lairs_module_off');
		}
		$db = Database::get();
		$db->beginTransaction();
		try {
			$db->selectSingle('SELECT uni FROM %%CONFIG%% WHERE uni = :universe FOR UPDATE;', [':universe' => $universe]);
			$result = $work();
			$db->commit();
			return $result;
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
	}

	private static function occupancy($universe): array
	{
		return Database::get()->select('SELECT p.galaxy, p.`system`, p.planet, p.lair_tier, u.class_corsair
			FROM %%PLANETS%% p LEFT JOIN %%USERS%% u ON u.id = p.id_owner
			WHERE p.universe = :universe AND p.planet_type = 1;', [':universe' => $universe]);
	}

	// The lair goes to the lair account, and becomes its home planet while it has none. It has a Dépôt de
	// Faction at level 1, which resets leave alone.
	private static function create($universe, array $template, int $galaxy, int $system, int $position): int
	{
		global $resource;
		$db = Database::get();
		$sql = 'SELECT id, id_planet FROM %%USERS%% WHERE id = :id AND universe = :universe AND is_corsair = 1;';
		$owner = $db->selectSingle($sql, [':id' => $template['owner_id'], ':universe' => $universe]);
		if (!$owner) {
			self::createAccounts($universe);
			$owner = $db->selectSingle($sql, [':id' => self::template($template['tier'])['owner_id'], ':universe' => $universe]);
		}
		if (!$owner) {
			throw new DomainException('lairs_name_taken');
		}
		$planetId = PlayerUtil::createPlanet($galaxy, $system, $position, $universe, $owner['id'], $template['name']);
		if ($planetId === false) {
			throw new DomainException('lairs_position_taken');
		}
		$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier, `'.$resource[self::HOLD_BUILDING].'` = 1, field_current = field_current + 1
			WHERE id = :id;', [':tier' => $template['tier'], ':id' => $planetId]);
		if (empty($owner['id_planet'])) {
			$db->update('UPDATE %%USERS%% SET galaxy = :galaxy, `system` = :system, planet = :planet, id_planet = :id WHERE id = :owner;',
				[':galaxy' => $galaxy, ':system' => $system, ':planet' => $position, ':id' => $planetId, ':owner' => $owner['id']]);
		}
		self::reset(['id' => $planetId, 'planet' => $position, 'lair_tier' => $template['tier']]);
		return (int) $planetId;
	}

	// The lair account stays. Another of its lairs, if any, becomes its home planet.
	private static function remove(array $lair): void
	{
		$db = Database::get();
		$home = $db->selectSingle('SELECT id_planet FROM %%USERS%% WHERE id = :owner;', [':owner' => $lair['id_owner']], 'id_planet');
		if ($home == $lair['id']) {
			$next = $db->selectSingle('SELECT id, galaxy, `system`, planet FROM %%PLANETS%%
				WHERE id_owner = :owner AND id != :id AND planet_type = 1 ORDER BY id LIMIT 1;',
				[':owner' => $lair['id_owner'], ':id' => $lair['id']]) ?: ['id' => 0, 'galaxy' => 0, 'system' => 0, 'planet' => 0];
			$db->update('UPDATE %%USERS%% SET galaxy = :galaxy, `system` = :system, planet = :planet, id_planet = :id
				WHERE id = :owner;', [':galaxy' => $next['galaxy'], ':system' => $next['system'], ':planet' => $next['planet'],
				':id' => $next['id'], ':owner' => $lair['id_owner']]);
		}
		PlayerUtil::deletePlanet($lair['id']);
	}
}
