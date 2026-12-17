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

class Cronjob
{
	function __construct()
	{
		
	}

	/** Seconds after which a cronjob lock counts as left behind by a run that died. */
	const LOCK_TIMEOUT = 900;

	static function execute($cronjobID)
	{
		$cronjobID	= (int) $cronjobID;
		$lockToken	= md5(uniqid(TIMESTAMP.'_'.$cronjobID, true));

		$db	= Database::get();

		// cronjob.php is reachable by every logged in player, so the schedule is
		// what decides whether a job may run, not the caller. Claiming the lock
		// and checking that the job is due must be the same statement: with a
		// SELECT followed by an UPDATE two parallel requests both pass the check
		// and the job runs twice.
		$sql = 'UPDATE %%CRONJOBS%% SET `lock` = :lock, lockedAt = :lockedAt
		WHERE cronjobID = :cronjobId AND isActive = :isActive
		AND `lock` IS NULL AND nextTime < :time;';

		$db->update($sql, array(
			':lock'			=> $lockToken,
			':lockedAt'		=> TIMESTAMP,
			':cronjobId'	=> $cronjobID,
			':isActive'		=> 1,
			':time'			=> TIMESTAMP
		));

		// Unknown, disabled, already running or not due yet.
		if($db->rowCount() != 1)
		{
			return false;
		}

		$sql = 'SELECT class FROM %%CRONJOBS%% WHERE cronjobID = :cronjobId;';

		$cronjobClassName	= $db->selectSingle($sql, array(
			':cronjobId'	=> $cronjobID
		), 'class');

		try
		{
			if(!preg_match('/^[A-Za-z0-9_]+$/', $cronjobClassName))
			{
				throw new Exception(sprintf("Invalid cronjob class name %s!", $cronjobClassName));
			}

			$cronjobPath	= 'includes/classes/cronjob/'.$cronjobClassName.'.class.php';

			// Deliberately not require_once on a missing file: a fatal error would
			// skip the release below and leave the job locked for good.
			if(!file_exists($cronjobPath))
			{
				throw new Exception(sprintf("Cronjob class file %s not found!", $cronjobPath));
			}

			require_once($cronjobPath);

			/** @var $cronjobObj CronjobTask */
			$cronjobObj		= new $cronjobClassName;
			$cronjobObj->run();

			$sql = 'INSERT INTO %%CRONJOBS_LOG%% SET `cronjobId` = :cronjobId,
			`executionTime` = :executionTime, `lockToken` = :lockToken';

			$db->insert($sql, array(
				':cronjobId'		=> $cronjobID,
				':executionTime'	=> Database::formatDate(TIMESTAMP),
				':lockToken'		=> $lockToken
			));
		}
		catch (\Throwable $e)
		{
			error_log(sprintf(
				"[CRONJOB ERROR] Cronjob #%d (%s) failed: %s in %s:%d",
				$cronjobID,
				isset($cronjobClassName) ? $cronjobClassName : 'Unknown',
				$e->getMessage(),
				$e->getFile(),
				$e->getLine()
			));
		}
		finally
		{
			// Move to the next slot and release even when run() threw, otherwise the
			// job stays locked forever and every page load retries the same failure.
			self::reCalculateCronjobs($cronjobID);

			$sql = 'UPDATE %%CRONJOBS%% SET `lock` = NULL, lockedAt = NULL
			WHERE cronjobID = :cronjobId AND `lock` = :lock;';

			$db->update($sql, array(
				':cronjobId'	=> $cronjobID,
				':lock'			=> $lockToken
			));
		}

		return true;
	}
	
	static function getDueJobs()
	{
		// Read only: this runs on every game page. A stale lock (see clearStaleLocks) still
		// counts as free so the page asks for the job and cronjob.php releases the lock.
		$sql			= 'SELECT cronjobID
		FROM %%CRONJOBS%%
		WHERE isActive = :isActive AND nextTime < :time
		AND (`lock` IS NULL OR lockedAt IS NULL OR lockedAt < :staleThreshold);';

		$cronjobResult	= Database::get()->select($sql, array(
			':isActive'			=> 1,
			':time'				=> TIMESTAMP,
			':staleThreshold'	=> TIMESTAMP - self::LOCK_TIMEOUT
 		));

		$cronjobList	= array();

		foreach($cronjobResult as $cronjobRow)
		{
			$cronjobList[]	= $cronjobRow['cronjobID'];
		}
		
		return $cronjobList;
	}

