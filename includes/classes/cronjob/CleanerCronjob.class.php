<?php

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

require_once 'includes/classes/cronjob/CronjobTask.interface.php';

/**
 * Nightly cleanup.
 *
 * Always: abandoned planets, the permanent e-mail of a player who changed it 7 days ago, messages
 * the players already deleted, cronjob log lines older than 30 days, expired sessions,
 * fleet events left without their fleet and alliances without any member.
 *
 * Set in the admin panel (Configuration de base), 0 = never: player accounts whose deletion was asked
 * (del_user_manually days later), accounts without a login for del_user_automatic days, and every message and
 * battle report older than del_oldstuff days (Hall of Fame fights keep their report), and expedition reports older
 * than expedition_report_days days except each player's EXPEDITION_REPORTS_KEPT newest. NPC accounts (lairs,
 * corsairs) and staff are never deleted.
 *
 * Each purge deletes at most BATCH_SIZE rows per statement, so every transaction stays short, and the purges stop
 * once TIME_BUDGET seconds are spent: what is left goes on the next run. At most ACCOUNT_BATCH accounts go per run.
 * The counts of the last run are kept in config.cleaner_last_run for the admin panel.
 */
class CleanerCronjob implements CronjobTask
{
	public const BATCH_SIZE = 2000;
	public const TIME_BUDGET = 20;
	public const CRONJOB_LOG_DAYS = 30;
	/** Deleting a player touches every table: a few per night is enough. */
	public const ACCOUNT_BATCH = 50;
	/** A player keeps at least this many expedition reports, however old. */
	public const EXPEDITION_REPORTS_KEPT = 10;
	/** The address typed in the settings becomes the permanent one 7 days later (setmail). */
	public const PERMANENT_EMAIL_SQL = 'UPDATE %%USERS%% SET `email_2` = `email`
		WHERE `setmail` != 0 AND `setmail` < :now AND `email_2` != `email`;';

	function run()
	{
		$db		= Database::get();
		$config	= Config::get(ROOT_UNI);
		$now	= TIMESTAMP;

		$sql	= 'DELETE FROM %%PLANETS%% WHERE `destruyed` != :time AND `destruyed` > 1000000;';
		$db->delete($sql, array(
			':time'	=> $now
		));

		// A new address becomes the permanent one (used to recover the password) after 7 days without change.
		$db->update(self::PERMANENT_EMAIL_SQL, array(':now' => $now));

		require_once 'includes/classes/CombatEngine.class.php';
		CombatEngine::purge($now);

		$report = array('accounts' => self::deleteAccounts(
			self::accountsToDelete($db, $now, (int) $config->del_user_manually, (int) $config->del_user_automatic)
		));

		$rules = self::purgeRules($now, (int) $config->message_delete_days, (int) $config->del_oldstuff,
			(int) ($config->expedition_report_days ?? 0));
		$combatDays = (int) ($config->hall_combat_days ?? 0);
		$expeditionDays = (int) ($config->hall_expedition_days ?? 0);
		if ($combatDays > 0 || $expeditionDays > 0) {
			require_once 'includes/classes/BattleHall.class.php';
			foreach (Universe::availableUniverses() as $universe) {
				$rules += BattleHall::expiryRules((int) $universe, $now, $combatDays, $expeditionDays, self::BATCH_SIZE);
			}
		}
		$report += self::runPurges(
			$rules,
			static function (string $sql, array $params) use ($db): int {
				$db->delete($sql, $params);
				return (int) $db->rowCount();
			},
			static function (): float {
				return microtime(true);
			}
		);
		foreach ($report as $name => $rows) {
			if ($rows > 0) {
				error_log(sprintf('[CleanerCronjob] %s: %d rows deleted', $name, $rows));
			}
		}

		$config->cleaner_last_run = json_encode(array('time' => $now) + array_filter($report));
		$config->save();

		ClearCache();
	}

