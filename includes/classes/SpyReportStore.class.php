<?php

class SpyReportStore
{
	/** Pseudo section of a payload: minutes since the planet's last activity, unless activity_mode is GALAXY. */
	public const ACTIVITY = 102;
	/** Pseudo section of a payload: the target's combat bonuses in %, by tech. Stored only with the research. */
	public const COMBAT_BONUS = 101;
	public const COMBAT_FACTORS = array(109 => 'Attack', 110 => 'Defensive', 111 => 'Shield');
	/** Pseudo section of a payload: the target's flight time bonus in % (below 0: shorter flights). Stored only with the research, when not 0. */
	public const FLY_TIME = 103;

	/** "−20 %" or "+10 %" of the target's flight time, '' when the report did not see one. */
	public static function flyTime(array $payload): string
	{
		$bonus = (float) ($payload[self::FLY_TIME][0] ?? 0);
		return $bonus ? ($bonus < 0 ? '−' : '+') . str_replace('.', ',', (string) (0 + round(abs($bonus), 2))) . ' %' : '';
	}

	/**
	 * Combat bonus in % of 109, 110 and 111, or null when the report did not see them.
	 *
	 * @param array<int, array<int, int|float>> $payload
	 * @return array<int, float>|null
	 */
	public static function combatBonus(array $payload): ?array
	{
		if (!isset($payload[self::COMBAT_BONUS])) {
			return null;
		}
		$bonus = array();
		foreach (array_keys(self::COMBAT_FACTORS) as $elementId) {
			$bonus[$elementId] = (float) ($payload[self::COMBAT_BONUS][$elementId] ?? 0);
		}
		return $bonus;
	}

	/** Minutes since the last activity (0 is not stored), or null when the report does not tell. */
	public static function activity(array $payload): ?int
	{
		return isset($payload[self::ACTIVITY]) ? (int) ($payload[self::ACTIVITY][0] ?? 0) : null;
	}

	/** Bonus a combat technology level is worth, in % (as combat adds the level and the bonus). */
	public static function levelBonus(int $elementId, $level): float
	{
		if (!defined('WEAPONS_TECH_INCREMENT_FACTOR')) {
			require_once __DIR__.'/../libs/ronch/constants/battle_constants.php';
		}
		$step = array(109 => WEAPONS_TECH_INCREMENT_FACTOR, 110 => ARMOUR_TECH_INCREMENT_FACTOR, 111 => SHIELDS_TECH_INCREMENT_FACTOR);
		return 100 * ($step[$elementId] ?? 0) * (float) $level;
	}

