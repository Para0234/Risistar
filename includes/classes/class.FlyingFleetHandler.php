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

class FlyingFleetHandler
{	
	protected $token;
	
	public static $missionObjPattern	= array(
		1	=> 'MissionCaseAttack',
		2	=> 'MissionCaseACS',
		3	=> 'MissionCaseTransport',
		4	=> 'MissionCaseStay',
		5	=> 'MissionCaseStayAlly',
		6	=> 'MissionCaseSpy',
		7	=> 'MissionCaseColonisation',
		8	=> 'MissionCaseRecycling',
		9	=> 'MissionCaseDestruction',
		10	=> 'MissionCaseMIP',
		11	=> 'MissionCaseFoundDM',
		15	=> 'MissionCaseExpedition',
	);

	/**
	 * True for engine tokens (md5 hex from getRandomString()).
	 * Admin / custom locks (e.g. ADM_LOCK) are not auto-releasable.
	 */
	public static function isAutoReleasableLock($lock)
	{
		return is_string($lock) && (bool) preg_match('/^[a-f0-9]{32}$/', $lock);
	}

	/**
	 * Release stuck MD5 processing locks older than $lockTimeout seconds.
	 * Non-hash locks are left untouched.
	 */
	public static function clearStaleLocks($lockTimeout = 300)
	{
		$db = Database::get();
		$staleThreshold = TIMESTAMP - (int) $lockTimeout;

		// Candidates: any non-null lock past the timeout (or orphan lockedAt).
		// isAutoReleasableLock() keeps ADM_LOCK / custom locks untouched.
		$sqlSelectStale = 'SELECT fleetID, `time`, lockedAt, `lock` FROM %%FLEETS_EVENT%%
		WHERE `lock` IS NOT NULL AND (lockedAt IS NULL OR lockedAt < :staleThreshold);';

		$staleEvents = $db->select($sqlSelectStale, array(
			':staleThreshold' => $staleThreshold
		));

		$staleEvents = array_filter($staleEvents, function ($event) {
			return self::isAutoReleasableLock($event['lock']);
		});

		foreach ($staleEvents as $event)
		{
			error_log(sprintf(
				"[FLEET ALERT] Auto-released stale lock for fleet #%d, event time %s, lockedAt %s (lock: %s)",
				$event['fleetID'],
				date('Y-m-d H:i:s', $event['time']),
				empty($event['lockedAt']) ? 'NULL' : date('Y-m-d H:i:s', $event['lockedAt']),
				$event['lock']
			));

			$db->update('UPDATE %%FLEETS_EVENT%% SET `lock` = NULL, lockedAt = NULL WHERE fleetID = :fleetId AND `lock` = :lock;', array(
				':fleetId'	=> $event['fleetID'],
				':lock'		=> $event['lock'],
			));
		}
	}

	/**
	 * clearStaleLocks() at most once per $interval seconds for the whole game instead of on every page.
	 * The time of the last run is the modification time of a marker file in cache/. When the
	 * marker cannot be read or written, the cleanup runs every time, as before.
	 *
	 * @return bool true when the cleanup ran
	 */
	public static function clearStaleLocksThrottled($interval = 60, $markerFile = NULL)
	{
		if ($markerFile === NULL) {
			$markerFile = (defined('CACHE_PATH') ? CACHE_PATH : 'cache/').'fleet-stale-locks.marker';
		}

		clearstatcache(true, $markerFile);
		$lastRun = @filemtime($markerFile);
		if ($lastRun !== false && $lastRun <= TIMESTAMP && $lastRun > TIMESTAMP - (int) $interval) {
			return false;
		}

		// Claim the slot first so the requests arriving in the same second skip it.
		@touch($markerFile, TIMESTAMP);
		static::clearStaleLocks();

		return true;
	}

	/**
	 * Run missions for fleets claimed under $token, always releasing the token.
	 * Uses late static binding so tests can subclass and override run().
	 */
	public static function processDueEvents($token)
	{
		$db = Database::get();
		$inRequest = $db->getTransactionDepth() > 0;

		try
		{
			$fleetObj = new static();
			$fleetObj->setToken($token);
			$fleetObj->run();
		}
		catch (\Throwable $e)
		{
			error_log(sprintf(
				"[FLEET ERROR] Fleet processing failed for token %s: %s in %s:%d",
				$token,
				$e->getMessage(),
				$e->getFile(),
				$e->getLine()
			));
			// The steps played so far are undone too: they stay due for the next run.
			if ($inRequest && Database::isDeadlock($e)) {
				$db->restartTransaction();
			}
		}
		finally
		{
			$db->update("UPDATE %%FLEETS_EVENT%% SET `lock` = NULL, lockedAt = NULL WHERE `lock` = :token;", array(
				':token' => $token
			));
		}
	}
		
	/** Fleets whose step failed in this request: not tried again before the next one. */
	private static $failedFleets = array();
	/**
	 * Seconds one request may spend on due fleets: a third of PHP's time limit, between 5 and 15 s (15 s without a
	 * limit). After a long time without any visit, the first page view would otherwise play every late fleet and
	 * fight at once, and a request killed by the time limit loses all of it: past the budget, the rest stays due
	 * for the next page view. The fleet being played always finishes.
	 */
	const TIME_BUDGET_MIN = 5.0;
	const TIME_BUDGET_MAX = 15.0;
	const TIME_BUDGET_SHARE = 1 / 3;
	private static $startedAt = null;