	/**
	 * Accounts to delete this run, oldest id first: deletion asked $manualDays ago, or no login for $inactiveDays
	 * (players in vacation mode stay). 0 days turns a rule off. Only players: never staff, lairs or corsairs.
	 *
	 * @return int[]
	 */
	public static function accountsToDelete($db, int $now, int $manualDays, int $inactiveDays): array
	{
		$rules	= array();
		$params	= array(':player' => AUTH_USR, ':root' => ROOT_USER);
		if ($manualDays > 0) {
			$rules[]	= '(`db_deaktjava` != 0 AND `db_deaktjava` < :asked)';
			$params[':asked']	= $now - $manualDays * 86400;
		}
		if ($inactiveDays > 0) {
			$rules[]	= '(`onlinetime` < :lastLogin AND `urlaubs_modus` = 0)';
			$params[':lastLogin']	= $now - $inactiveDays * 86400;
		}
		if (empty($rules)) {
			return array();
		}

		$sql	= 'SELECT `id` FROM %%USERS%% WHERE `authlevel` = :player AND `is_corsair` = 0 AND `id` != :root
			AND ('.implode(' OR ', $rules).') ORDER BY `id` LIMIT '.self::ACCOUNT_BATCH.';';

		return array_map('intval', array_column($db->select($sql, $params), 'id'));
	}

	/** @param int[] $userIds */
	private static function deleteAccounts(array $userIds): int
	{
		$deleted = 0;
		foreach ($userIds as $userId) {
			try {
				if (PlayerUtil::deletePlayer($userId) !== false) {
					$deleted++;
				}
			} catch (\Throwable $e) {
				error_log('[CleanerCronjob] account '.$userId.' not deleted: '.$e->getMessage());
			}
		}
		return $deleted;
	}