	/** "+30 %", "+2,5 %", or '' for no bonus. */
	public static function formatBonus(?float $bonus): string
	{
		return $bonus ? '+' . str_replace('.', ',', (string) (0 + round($bonus, 2))) . ' %' : '';
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function insert(array $data): int
	{
		$db = Database::get();
		$sql = 'INSERT INTO %%SPY_REPORTS%% SET
			message_id		= :messageId,
			owner_id		= :ownerId,
			universe		= :universe,
			report_time		= :reportTime,
			viewed			= :viewed,
			galaxy			= :galaxy,
			`system`		= :system,
			planet			= :planet,
			planet_type		= :planetType,
			planet_id		= :planetId,
			planet_name		= :planetName,
			target_user_id	= :targetUserId,
			target_username	= :targetUsername,
			target_chance	= :targetChance,
			spy_destroyed	= :spyDestroyed,
			payload			= :payload;';

		$db->insert($sql, array(
			':messageId'		=> $data['message_id'] ?? null,
			':ownerId'			=> (int) $data['owner_id'],
			':universe'			=> (int) $data['universe'],
			':reportTime'		=> (int) $data['report_time'],
			':viewed'			=> (int) ($data['viewed'] ?? 0),
			':galaxy'			=> (int) $data['galaxy'],
			':system'			=> (int) $data['system'],
			':planet'			=> (int) $data['planet'],
			':planetType'		=> (int) $data['planet_type'],
			':planetId'			=> $data['planet_id'] ?? null,
			':planetName'		=> (string) $data['planet_name'],
			':targetUserId'		=> $data['target_user_id'] ?? null,
			':targetUsername'	=> (string) ($data['target_username'] ?? ''),
			':targetChance'		=> (int) ($data['target_chance'] ?? 0),
			':spyDestroyed'		=> (int) ($data['spy_destroyed'] ?? 0),
			':payload'			=> self::encodePayload($data['payload'] ?? array()),
		));

		$reportId = (int) $db->lastInsertId();
		$keep = isset($data['keep']) ? self::normalizeKeep((int) $data['keep']) : self::keepSetting((int) $data['owner_id']);
		self::pruneBody(
			(int) $data['owner_id'],
			(int) $data['galaxy'],
			(int) $data['system'],
			(int) $data['planet'],
			(int) $data['planet_type'],
			$keep
		);
		return $reportId;
	}

	/** Reports kept per body, chosen in the settings. */
	public const KEEP_OPTIONS = array(10, 20, 30);
	public const KEEP_DEFAULT = 10;

	public static function normalizeKeep(int $keep): int
	{
		return in_array($keep, self::KEEP_OPTIONS, true) ? $keep : self::KEEP_DEFAULT;
	}

	public static function keepSetting(int $ownerId): int
	{
		$row = Database::get()->selectSingle('SELECT spy_reports_keep FROM %%USERS%% WHERE id = :ownerId;', array(
			':ownerId' => $ownerId,
		));
		return self::normalizeKeep(isset($row['spy_reports_keep']) ? (int) $row['spy_reports_keep'] : self::KEEP_DEFAULT);
	}

	/**
	 * Keeps the newest $keep reports of one body and deletes the older ones.
	 */
	public static function pruneBody(int $ownerId, int $galaxy, int $system, int $planet, int $planetType, int $keep): void
	{
		$rows = self::listHistory($ownerId, $galaxy, $system, $planet, $planetType);
		$drop = array();
		foreach (array_slice($rows, max(1, $keep)) as $row) {
			$drop[] = (int) $row['report_id'];
		}
		if ($drop) {
			self::deleteReports($ownerId, 'AND report_id IN (' . implode(',', $drop) . ')', array());
		}
	}

	/**
	 * Every report of a player, newest first, without its content (payload): the card view groups them by body
	 * and only reads the content of the newest report of each body (payloadsByIds()).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function listAllByOwner(int $ownerId): array
	{
		return Database::get()->select('SELECT report_id, message_id, owner_id, universe, report_time, viewed, galaxy,
				`system`, planet, planet_type, planet_id, planet_name, target_user_id, target_username, target_chance,
				spy_destroyed
			FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId
			ORDER BY report_time DESC, report_id DESC;', array(
			':ownerId' => $ownerId,
		));
	}

	/**
	 * The content of some reports of a player.
	 *
	 * @param list<int> $reportIds
	 * @return array<int, string> report id => payload
	 */
	public static function payloadsByIds(int $ownerId, array $reportIds): array
	{
		$payloads = array();
		foreach (array_chunk(array_values(array_unique(array_map('intval', $reportIds))), 500) as $ids) {
			$rows = Database::get()->select('SELECT report_id, payload FROM %%SPY_REPORTS%%
				WHERE owner_id = :ownerId AND report_id IN (' . implode(',', $ids) . ');', array(
				':ownerId' => $ownerId,
			));
			foreach ($rows as $row) {
				$payloads[(int) $row['report_id']] = (string) $row['payload'];
			}
		}
		return $payloads;
	}

	public static function deleteBody(int $ownerId, int $galaxy, int $system, int $planet, int $planetType): void
	{
		self::deleteReports($ownerId, 'AND galaxy = :galaxy AND `system` = :system AND planet = :planet AND planet_type = :planetType', array(
			':galaxy'		=> $galaxy,
			':system'		=> $system,
			':planet'		=> $planet,
			':planetType'	=> $planetType,
		));
	}