	public static function timeBudget($phpLimit)
	{
		$phpLimit	= (float) $phpLimit;
		if($phpLimit <= 0) {
			return self::TIME_BUDGET_MAX;
		}
		return max(self::TIME_BUDGET_MIN, min(self::TIME_BUDGET_MAX, $phpLimit * self::TIME_BUDGET_SHARE));
	}

	/** Starts the time budget of this request (includes/FleetHandler.php). Without it there is no limit. */
	public static function startClock()
	{
		self::$startedAt	= microtime(true);
	}

	/** True once this request has spent its time budget on fleets. */
	public static function outOfTime()
	{
		return self::$startedAt !== null
			&& microtime(true) - self::$startedAt > self::timeBudget(ini_get('max_execution_time'));
	}

	function setToken($token)
	{
		$this->token	= $token;
	}
	
	function run()
	{
		require_once 'includes/classes/class.MissionFunctions.php';
		require_once 'includes/classes/missions/Mission.interface.php';

		$db	= Database::get();

		// SaveFleet changes the event time in place. Re-read the earliest due row after each
		// step, including changes to other fleets (ACS, recalls and destroyed moons).
		$played = [];
		while (!self::outOfTime()) {
			$skip = self::$failedFleets ? ' AND fleetID NOT IN ('.implode(',', array_map('intval', array_keys(self::$failedFleets))).')' : '';
			$fleetRow = $db->selectSingle('SELECT f.* FROM %%FLEETS_EVENT%% e
				JOIN %%FLEETS%% f ON f.fleet_id = e.fleetID
				WHERE e.`lock` = :token AND e.`time` <= :now'.$skip.'
				ORDER BY e.`time`, e.fleetID LIMIT 1;', [':token' => $this->token, ':now' => TIMESTAMP]);
			if (!$fleetRow) {
				break;
			}
			$id = $fleetRow['fleet_id'];
			$step = $fleetRow['fleet_mess'];
			if (isset($played[$id][$step])) {
				// A step that made no progress must not block later events.
				self::$failedFleets[$id] = true;
				continue;
			}
			$played[$id][$step] = true;

			if(!isset(self::$missionObjPattern[$fleetRow['fleet_mission']])) {
				$sql = 'DELETE FROM %%FLEETS%% WHERE fleet_id = :fleetId;';

				$db->delete($sql, array(
					':fleetId'	=> $fleetRow['fleet_id']
			  	));

				continue;
			}
			
			$missionName	= self::$missionObjPattern[$fleetRow['fleet_mission']];

			$path	= 'includes/classes/missions/'.$missionName.'.class.php';
			require_once $path;
			/** @var $missionObj Mission */
			$missionObj	= new $missionName($fleetRow);
			
			// Send the fleet home if its target planet was deleted (attacks check this themselves), or if it reaches a
			// moon that is away (CorsairMoons), attacks included
			$checked	= in_array($fleetRow['fleet_mission'], array(3, 4, 5, 6, 9, 10));
			$toMoon		= $fleetRow['fleet_end_type'] == 3 && in_array($fleetRow['fleet_mission'], array(1, 2, 5));
			$sql		= 'SELECT id, moon_arrival FROM %%PLANETS%% WHERE id = :planetId AND universe = :universe;';
			if($fleetRow['fleet_mess'] == FLEET_OUTWARD && ($checked || $toMoon)
				&& (!($target = $db->selectSingle($sql, array(':planetId' => $fleetRow['fleet_end_id'], ':universe' => $fleetRow['fleet_universe']))) && $checked
					|| CorsairMoons::away($target ?: null, (int) $fleetRow['fleet_start_time']))) {
				// Missiles do not come back
				if($fleetRow['fleet_mission'] == 10) {
					$missionObj->KillFleet();
				} else {
					$missionObj->setState(FLEET_RETURN);
					$missionObj->SaveFleet();
				}
				continue;
			}
			
			// One fleet's step is all or nothing, and its failure does not stop the fleets after it: inside the
			// request's transaction the step runs under a savepoint, undone if it throws.
			$depth	= $db->getTransactionDepth();
			if($depth === 0) {
				$this->playStep($missionObj, $fleetRow['fleet_mess']);
				continue;
			}
			$db->beginTransaction();
			try
			{
				$this->playStep($missionObj, $fleetRow['fleet_mess']);
				$db->commit();
			}
			catch (\Throwable $e)
			{
				if (Database::isDeadlock($e)) {
					throw $e;
				}
				while($db->getTransactionDepth() > $depth) {
					$db->rollBack();
				}
				self::$failedFleets[$fleetRow['fleet_id']]	= true;
				error_log(sprintf(
					"[FLEET ERROR] Fleet %d (mission %d, step %d) failed and was left for the next run: %s in %s:%d",
					$fleetRow['fleet_id'],
					$fleetRow['fleet_mission'],
					$fleetRow['fleet_mess'],
					$e->getMessage(),
					$e->getFile(),
					$e->getLine()
				));
			}
		}
	}

	private function playStep($missionObj, $step)
	{
		switch($step)
		{
			case 0:
				$missionObj->TargetEvent();
			break;
			case 1:
				$missionObj->ReturnEvent();
			break;
			case 2:
				$missionObj->EndStayEvent();
			break;
		}
	}
}
