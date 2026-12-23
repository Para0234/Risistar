<?php

require_once ROOT_PATH.'includes/classes/ExpeditionLog.class.php';

function ShowExpeditionStatsPage()
{
	global $USER, $LNG;

	if (!allowedTo('ShowExpeditionStatsPage')) {
		throw new Exception('Permission error!');
	}

	$db = Database::get();
	$universe = (int) Universe::getEmulated();
	$period = HTTP::_GP('period', 7);
	if (!in_array($period, [7, 30, 0], true)) {
		$period = 7;
	}
	$start = $period ? strtotime('today -'.($period - 1).' days', TIMESTAMP) : 0;
	$owner = max(0, HTTP::_GP('owner', 0));
	$points = HTTP::_GP('unit', '') === 'points';
	$settings = Config::get($universe)->stat_settings;
	$sort = HTTP::_GP('sort', 'trips');
	if (!in_array($sort, ['trips', 'net', 'ratio'], true)) {
		$sort = 'trips';
	}
	$asc = HTTP::_GP('dir', '') === 'asc';
	$pg = max(1, HTTP::_GP('pg', 1));
	$limit = 50;

	$daily = [':uni' => $universe, ':day' => $period ? ExpeditionLog::day($start) : 0];
	$log = [':uni' => $universe, ':start' => $start];
	// The universe summary leaves out admins and the Corsair; their rows stay in the list.
	$scope = ' AND owner NOT IN (SELECT u.id FROM %%USERS%% u WHERE '.PlayerUtil::staffOrCorsairSql().')';
	if ($owner) {
		$scope = ' AND owner = :owner';
		$daily[':owner'] = $log[':owner'] = $owner;
	}
	$counts = array_fill_keys(['goal', 'black_hole', 'incident', 'home', 'destroyed', 'breakdown', 'recalled'], 0);
	foreach ($db->select('SELECT outcome, COUNT(*) AS n FROM %%EXPEDITION_LOG%%
		WHERE universe = :uni AND ended_at >= :start'.$scope.' GROUP BY outcome', $log) as $row) {
		$counts[$row['outcome']] = (int) $row['n'];
	}

	// Keep numeric values until after sorting. A return on zero investment is undefined.
	$measure = static function (array $row) use ($points, $settings) {
		$values = isset($row['sent']) ? $row : ExpeditionLog::amounts($row);
		foreach (['sent', 'net', 'lost'] as $kind) {
			$amounts = $values[$kind];
			$row[$kind] = $points ? ExpeditionLog::points($amounts, $settings) : ExpeditionLog::metalEquivalent($amounts);
		}
		$row['ratio'] = $row['sent'] > 0 ? 100 * $row['net'] / $row['sent'] : null;
		return $row;
	};
	$players = $days = $trips = [];
	$name = '';
	$pages = 1;
	if ($owner) {
		$name = $db->selectSingle('SELECT username FROM %%USERS%% WHERE id = :owner AND universe = :uni',
			[':owner' => $owner, ':uni' => $universe], 'username');
		$rows = $db->select('SELECT * FROM %%EXPEDITION_DAILY%%
			WHERE universe = :uni AND day >= :day AND owner = :owner ORDER BY day DESC', $daily);
		foreach ($rows as $row) {
			$row['date'] = DateTime::createFromFormat('Ymd', $row['day'])->format('d/m/Y');
			$days[] = $measure($row);
		}
		foreach ($db->select('SELECT * FROM %%EXPEDITION_LOG%%
			WHERE universe = :uni AND owner = :owner AND ended_at >= :start
			ORDER BY ended_at DESC, id DESC LIMIT 50', $log) as $row) {
			$row['date'] = date('d/m/Y H:i', $row['ended_at']);
			$trips[] = $measure($row);
		}
	} else {
		// One row per owner, including removed accounts. Share these sums with the universe totals.
		$rows = $db->select('SELECT a.*, u.username, COALESCE('.PlayerUtil::staffOrCorsairSql().', 0) AS staff FROM (
			SELECT owner, SUM(trips) AS trips,
				SUM(sent_metal) AS sent_metal, SUM(sent_crystal) AS sent_crystal, SUM(sent_deuterium) AS sent_deuterium,
				SUM(net_metal) AS net_metal, SUM(net_crystal) AS net_crystal, SUM(net_deuterium) AS net_deuterium,
				SUM(lost_metal) AS lost_metal, SUM(lost_crystal) AS lost_crystal, SUM(lost_deuterium) AS lost_deuterium,
				SUM(ships_found) AS ships_found, SUM(ships_lost) AS ships_lost,
				SUM(treasures_kept) AS treasures_kept, SUM(treasures_spotted) AS treasures_spotted
			FROM %%EXPEDITION_DAILY%% WHERE universe = :uni AND day >= :day GROUP BY owner
		) a LEFT JOIN %%USERS%% u ON u.id = a.owner AND u.universe = :userUni', $daily + [':userUni' => $universe]);
		$players = array_map($measure, $rows);
		usort($players, static function ($a, $b) use ($sort, $asc) {
			if (($a[$sort] === null) !== ($b[$sort] === null)) {
				return $a[$sort] === null ? 1 : -1;
			}
			$order = $a[$sort] <=> $b[$sort];
			return ($asc ? $order : -$order) ?: $a['owner'] <=> $b['owner'];
		});
		$pages = max(1, (int) ceil(count($players) / $limit));
		$pg = min($pg, $pages);
		$players = array_slice($players, ($pg - 1) * $limit, $limit);
	}

	$total = ExpeditionLog::total($owner ? $rows : array_filter($rows, static function ($row) {
		return empty($row['staff']);
	}));
	$found = [];
	foreach (ExpeditionLog::foundShips($universe, $daily[':day'], $owner, !$owner) as $shipId => $amount) {
		$found[] = ['name' => $LNG['tech'][$shipId] ?? '#'.$shipId, 'amount' => pretty_number($amount)];
	}
	$url = static function ($changes) use ($period, $points, $owner, $sort, $asc, $pg) {
		return 'admin.php?'.http_build_query($changes + [
			'page' => 'expeditionStats', 'period' => $period, 'unit' => $points ? 'points' : 'metal',
			'owner' => $owner, 'sort' => $sort, 'dir' => $asc ? 'asc' : 'desc', 'pg' => $pg,
		]);
	};
	$links = [];
	$periods = [7, 30, 0];
	foreach ($periods as $n) {
		$links[$n] = $url(['period' => $n, 'pg' => 1]);
	}
	foreach (['metal', 'points'] as $unit) {
		$links[$unit] = $url(['unit' => $unit, 'pg' => 1]);
	}
	foreach (['trips', 'net', 'ratio'] as $key) {
		$links[$key] = $url(['sort' => $key, 'dir' => $sort === $key && !$asc ? 'asc' : 'desc', 'pg' => 1]);
	}
	$format = static function (array $row) use ($points, $LNG) {
		$row['sign'] = $row['net'] < 0 ? 'negative' : ($row['net'] > 0 ? 'positive' : '');
		$row['ratio'] = $row['ratio'] === null ? '—' : pretty_number($row['ratio'], 2).' %';
		$row['treasures'] = pretty_number($row['treasures_kept']).' / '.pretty_number($row['treasures_spotted']);
		foreach (['sent', 'net', 'lost'] as $key) {
			$row[$key] = pretty_number($row[$key], $points ? 3 : 0);
		}
		foreach (['trips', 'ships_found', 'ships_lost'] as $key) {
			if (isset($row[$key])) {
				$row[$key] = pretty_number($row[$key]);
			}
		}
		if (isset($row['outcome'])) {
			$row['result'] = $LNG['xps_'.$row['outcome']] ?? $row['outcome'];
		}
		return $row;
	};
	$sections = $owner ? ['days' => $days, 'recent' => $trips] : ['players' => $players];
	foreach ($sections as $section => $items) {
		$sections[$section] = array_map($format, $items);
	}
	$template = new template();
	$template->assign_vars(compact('periods', 'owner', 'name', 'period', 'points', 'counts', 'found',
		'links', 'pg', 'pages', 'sort', 'asc') + [
		'sections' => $sections,
		'metalRate' => ExpeditionLog::metalRate($LNG['tech']),
		'columns' => ['trips', 'sent', 'net', 'lost', 'ratio', 'ships_found', 'ships_lost', 'treasures'],
		'heading' => sprintf($LNG['expe_cfg_universe'], $universe),
		'total' => $format($measure($total)), 'listUrl' => $url(['owner' => null]),
		'prevUrl' => $url(['pg' => $pg - 1]), 'nextUrl' => $url(['pg' => $pg + 1]),
	]);
	$template->show('ExpeditionStatsPage.tpl');
}