	/**
	 * The purges, in the order they run. Each statement deletes at most BATCH_SIZE rows, oldest first.
	 *
	 * @return array<string, array{sql: string, params: array<string, int|string>}>
	 */
	public static function purgeRules(int $now, int $messageDeleteDays, int $oldStuffDays = 0, int $expeditionReportDays = 0): array
	{
		$limit = ' LIMIT '.self::BATCH_SIZE.';';
		// Counter at 0 and nobody left in it: the alliance cannot be reached any more.
		$emptyAlliances = 'SELECT a.`id` FROM %%ALLIANCE%% a WHERE a.`ally_members` = 0
			AND NOT EXISTS (SELECT 1 FROM %%USERS%% u WHERE u.`ally_id` = a.`id`)';

		$rules = array();
		if ($oldStuffDays > 0) {
			$cutoff = array(':cutoff' => $now - $oldStuffDays * 86400);
			$rules['old_messages'] = array(
				'sql'		=> 'DELETE FROM %%MESSAGES%% WHERE `message_time` < :cutoff'
					// Expedition reports have their own rule below, which keeps the newest ones.
					.($expeditionReportDays > 0 ? ' AND `message_type` != 15' : '')
					.' ORDER BY `message_time`, `message_id`'.$limit,
				'params'	=> $cutoff,
			);
			// The Hall of Fame keeps the report of each of its fights.
			$rules['old_battle_reports'] = array(
				'sql'		=> 'DELETE FROM %%RW%% WHERE `time` < :cutoff
					AND NOT EXISTS (SELECT 1 FROM %%TOPKB%% k WHERE k.`rid` = %%RW%%.`rid`)
					ORDER BY `time`, `rid`'.$limit,
				'params'	=> $cutoff,
			);
		}

		if ($expeditionReportDays > 0) {
			// Expedition reports (type 15): the Expéditions page keeps each trip's figures, the full text goes
			// after the delay, except the player's newest reports.
			$rules['expedition_reports'] = array(
				'sql'		=> 'DELETE FROM %%MESSAGES%% WHERE `message_type` = 15 AND `message_time` < :cutoff
					AND `message_id` IN (SELECT `id` FROM (SELECT m.`message_id` AS `id` FROM %%MESSAGES%% m
						WHERE m.`message_type` = 15 AND m.`message_time` < :cutoffOld
						AND (SELECT COUNT(*) FROM %%MESSAGES%% n WHERE n.`message_owner` = m.`message_owner`
							AND n.`message_type` = 15 AND n.`message_id` > m.`message_id`) >= '.self::EXPEDITION_REPORTS_KEPT.'
					) AS `old`)
					ORDER BY `message_id`'.$limit,
				'params'	=> array(
					':cutoff'		=> $now - $expeditionReportDays * 86400,
					':cutoffOld'	=> $now - $expeditionReportDays * 86400,
				),
			);
		}

		return $rules + array(
			// Only messages a player already deleted (message_delete_behavior = 1 keeps them for
			// message_delete_days). A message still in an inbox has message_deleted = NULL.
			'deleted_messages' => array(
				'sql'		=> 'DELETE FROM %%MESSAGES%% WHERE `message_deleted` IS NOT NULL AND `message_deleted` < :cutoff
					AND (message_sender = 0 OR message_type IN (15, 50) OR outbox_hidden = 1
						OR NOT EXISTS (SELECT 1 FROM %%USERS%% s WHERE s.id = message_sender))
					ORDER BY `message_deleted`, `message_id`'.$limit,
				'params'	=> array(':cutoff' => $now - max(1, $messageDeleteDays) * 86400),
			),
			// executionTime is written with Database::formatDate(), the same format as here.
			'cronjob_log' => array(
				'sql'		=> 'DELETE FROM %%CRONJOBS_LOG%% WHERE `executionTime` < :cutoff
					ORDER BY `executionTime`'.$limit,
				'params'	=> array(':cutoff' => date('Y-m-d H:i:s', $now - self::CRONJOB_LOG_DAYS * 86400)),
			),
			'sessions' => array(
				'sql'		=> 'DELETE FROM %%SESSION%% WHERE `lastonline` < :cutoff ORDER BY `userID`'.$limit,
				'params'	=> array(':cutoff' => $now - SESSION_LIFETIME),
			),
			'fleet_events' => array(
				'sql'		=> 'DELETE FROM %%FLEETS_EVENT%% WHERE NOT EXISTS (
					SELECT 1 FROM %%FLEETS%% WHERE %%FLEETS%%.`fleet_id` = %%FLEETS_EVENT%%.`fleetID`
				) ORDER BY `fleetID`'.$limit,
				'params'	=> array(),
			),
			'alliance_requests' => array(
				'sql'		=> 'DELETE FROM %%ALLIANCE_REQUEST%% WHERE `allianceID` IN ('.$emptyAlliances.')
					ORDER BY `applyID`'.$limit,
				'params'	=> array(),
			),
			'alliance_ranks' => array(
				'sql'		=> 'DELETE FROM %%ALLIANCE_RANK%% WHERE `allianceID` IN ('.$emptyAlliances.')
					ORDER BY `rankID`'.$limit,
				'params'	=> array(),
			),
			'alliance_diplomacy' => array(
				'sql'		=> 'DELETE FROM %%DIPLO%% WHERE `owner_1` IN ('.$emptyAlliances.')
					OR `owner_2` IN ('.$emptyAlliances.') ORDER BY `id`'.$limit,
				'params'	=> array(),
			),
			// Last, so an alliance only goes once its requests, ranks and pacts are gone.
			'empty_alliances' => array(
				'sql'		=> 'DELETE FROM %%ALLIANCE%% WHERE `ally_members` = 0
					AND NOT EXISTS (SELECT 1 FROM %%USERS%% u WHERE u.`ally_id` = %%ALLIANCE%%.`id`)
					ORDER BY `id`'.$limit,
				'params'	=> array(),
			),
		);
	}

	/**
	 * Run each rule batch after batch until a batch deletes fewer than BATCH_SIZE rows or the time budget is spent.
	 * A rule that fails is logged and skipped, so the rules after it still run.
	 *
	 * @param array<string, array{sql: string, params: array<string, int|string>}> $rules
	 * @param callable(string, array<string, int|string>): int $deleteBatch runs one statement, returns the rows deleted
	 * @param callable(): float $clock current time in seconds
	 * @return array<string, int> rows deleted per rule
	 */
	public static function runPurges(array $rules, callable $deleteBatch, callable $clock, float $budget = self::TIME_BUDGET): array
	{
		$deadline = $clock() + $budget;
		$deleted = array_fill_keys(array_keys($rules), 0);

		foreach ($rules as $name => $rule) {
			try {
				do {
					if ($clock() >= $deadline) {
						return $deleted;
					}
					$rows = (int) $deleteBatch($rule['sql'], $rule['params']);
					$deleted[$name] += $rows;
				} while ($rows >= self::BATCH_SIZE);
			} catch (\Throwable $e) {
				error_log('[CleanerCronjob] '.$name.' purge failed: '.$e->getMessage());
			}
		}

		return $deleted;
	}
}