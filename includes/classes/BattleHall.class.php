<?php

class BattleHall
{
	// Fights appear in the Battle Hall lists once they are older than this, in seconds.
	const LIST_DELAY = 7200;
	const LIMIT = 100;

	// topkb.moon: the fight was not a moon destruction, the moon survived, the moon was destroyed.
	const MOON_NONE = 0;
	const MOON_SAVED = 1;
	const MOON_DESTROYED = 2;

	const ROLE_ATTACKER = 1;
	const ROLE_DEFENDER = 2;

	// topkb.kind: what the players fought.
	const KIND_PLAYERS = 0;
	const KIND_LAIR = 1;
	const KIND_EXPEDITION = 2;

	// The category is frozen at impact. Unranked reports still have a public link.
	const LISTS = array('players' => 0, 'pve' => 1);
	const UNRANKED = 2;

	public static function pveCategory(bool $hasCorsair): int
	{
		return $hasCorsair ? self::UNRANKED : self::LISTS['pve'];
	}

	public static function lairCategory(array $sides): int
	{
		foreach ($sides as $fleets) {
			foreach ($fleets as $fleet) {
				if (!empty($fleet['player']['class_corsair'])) {
					return self::UNRANKED;
				}
			}
		}
		return self::LISTS['pve'];
	}

	// Sort columns of the list: destroyed units (the ranking) or the date of the fight.
	const ORDERS = array('units' => 'units DESC, time DESC', 'date' => 'time DESC');

	/** The list asked for, the players' one when it is unknown. */
	public static function listName(string $name): string
	{
		return isset(self::LISTS[$name]) ? $name : 'players';
	}

	public static function isListed(int $time, int $now): bool
	{
		return $time < $now - self::LIST_DELAY;
	}

	/** topkb.moon for a moon destruction, from the report's moonDestroySuccess. */
	public static function moonOutcome($moonDestroySuccess): int
	{
		return (int) $moonDestroySuccess === 1 ? self::MOON_DESTROYED : self::MOON_SAVED;
	}

