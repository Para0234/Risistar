<?php

/**
 * Season 20: what each finished expedition brought, for the Expéditions page. One row per trip in
 * %%EXPEDITION_LOG%%, one row per player and day in %%EXPEDITION_DAILY%% and per ship found in %%EXPEDITION_FOUND%%,
 * all written once, when the trip ends (never recomputed on page view) and kept all season. Amounts are kept per resource
 * (901 metal, 902 crystal, 903 deuterium) so the page can show them in metal equivalent or in points.
 * Fuel paid at launch is not counted, as in the report.
 */
class ExpeditionLog
{
	/** Metal equivalent: 1 crystal = 2 metal, 1 deuterium = 4 metal. */
	const METAL_EQUIVALENT = array(901 => 1, 902 => 2, 903 => 4);

	/**
	 * The trip's figures from the fleet and the hold before and after it. A fleet lost with all hands
	 * passes an empty fleet and an empty hold after.
	 *
	 * @param array<int, int|float> $fleetBefore ship => amount when the hold began
	 * @param array<int, int|float> $fleetAfter ship => amount when the trip ended
	 * @param array<int, int|float> $cargoBefore 901/902/903 => amount
	 * @param array<int, int|float> $cargoAfter 901/902/903 => amount
	 * @param array<int, int|float>|null $shipsLost ship => amount lost during the trip, null when not recorded
	 * @return array{sent: array<int, float>, net: array<int, float>, lost: array<int, float>, ships_found: int, ships_lost: int, found: array<int, int>}
	 */
	public static function tripFigures(array $fleetBefore, array $fleetAfter, array $cargoBefore, array $cargoAfter, array $pricelist, ?array $shipsLost = null)
	{
		$zero	= array(901 => 0, 902 => 0, 903 => 0);
		$sent	= $zero;
		$net	= $zero;
		$lost	= $zero;
		$found	= 0;
		$gone	= 0;
		$ships	= array();
		foreach (array_keys($fleetBefore + $fleetAfter) as $shipId)
		{
			if (!isset($pricelist[$shipId]['cost']))
			{
				continue;
			}
			$before	= (float) ($fleetBefore[$shipId] ?? 0);
			$change	= (float) ($fleetAfter[$shipId] ?? 0) - $before;
			// With the losses of the trip known (mines, fights), ships found are told apart from ships lost:
			// 10 lost then 8 found is 10 lost and 8 found, not 2 lost. Without them, only the difference is known.
			$goneHere	= $shipsLost === null ? max(0, -$change) : min($before, max(0, (float) ($shipsLost[$shipId] ?? 0)));
			$foundHere	= $shipsLost === null ? max(0, $change) : max(0, $change + $goneHere);
			$found	+= $foundHere;
			if ($foundHere > 0)
			{
				$ships[(int) $shipId]	= (int) $foundHere;
			}
			$gone	+= $goneHere;
			foreach ($zero as $resourceId => $unused)
			{
				$cost	= (float) ($pricelist[$shipId]['cost'][$resourceId] ?? 0);
				$sent[$resourceId]	+= $before * $cost;
				$net[$resourceId]	+= $change * $cost;
				$lost[$resourceId]	+= $goneHere * $cost;
			}
		}
		foreach ($zero as $resourceId => $unused)
		{
			$net[$resourceId]	+= (float) ($cargoAfter[$resourceId] ?? 0) - (float) ($cargoBefore[$resourceId] ?? 0);
		}
		return array('sent' => $sent, 'net' => $net, 'lost' => $lost, 'ships_found' => (int) $found, 'ships_lost' => (int) $gone,
			'found' => $ships);
	}

	/** The rate of METAL_EQUIVALENT in words: 4 Métal = 2 Cristal = 1 Deutérium. */
	public static function metalRate(array $names)
	{
		$top	= max(self::METAL_EQUIVALENT);
		$parts	= array();
		foreach (self::METAL_EQUIVALENT as $resourceId => $weight)
		{
			$parts[]	= ($top / $weight).' '.$names[$resourceId];
		}
		return implode(' = ', $parts);
	}

	public static function metalEquivalent(array $amounts)
	{
		$total	= 0;
		foreach (self::METAL_EQUIVALENT as $resourceId => $weight)
		{
			$total	+= $weight * (float) ($amounts[$resourceId] ?? 0);
		}
		return $total;
	}

	/** Ranking points: (metal + crystal + deuterium) / stat_settings. */
	public static function points(array $amounts, $statSettings)
	{
		return ((float) ($amounts[901] ?? 0) + (float) ($amounts[902] ?? 0) + (float) ($amounts[903] ?? 0)) / max(1, (int) $statSettings);
	}