	/**
	 * Purge that keeps only the newest report of each body.
	 */
	public static function deleteAllButLatest(int $ownerId): void
	{
		$rows = Database::get()->select('SELECT report_id, galaxy, `system`, planet, planet_type FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId
			ORDER BY report_time DESC, report_id DESC;', array(
			':ownerId' => $ownerId,
		));
		$seen = array();
		$drop = array();
		foreach ($rows as $row) {
			$key = $row['galaxy'] . ':' . $row['system'] . ':' . $row['planet'] . ':' . $row['planet_type'];
			if (isset($seen[$key])) {
				$drop[] = (int) $row['report_id'];
				continue;
			}
			$seen[$key] = true;
		}
		foreach (array_chunk($drop, 500) as $chunk) {
			self::deleteReports($ownerId, 'AND report_id IN (' . implode(',', $chunk) . ')', array());
		}
	}

	/**
	 * Elements at 0 are left out of the fleet, defence, building and research sections: the spy report page and
	 * its simulator link read a missing element of a section as 0, and a section seen empty stays in the payload
	 * as an empty list. The resources section (900) keeps every value.
	 *
	 * @param array<int|string, array<int|string, int|float>> $payload
	 */
	public static function encodePayload(array $payload): string
	{
		$normalized = array();
		foreach ($payload as $classId => $elements) {
			if (!is_array($elements)) {
				continue;
			}
			$keepZeros = (int) $classId === 900;
			$row = array();
			foreach ($elements as $elementId => $amount) {
				$amount = is_numeric($amount) ? 0 + $amount : 0;
				if (!$keepZeros && $amount == 0) {
					continue;
				}
				$row[(string) (int) $elementId] = $amount;
			}
			$normalized[(string) (int) $classId] = $row;
		}
		$json = json_encode($normalized);
		return $json === false ? '{}' : $json;
	}

	/**
	 * @return array<int, array<int, int|float>>
	 */
	public static function decodePayload(string $json): array
	{
		$decoded = json_decode($json, true);
		if (!is_array($decoded)) {
			return array();
		}
		$payload = array();
		foreach ($decoded as $classId => $elements) {
			if (!is_array($elements)) {
				continue;
			}
			$row = array();
			foreach ($elements as $elementId => $amount) {
				$row[(int) $elementId] = is_numeric($amount) ? 0 + $amount : 0;
			}
			$payload[(int) $classId] = $row;
		}
		return $payload;
	}

	/**
	 * Metal value of a resource stock at the merchant rate 4:2:1
	 * (1 crystal = 2 metal, 1 deuterium = 4 metal). Energy is ignored.
	 *
	 * @param array<int|string, int|float> $resources
	 */
	public static function metalEquivalent(array $resources): float
	{
		require_once __DIR__.'/ExpeditionLog.class.php';
		return ExpeditionLog::metalEquivalent($resources);
	}

	public static function reportMetalEquivalent(string $payload): float
	{
		$decoded = self::decodePayload($payload);
		if (!isset($decoded[900]) || !is_array($decoded[900])) {
			return 0.0;
		}
		return self::metalEquivalent($decoded[900]);
	}

	public static function countUnviewed(int $ownerId): int
	{
		$sql = 'SELECT COUNT(*) as state FROM %%SPY_REPORTS%% WHERE owner_id = :ownerId AND viewed = 0;';
		return (int) Database::get()->selectSingle($sql, array(
			':ownerId' => $ownerId,
		), 'state');
	}

	/**
	 * Return total and unread spy-report counts for a player.
	 *
	 * @return array{total: int, unread: int}
	 */
	public static function countByOwner(int $ownerId): array
	{
		$sql = 'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN viewed = 0 THEN 1 ELSE 0 END), 0) AS unread
			FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId;';
		$row = Database::get()->selectSingle($sql, array(
			':ownerId' => $ownerId,
		));
		return array(
			'total' => isset($row['total']) ? (int) $row['total'] : 0,
			'unread' => isset($row['unread']) ? (int) $row['unread'] : 0,
		);
	}

	/**
	 * @return list<int>
	 */
	public static function unviewedIds(int $ownerId): array
	{
		$sql = 'SELECT report_id FROM %%SPY_REPORTS%% WHERE owner_id = :ownerId AND viewed = 0;';
		$rows = Database::get()->select($sql, array(
			':ownerId' => $ownerId,
		));
		$ids = array();
		foreach ($rows as $row) {
			$ids[] = (int) $row['report_id'];
		}
		return $ids;
	}

	public static function markAllViewed(int $ownerId): void
	{
		$sql = 'UPDATE %%SPY_REPORTS%% SET viewed = 1 WHERE owner_id = :ownerId AND viewed = 0;';
		Database::get()->update($sql, array(
			':ownerId' => $ownerId,
		));
	}

	public static function deleteById(int $ownerId, int $reportId): bool
	{
		self::deleteReports($ownerId, 'AND report_id = :reportId', array(
			':reportId' => $reportId,
		));
		return true;
	}

	public static function deleteByOwner(int $ownerId): void
	{
		self::deleteReports($ownerId, '', array());
	}

	public static function deleteOlderThan(int $ownerId, int $beforeTime): void
	{
		self::deleteReports($ownerId, 'AND report_time < :beforeTime', array(
			':beforeTime' => $beforeTime,
		));
	}

	public static function existsForMessage(int $messageId): bool
	{
		$sql = 'SELECT report_id FROM %%SPY_REPORTS%% WHERE message_id = :messageId;';
		$row = Database::get()->selectSingle($sql, array(
			':messageId' => $messageId,
		));
		return !empty($row);
	}

	/**
	 * @param array<int, int> $reportIds
	 * @return list<array<string, mixed>>
	 */
	public static function findByIds(int $ownerId, array $reportIds): array
	{
		$ids = array();
		foreach ($reportIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		if (!$ids) {
			return array();
		}
		$in = implode(',', $ids);
		$sql = 'SELECT * FROM %%SPY_REPORTS%% WHERE owner_id = :ownerId AND report_id IN (' . $in . ');';
		return Database::get()->select($sql, array(
			':ownerId' => $ownerId,
		));
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return list<array<string, mixed>>
	 */
	public static function listLatestByTarget(int $ownerId, array $filters = array()): array
	{
		$where = array('owner_id = :ownerId');
		$params = array(':ownerId' => $ownerId);

		if (!empty($filters['galaxy'])) {
			$where[] = 'galaxy = :galaxy';
			$params[':galaxy'] = (int) $filters['galaxy'];
		}
		if (!empty($filters['planet_type'])) {
			$where[] = 'planet_type = :planetType';
			$params[':planetType'] = (int) $filters['planet_type'];
		}
		if (!empty($filters['from'])) {
			$where[] = 'report_time >= :fromTime';
			$params[':fromTime'] = (int) $filters['from'];
		}
		if (!empty($filters['to'])) {
			$where[] = 'report_time <= :toTime';
			$params[':toTime'] = (int) $filters['to'];
		}
		if (!empty($filters['player'])) {
			$where[] = 'target_username LIKE :player';
			$params[':player'] = '%' . $filters['player'] . '%';
		}

		$whereSql = implode(' AND ', $where);
		$orderSql = self::orderSql(isset($filters['sort']) ? (string) $filters['sort'] : 'time', isset($filters['order']) ? (string) $filters['order'] : 'desc');

		$sql = 'SELECT r.* FROM %%SPY_REPORTS%% r
			INNER JOIN (
				SELECT sr.galaxy, sr.system, sr.planet, sr.planet_type, MAX(sr.report_id) AS report_id
				FROM %%SPY_REPORTS%% sr
				INNER JOIN (
					SELECT galaxy, `system`, planet, planet_type, MAX(report_time) AS report_time
					FROM %%SPY_REPORTS%%
					WHERE ' . $whereSql . '
					GROUP BY galaxy, `system`, planet, planet_type
				) latest ON latest.galaxy = sr.galaxy
					AND latest.system = sr.system
					AND latest.planet = sr.planet
					AND latest.planet_type = sr.planet_type
					AND latest.report_time = sr.report_time
				WHERE sr.owner_id = ' . (int) $ownerId . '
				GROUP BY sr.galaxy, sr.system, sr.planet, sr.planet_type
			) pick ON pick.report_id = r.report_id
			ORDER BY ' . $orderSql . ';';

		return Database::get()->select($sql, $params);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public static function listHistory(int $ownerId, int $galaxy, int $system, int $planet, int $planetType): array
	{
		$sql = 'SELECT report_id, report_time FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId AND galaxy = :galaxy AND `system` = :system AND planet = :planet AND planet_type = :planetType
			ORDER BY report_time DESC, report_id DESC;';
		return Database::get()->select($sql, array(
			':ownerId'		=> $ownerId,
			':galaxy'		=> $galaxy,
			':system'		=> $system,
			':planet'		=> $planet,
			':planetType'	=> $planetType,
		));
	}

	/**
	 * Every report of one body, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function listBodyReports(int $ownerId, int $galaxy, int $system, int $planet, int $planetType): array
	{
		$sql = 'SELECT * FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId AND galaxy = :galaxy AND `system` = :system AND planet = :planet AND planet_type = :planetType
			ORDER BY report_time DESC, report_id DESC;';
		return Database::get()->select($sql, array(
			':ownerId'		=> $ownerId,
			':galaxy'		=> $galaxy,
			':system'		=> $system,
			':planet'		=> $planet,
			':planetType'	=> $planetType,
		));
	}

	/**
	 * @param array<int, int> $amounts
	 * @param array<int, int> $classIds
	 * @return array<int, array<int, int|float>>
	 */
	public static function groupAmountsByClass(array $amounts, array $classIds, array $reslist): array
	{
		$map = self::classElementMap($reslist);
		$payload = array();
		foreach ($classIds as $classId) {
			$classId = (int) $classId;
			$payload[$classId] = array();
			if (!isset($map[$classId])) {
				continue;
			}
			foreach ($map[$classId] as $elementId) {
				if (array_key_exists($elementId, $amounts)) {
					$payload[$classId][$elementId] = $amounts[$elementId];
				}
			}
		}
		if ($classIds) {
			return $payload;
		}
		foreach ($map as $classId => $elementIds) {
			$section = array();
			foreach ($elementIds as $elementId) {
				if (array_key_exists($elementId, $amounts)) {
					$section[$elementId] = $amounts[$elementId];
				}
			}
			if ($section) {
				$payload[$classId] = $section;
			}
		}
		return $payload;
	}

	/**
	 * @return array<int, list<int>>
	 */
	public static function classElementMap(array $reslist): array
	{
		$defense = isset($reslist['defense']) ? $reslist['defense'] : array();
		$missile = isset($reslist['missile']) ? $reslist['missile'] : array();
		return array(
			900	=> array_merge(
				isset($reslist['resstype'][1]) ? $reslist['resstype'][1] : array(),
				isset($reslist['resstype'][2]) ? $reslist['resstype'][2] : array()
			),
			200	=> isset($reslist['fleet']) ? $reslist['fleet'] : array(),
			400	=> array_merge($defense, $missile),
			0	=> isset($reslist['build']) ? $reslist['build'] : array(),
			100	=> isset($reslist['tech']) ? $reslist['tech'] : array(),
		);
	}

	private static function orderSql(string $sort, string $order): string
	{
		$direction = strtolower($order) === 'asc' ? 'ASC' : 'DESC';
		switch ($sort) {
			case 'coords':
				return 'r.galaxy ' . $direction . ', r.system ' . $direction . ', r.planet ' . $direction . ', r.planet_type ' . $direction;
			default:
				return 'r.report_time ' . $direction . ', r.report_id ' . $direction;
		}
	}

	/**
	 * @param array<string, int> $extraParams
	 */
	private static function deleteReports(int $ownerId, string $extraWhere, array $extraParams): void
	{
		self::markLinkedMessagesDeleted($ownerId, $extraWhere, $extraParams);
		$sql = 'DELETE FROM %%SPY_REPORTS%% WHERE owner_id = :ownerId ' . $extraWhere . ';';
		Database::get()->delete($sql, array_merge($extraParams, array(
			':ownerId' => $ownerId,
		)));
	}

	/**
	 * Mark the linked inbox message deleted too, so a deleted report leaves no message behind.
	 *
	 * @param array<string, int> $extraParams
	 */
	private static function markLinkedMessagesDeleted(int $ownerId, string $extraWhere, array $extraParams): void
	{
		$sql = 'SELECT message_id FROM %%SPY_REPORTS%%
			WHERE owner_id = :ownerId AND message_id IS NOT NULL ' . $extraWhere . ';';
		$rows = Database::get()->select($sql, array_merge($extraParams, array(
			':ownerId' => $ownerId,
		)));
		$ids = array();
		foreach ($rows as $row) {
			$id = (int) $row['message_id'];
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		if (!$ids) {
			return;
		}

		Database::get()->update(
			'UPDATE %%MESSAGES%% SET message_deleted = :deletedAt
			WHERE message_owner = :ownerId AND message_id IN (' . implode(',', $ids) . ');',
			array(
				':deletedAt'	=> defined('TIMESTAMP') ? TIMESTAMP : time(),
				':ownerId'		=> $ownerId,
			)
		);
	}
}