	static function clearStaleLocks($lockTimeout = self::LOCK_TIMEOUT)
	{
		$db = Database::get();
		$staleThreshold = TIMESTAMP - (int) $lockTimeout;

		// Stale if held longer than $lockTimeout since lockedAt.
		// lockedAt NULL = pre-migration / incomplete lock → clear too.
		$sqlSelectStaleJobs = 'SELECT cronjobID, name, nextTime, lockedAt, `lock` FROM %%CRONJOBS%%
		WHERE `lock` IS NOT NULL AND (lockedAt IS NULL OR lockedAt < :staleThreshold);';

		$staleJobs = $db->select($sqlSelectStaleJobs, array(
			':staleThreshold' => $staleThreshold
		));

		foreach ($staleJobs as $job)
		{
			error_log(sprintf(
				"[CRONJOB ALERT] Auto-released stale lock for cronjob #%d (%s), scheduled at %s, lockedAt %s (lock: %s)",
				$job['cronjobID'],
				$job['name'],
				date('Y-m-d H:i:s', $job['nextTime']),
				empty($job['lockedAt']) ? 'NULL' : date('Y-m-d H:i:s', $job['lockedAt']),
				$job['lock']
			));
		}

		$sqlClearStaleJobs = 'UPDATE %%CRONJOBS%% SET `lock` = NULL, lockedAt = NULL
		WHERE `lock` IS NOT NULL AND (lockedAt IS NULL OR lockedAt < :staleThreshold);';

		$db->update($sqlClearStaleJobs, array(
			':staleThreshold' => $staleThreshold
		));
	}

	/**
	 * @deprecated Use getDueJobs() instead.
	 */
	static function getNeedTodoExecutedJobs()
	{
		return self::getDueJobs();
	}

	static function getLastExecutionTime($cronjobName)
	{
		require_once 'includes/libs/tdcron/class.tdcron.php';
		require_once 'includes/libs/tdcron/class.tdcron.entry.php';

		$sql		= 'SELECT MAX(executionTime) as executionTime FROM %%CRONJOBS_LOG%% INNER JOIN %%CRONJOBS%% USING(cronjobId) WHERE name = :cronjobName;';
		$lastTime	= Database::get()->selectSingle($sql, array(
			':cronjobName' => $cronjobName
		), 'executionTime');

		if(empty($lastTime))
		{
			return false;
		}

		return strtotime($lastTime);
	}
	
	/**
	 * Sets the next run of one job (after it ran or after its schedule was edited) or of every job (install,
	 * upgrade, game timezone change). Every job: a job already due keeps its time, so it still runs at the next
	 * page load instead of being pushed to its next slot (an upgrade at 23:01 would skip the 23:00 round).
	 */
	static function reCalculateCronjobs($cronjobID = NULL)
	{
		require_once 'includes/libs/tdcron/class.tdcron.php';
		require_once 'includes/libs/tdcron/class.tdcron.entry.php';

		$db	= Database::get();

		if(!empty($cronjobID))
		{
			$sql			= 'SELECT cronjobID, min, hours, dom, month, dow FROM %%CRONJOBS%% WHERE cronjobID = :cronjobId;';
			$cronjobResult	= $db->select($sql, array(
				':cronjobId' => $cronjobID
			));
		}
		else
		{
			$sql			= 'SELECT cronjobID, min, hours, dom, month, dow FROM %%CRONJOBS%% WHERE nextTime > :time;';
			$cronjobResult	= $db->select($sql, array(
				':time' => TIMESTAMP
			));
		}

		$sql = 'UPDATE %%CRONJOBS%% SET nextTime = :nextTime WHERE cronjobID = :cronjobId;';

		// Cron hours are game hours. The installer and the upgrade clear the cache before common.php sets the
		// game's timezone, so read it here: otherwise every job moves to the server clock until it runs again.
		$serverTimezone	= date_default_timezone_get();
		$gameTimezone	= Config::get()->timezone;
		if (in_array($gameTimezone, timezone_identifiers_list(), true))
		{
			date_default_timezone_set($gameTimezone);
		}

		try
		{
			foreach($cronjobResult as $cronjobRow)
			{
				$cronTabString	= implode(' ', array($cronjobRow['min'], $cronjobRow['hours'], $cronjobRow['dom'], $cronjobRow['month'], $cronjobRow['dow']));
				$nextTime		= tdCron::getNextOccurrence($cronTabString, TIMESTAMP + 60);

				$db->update($sql, array(
					':nextTime'		=> $nextTime,
					':cronjobId'	=> $cronjobRow['cronjobID'],
				));
			}
		}
		finally
		{
			date_default_timezone_set($serverTimezone);
		}
	}
}