	/** The calendar day of a time, as stored in %%EXPEDITION_DAILY%%.day (server time zone). */
	public static function day($time)
	{
		return (int) date('Ymd', (int) $time);
	}

	/**
	 * Store one finished trip: its row, and its share of the owner's day.
	 *
	 * @param array{owner: int, universe: int, fleet_id: int, ended_at: int, galaxy: int, system: int, hours: int,
	 *   hours_played: int, outcome: string, treasures_spotted: int, treasures_kept: int, report_id: int|null} $trip
	 * @param array $figures from tripFigures()
	 */
	public static function record(array $trip, array $figures)
	{
		$db		= Database::get();
		$params	= array(
			':owner'		=> (int) $trip['owner'],
			':universe'		=> (int) $trip['universe'],
			':shipsFound'	=> $figures['ships_found'],
			':shipsLost'	=> $figures['ships_lost'],
			':spotted'		=> (int) $trip['treasures_spotted'],
			':kept'			=> (int) $trip['treasures_kept'],
		);
		foreach (array('sent' => 's', 'net' => 'n', 'lost' => 'l') as $kind => $prefix)
		{
			foreach (array(901 => 'm', 902 => 'c', 903 => 'd') as $resourceId => $suffix)
			{
				$params[':'.$prefix.$suffix]	= (int) round($figures[$kind][$resourceId]);
			}
		}

		$db->insert('INSERT INTO %%EXPEDITION_LOG%% SET
			owner = :owner, universe = :universe, fleet_id = :fleetId, ended_at = :endedAt,
			galaxy = :galaxy, solar_system = :system, hours = :hours, hours_played = :played, outcome = :outcome,
			sent_metal = :sm, sent_crystal = :sc, sent_deuterium = :sd,
			net_metal = :nm, net_crystal = :nc, net_deuterium = :nd,
			lost_metal = :lm, lost_crystal = :lc, lost_deuterium = :ld,
			ships_found = :shipsFound, ships_lost = :shipsLost,
			treasures_spotted = :spotted, treasures_kept = :kept, report_id = :reportId;', $params + array(
			':fleetId'	=> (int) $trip['fleet_id'],
			':endedAt'	=> (int) $trip['ended_at'],
			':galaxy'	=> (int) $trip['galaxy'],
			':system'	=> (int) $trip['system'],
			':hours'	=> (int) $trip['hours'],
			':played'	=> (int) $trip['hours_played'],
			':outcome'	=> (string) $trip['outcome'],
			':reportId'	=> empty($trip['report_id']) ? null : (int) $trip['report_id'],
		));