	/**
	 * The listed fights of a list: the biggest or the newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function fights(int $universe, int $now, int $viewerId = 0, string $list = 'players',
		string $order = 'units'): array
	{
		$db = Database::get();
		$fights = self::listed($universe, $now, $list, $order);
		if (empty($fights)) {
			return array();
		}

		$placeholders = array();
		$params = array();
		foreach (array_values($fights) as $i => $fight) {
			$placeholders[] = ':rid'.$i;
			$params[':rid'.$i] = $fight['rid'];
		}
		$people = $db->select('SELECT t.rid, t.role, t.uid, t.username, u.username AS current_name
			FROM %%TOPKB_USERS%% t LEFT JOIN %%USERS%% u ON u.id = t.uid
			WHERE t.rid IN ('.implode(', ', $placeholders).');', $params);

		return self::rows($fights, $people, $now, $viewerId);
	}

	/** The LIMIT biggest or newest listed fights of a list, biggest or newest first. */
	private static function listed(int $universe, int $now, string $list, string $order): array
	{
		$sort = self::ORDERS[$order] ?? self::ORDERS['units'];
		$list = self::listName($list);
		if ($list === 'pve') {
			// Admins and the Corsair stay out of the lairs and expeditions podium.
			$hidden = ' AND NOT EXISTS (SELECT 1 FROM %%TOPKB_USERS%% p
				JOIN %%USERS%% u ON u.id = p.uid WHERE p.rid = k.rid AND '.PlayerUtil::staffOrCorsairSql().')';
		} else {
			// Fights between admins only stay out of the players' podium; fights with any non-admin still appear.
			$hidden = ' AND (EXISTS (SELECT 1 FROM %%TOPKB_USERS%% p LEFT JOIN %%USERS%% u ON u.id = p.uid
				WHERE p.rid = k.rid AND (u.id IS NULL OR u.authlevel < '.AUTH_ADM.'))
				OR NOT EXISTS (SELECT 1 FROM %%TOPKB_USERS%% p WHERE p.rid = k.rid))';
		}
		return Database::get()->select('SELECT rid, units, result, time, moon, kind FROM %%TOPKB%% k
			WHERE universe = :universe AND category = :category AND time < :listedBefore'.$hidden.'
			ORDER BY '.$sort.' LIMIT '.self::LIMIT.';', array(
			':universe'		=> $universe,
			':category'		=> self::LISTS[$list],
			':listedBefore'	=> $now - self::LIST_DELAY,
		));
	}

	/** Expire only public entries. Both visible top 100s of each list keep their links. */
	public static function expiryRules(int $universe, int $now, int $combatDays, int $expeditionDays, int $batch): array
	{
		if ($combatDays <= 0 && $expeditionDays <= 0) {
			return array();
		}
		$rules = array();
		foreach (self::LISTS as $list => $category) {
			if ($list === 'players' && $combatDays <= 0) {
				continue;
			}
			$keep = array();
			foreach (array_keys(self::ORDERS) as $order) {
				foreach (self::listed($universe, $now, $list, $order) as $fight) {
					$keep[$fight['rid']] = true;
				}
			}
			$params = array(':uni' => $universe, ':category' => $category);
			$slots = array();
			foreach (array_keys($keep) as $i => $rid) {
				$slots[] = ':keep'.$i;
				$params[':keep'.$i] = $rid;
			}
			// Lairs and expeditions share one podium but can have different retention periods.
			$kinds = $list === 'players' ? array(self::KIND_PLAYERS => $combatDays)
				: array(self::KIND_LAIR => $combatDays, self::KIND_EXPEDITION => $expeditionDays);
			$expired = array();
			foreach ($kinds as $kind => $days) {
				if ($days > 0) {
					$expired[] = '(kind = '.$kind.' AND time < :before'.$kind.')';
					$params[':before'.$kind] = $now - $days * 86400;
				}
			}
			// Include unranked Corsair encounters in the PvE expiry policy.
			$categories = $list === 'players' ? '= :category' : 'IN (:category, '.self::UNRANKED.')';
			$rules['hall_'.$list.'_'.$universe] = array(
				'sql' => 'DELETE k, u FROM (
					SELECT rid FROM %%TOPKB%% WHERE universe = :uni AND category '.$categories.'
					AND ('.implode(' OR ', $expired).')'
					.($slots ? ' AND rid NOT IN ('.implode(',', $slots).')' : '').'
					LIMIT '.$batch.'
				) old JOIN %%TOPKB%% k ON k.rid = old.rid AND k.universe = :universe
				LEFT JOIN %%TOPKB_USERS%% u ON u.rid = k.rid;',
				'params' => $params + array(':universe' => $universe),
			);
		}
		return $rules;
	}

	/**
	 * One row per fight: sides with the names of the day of the fight (the current name for old rows
	 * without one), group fights, lair or expedition, moon outcome, and whether the viewer took part.
	 *
	 * @param list<array<string, mixed>> $fights
	 * @param list<array<string, mixed>> $people
	 * @return list<array<string, mixed>>
	 */
	public static function rows(array $fights, array $people, int $now, int $viewerId = 0): array
	{
		$sides = array();
		foreach ($people as $person) {
			$role = (int) $person['role'] === self::ROLE_DEFENDER ? 'defenders' : 'attackers';
			$name = trim((string) $person['username']);
			if ($name === '') {
				$name = trim((string) ($person['current_name'] ?? ''));
			}
			$sides[$person['rid']][$role][(int) $person['uid']] = array(
				'id'	=> (int) $person['uid'],
				'name'	=> $name === '' ? '?' : $name,
			);
		}

		$rows = array();
		foreach ($fights as $fight) {
			$attackers = array_values($sides[$fight['rid']]['attackers'] ?? array());
			$defenders = array_values($sides[$fight['rid']]['defenders'] ?? array());
			$ids = array_merge(array_column($attackers, 'id'), array_column($defenders, 'id'));
			$kind = (int) ($fight['kind'] ?? self::KIND_PLAYERS);
			$rows[] = array(
				'rid'		=> $fight['rid'],
				'result'	=> in_array($fight['result'], array('a', 'r'), true) ? $fight['result'] : 'w',
				'time'		=> (int) $fight['time'],
				'age'		=> max(0, $now - (int) $fight['time']),
				'units'		=> number_format((float) $fight['units'], 0, '', ''),
				'moon'		=> (int) ($fight['moon'] ?? self::MOON_NONE),
				'attackers'	=> $attackers,
				'defenders'	=> $defenders,
				'lair'		=> $kind === self::KIND_LAIR,
				'expedition'=> $kind === self::KIND_EXPEDITION,
				'mine'		=> $viewerId > 0 && in_array($viewerId, $ids, true),
			);
		}
		return $rows;
	}

	/**
	 * Destroyed units in short form from $from on, with at most $decimals decimals, never rounded up:
	 * 64500 gives "64,5" K, 261102000 gives "261,1" M. Null below $from: the exact number is short enough.
	 */
	public static function compactUnits(string $digits, int $from, int $decimals): ?array
	{
		$digits = ltrim($digits, '0');
		$limit = (string) $from;
		if (strlen($digits) < strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) < 0)) {
			return null;
		}
		$group = intdiv(strlen($digits) - 1, 3);
		$whole = strlen($digits) - 3 * $group;
		$fraction = rtrim(substr($digits, $whole, $decimals), '0');
		return array(
			'value'	=> substr($digits, 0, $whole).($fraction === '' ? '' : ','.$fraction),
			'unit'	=> array('', 'K', 'M', 'B', 'T', 'Qa', 'Qi')[$group],
		);
	}

	/** "5 h", "3 j": how long ago, in whole hours under a day, then in whole days. */
	public static function age(int $seconds): array
	{
		$hours = intdiv($seconds, 3600);
		if ($hours < 24) {
			return array('value' => max(1, $hours), 'unit' => 'h');
		}
		return array('value' => intdiv($seconds, 86400), 'unit' => 'd');
	}
}