		$db->insert('INSERT INTO %%EXPEDITION_DAILY%% SET
			owner = :owner, day = :day, universe = :universe, trips = 1,
			sent_metal = :sm, sent_crystal = :sc, sent_deuterium = :sd,
			net_metal = :nm, net_crystal = :nc, net_deuterium = :nd,
			lost_metal = :lm, lost_crystal = :lc, lost_deuterium = :ld,
			ships_found = :shipsFound, ships_lost = :shipsLost,
			treasures_spotted = :spotted, treasures_kept = :kept
		ON DUPLICATE KEY UPDATE trips = trips + 1,
			sent_metal = sent_metal + VALUES(sent_metal), sent_crystal = sent_crystal + VALUES(sent_crystal),
			sent_deuterium = sent_deuterium + VALUES(sent_deuterium),
			net_metal = net_metal + VALUES(net_metal), net_crystal = net_crystal + VALUES(net_crystal),
			net_deuterium = net_deuterium + VALUES(net_deuterium),
			lost_metal = lost_metal + VALUES(lost_metal), lost_crystal = lost_crystal + VALUES(lost_crystal),
			lost_deuterium = lost_deuterium + VALUES(lost_deuterium),
			ships_found = ships_found + VALUES(ships_found), ships_lost = ships_lost + VALUES(ships_lost),
			treasures_spotted = treasures_spotted + VALUES(treasures_spotted),
			treasures_kept = treasures_kept + VALUES(treasures_kept);', $params + array(
			':day'	=> self::day($trip['ended_at']),
		));

		$rows	= array();
		$found	= array(':owner' => (int) $trip['owner'], ':universe' => (int) $trip['universe'], ':day' => self::day($trip['ended_at']));
		foreach ($figures['found'] ?? array() as $shipId => $amount)
		{
			$rows[]	= '(:owner, :day, :universe, '.(int) $shipId.', '.(int) $amount.')';
		}
		if ($rows)
		{
			$db->insert('INSERT INTO %%EXPEDITION_FOUND%% (owner, day, universe, ship_id, amount) VALUES '.implode(', ', $rows).'
				ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount);', $found);
		}
	}

	/**
	 * Ships found from $fromDay (Ymd, included) in a universe, for one owner or all (0), most found first.
	 * $players leaves out admins and the Corsair.
	 *
	 * @return array<int, int> ship => amount
	 */
	public static function foundShips($universe, $fromDay = 0, $owner = 0, $players = false)
	{
		$params	= array(':universe' => (int) $universe, ':fromDay' => (int) $fromDay);
		if ($owner)
		{
			$params[':owner']	= (int) $owner;
		}
		$rows	= Database::get()->select('SELECT ship_id, SUM(amount) AS amount FROM %%EXPEDITION_FOUND%%
			WHERE universe = :universe AND day >= :fromDay'.($owner ? ' AND owner = :owner' : '')
			.($players ? ' AND owner NOT IN (SELECT u.id FROM %%USERS%% u WHERE '.PlayerUtil::staffOrCorsairSql().')' : '').'
			GROUP BY ship_id ORDER BY amount DESC, ship_id;', $params);
		return array_map('intval', array_column($rows, 'amount', 'ship_id'));
	}

	/** Join to the trip's report while the player still has it. */
	const REPORT_JOIN = '%%MESSAGES%% m ON m.message_id = l.report_id AND m.message_owner = l.owner AND m.message_deleted IS NULL';

	/**
	 * The owner's last trips, newest first, with the report's message when it is still kept. With
	 * $withReport, only the trips whose report the player still has.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function trips($owner, $limit = 20, $offset = 0, $withReport = false)
	{
		return Database::get()->select('SELECT l.*, m.message_id AS report_message, m.message_unread AS report_unread
			FROM %%EXPEDITION_LOG%% l '.($withReport ? 'JOIN ' : 'LEFT JOIN ').self::REPORT_JOIN.'
			WHERE l.owner = :owner ORDER BY l.ended_at DESC, l.id DESC LIMIT '.max(1, (int) $limit).' OFFSET '.max(0, (int) $offset).';', array(
			':owner'	=> (int) $owner,
		));
	}

	public static function tripCount($owner, $withReport = false)
	{
		return (int) Database::get()->selectSingle('SELECT COUNT(*) AS n FROM %%EXPEDITION_LOG%% l'
			.($withReport ? ' JOIN '.self::REPORT_JOIN : '').' WHERE l.owner = :owner;', array(
			':owner'	=> (int) $owner,
		), 'n');
	}

	/**
	 * The owner's days from $fromDay (Ymd, included), oldest first. 0 = every day kept.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function days($owner, $fromDay = 0)
	{
		return Database::get()->select('SELECT * FROM %%EXPEDITION_DAILY%% WHERE owner = :owner AND day >= :fromDay ORDER BY day;', array(
			':owner'	=> (int) $owner,
			':fromDay'	=> (int) $fromDay,
		));
	}

	/**
	 * Sum of day rows: trips, ships found and lost, treasures, and the sent/net/lost amounts per resource.
	 *
	 * @param array<int, array<string, mixed>> $days rows of days()
	 */
	public static function total(array $days)
	{
		$total	= array('trips' => 0, 'ships_found' => 0, 'ships_lost' => 0, 'treasures_spotted' => 0, 'treasures_kept' => 0,
			'sent' => array(901 => 0, 902 => 0, 903 => 0), 'net' => array(901 => 0, 902 => 0, 903 => 0), 'lost' => array(901 => 0, 902 => 0, 903 => 0));
		foreach ($days as $row)
		{
			foreach (array('trips', 'ships_found', 'ships_lost', 'treasures_spotted', 'treasures_kept') as $key)
			{
				$total[$key]	+= (int) $row[$key];
			}
			foreach (self::amounts($row) as $kind => $amounts)
			{
				foreach ($amounts as $resourceId => $amount)
				{
					$total[$kind][$resourceId]	+= $amount;
				}
			}
		}
		return $total;
	}

	/**
	 * The sent/net/lost amounts of a log or day row, per resource.
	 *
	 * @return array{sent: array<int, float>, net: array<int, float>, lost: array<int, float>}
	 */
	public static function amounts(array $row)
	{
		$amounts	= array();
		foreach (array('sent', 'net', 'lost') as $kind)
		{
			$amounts[$kind]	= array(
				901	=> (float) $row[$kind.'_metal'],
				902	=> (float) $row[$kind.'_crystal'],
				903	=> (float) $row[$kind.'_deuterium'],
			);
		}
		return $amounts;
	}
}
