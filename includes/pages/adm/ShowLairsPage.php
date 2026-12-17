<?php

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

function lairsVisibleShips(array $view): array
{
	global $reslist, $requeriments, $resource;

	// Ships already garrisoned in a doctrine always stay listed, so nothing in place is ever hidden.
	$garrisoned = array();
	foreach ($view['doctrines'] ?? array() as $doc) {
		foreach ($doc['garrison'] ?? array() as $shipId => $qty) {
			if ((int) $qty > 0) {
				$garrisoned[(int) $shipId] = true;
			}
		}
	}

	// Solar Satellite (212) and the five orbital stations (227-231) cannot fly: never offered as garrison.
	// Ships no lair holds (Lairs::NPC_ONLY_SHIPS) are never offered at all.
	$orbitalUnits = array_flip(array(212, 227, 228, 229, 230, 231));
	$fleet = array();
	foreach ($reslist['fleet'] as $id) {
		if (isset(Lairs::NPC_ONLY_SHIPS[(int) $id])) {
			continue;
		}
		if (!isset($orbitalUnits[(int) $id]) || isset($garrisoned[(int) $id])) {
			$fleet[] = $id;
		}
	}
	if (!file_exists(ROOT_PATH.'includes/pages/game/ShowTechtreePage.class.php')) {
		return $fleet;
	}
	if (!class_exists('AbstractGamePage', false)) {
		require_once ROOT_PATH.'includes/pages/game/AbstractGamePage.class.php';
	}
	require_once ROOT_PATH.'includes/pages/game/ShowTechtreePage.class.php';
	if (!method_exists('ShowTechtreePage', 'filterElements')) {
		return $fleet;
	}

	$hiddenClasses = method_exists('ShowTechtreePage', 'loadHiddenShipClasses')
		? ShowTechtreePage::loadHiddenShipClasses()
		: array('containers' => array(), 'carried' => array());
	$visibleSet = array_flip(ShowTechtreePage::filterElements(
		$fleet,
		is_array($requeriments ?? null) ? $requeriments : array(),
		array(),
		is_array($resource ?? null) ? $resource : array(),
		$hiddenClasses['containers'],
		$hiddenClasses['carried']
	));

	$visibleSet += $garrisoned;

	$filtered = array();
	foreach ($fleet as $id) {
		if (isset($visibleSet[(int) $id])) {
			$filtered[] = (int) $id;
		}
	}
	return $filtered;
}

function ShowLairsPage()
{
	$universe	= (int) Universe::getEmulated();
	$message	= '';
	$error		= false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (HTTP::_GP('sid', '') !== session_id()) {
			throw new Exception("Permission error!");
		}
		$before = lairsLogState($universe);
		[$message, $error] = lairsHandlePost($universe);
		Log::settings($before, lairsLogState($universe));
	}

	$view = lairsView($universe);
	$template = new template();
	$template->assign_vars($view + array(
		'sid'		=> session_id(),
		'enabled'	=> Corsairs::enabled($universe),
		'message'	=> $message,
		'error'		=> $error,
		'ships'		=> lairsVisibleShips($view),
		'positions'	=> Lairs::POSITIONS,
	));
	$template->show('LairsPage.tpl');
}

// What the lair actions change, for the staff log.
function lairsLogState($universe): array
{
	$db = Database::get();
	$state = $db->selectSingle('SELECT name, scaling, value, curve, leaning, renewal_hour, daily_attacks, lair_attacks, size_min, size_max, depot_min,
		depot_max, mix_spread, move_every, move_radius FROM %%LAIR_TEMPLATES%%
		WHERE universe = :universe;', [':universe' => $universe]) ?: array();
	foreach ($db->select('SELECT d.slot, d.name, d.min_day, d.force_factor, d.weight, d.garrison FROM %%LAIR_DOCTRINES%% d
		INNER JOIN %%LAIR_TEMPLATES%% t ON t.tier = d.tier WHERE t.universe = :universe;', [':universe' => $universe]) as $doctrine) {
		$state['doctrine_'.$doctrine['slot']] = implode(' / ', [$doctrine['name'], $doctrine['min_day'], $doctrine['force_factor'], $doctrine['weight'], $doctrine['garrison']]);
	}
	$state['lairs'] = implode(' ', array_map(fn ($lair) => $lair['galaxy'].':'.$lair['system'].':'.$lair['planet'],
		$db->select('SELECT galaxy, `system`, planet FROM %%PLANETS%% WHERE universe = :universe AND lair_tier != 0
		AND planet_type = \'1\' ORDER BY galaxy, `system`, planet;', [':universe' => $universe])));
	$config = Config::get($universe);
	$state['lair_start'] = $config->lair_start;
	return $state;
}

// Raid value, depot, force, garrison target and combat bonus of a season day.
function lairsStrengthRow(array $template, int $day, string $label)
{
	$strength = Lairs::strength($template, $day);
	return array(
		'label'		=> $label,
		'day'		=> $day,
		'value'		=> $strength['value'],
		'depot'		=> round(Lairs::DEPOT_FACTOR * $strength['value']),
		'force'		=> $strength['force'],
		'target'	=> $strength['force'] === null ? null : round($strength['value'] * $strength['force']),
		'bonus'		=> $strength['force'] === null ? null : $strength['bonus'],
	);
}

function lairsView($universe)
{
	global $LNG;

	$template	= Lairs::settings($universe);
	$start		= Lairs::start($universe);
	$hour		= $template ? Lairs::renewalHour($template) : Lairs::RENEWAL_HOUR;
	$today		= Lairs::seasonDay(TIMESTAMP, $start, $hour);
	$view		= array(
		'template'		=> $template !== null,
		'start'			=> date('Y-m-d', $start),
		'startPinned'	=> Config::get($universe)->lair_start > 0,
		'today'			=> $today,
		'renewalHour'	=> $hour,
		'todayInfo'		=> sprintf($LNG['lairs_today'], $today, date('d/m H:i', Lairs::nextRenewal(TIMESTAMP, $hour))),
		'nameLength'	=> Lairs::NAME_LENGTH,
		'maxMilestones'	=> Lairs::MAX_MILESTONES,
		'doctrines'		=> array(),
		'lairs'			=> array(),
	);
	if (!$template) {
		return $view;
	}

	$owner = Database::get()->selectSingle('SELECT username FROM %%USERS%% WHERE id = :id AND universe = :universe;',
		array(':id' => $template['owner_id'], ':universe' => $universe), 'username');

	$milestones = array();
	foreach (Lairs::curve((string) $template['curve']) as list($day, $value, $force, $bonus)) {
		$milestones[] = array('day' => $day, 'value' => $value, 'force' => $force, 'bonus' => $bonus);
	}

	$projection = array(lairsStrengthRow($template, $today, sprintf($LNG['lairs_preview_today'], $today)));
	foreach (Lairs::PROJECTION_DAYS as $day) {
		$projection[] = lairsStrengthRow($template, $day, sprintf($LNG['lairs_preview_day'], $day));
	}

	$strength	= Lairs::strength($template, $today);
	// Cargo and the most a raid takes are shown for the lair with the smallest cargo (crystal positions).
	$depot		= Lairs::depot(array('value' => $strength['value']) + $template, 1);
	$cargo		= Lairs::cargo($depot);
	$noDebris	= Lairs::noDebris();
	$debrisRate	= Config::get($universe)->Fleet_Cdr / 100;
	$doctrines	= array();
	foreach (Lairs::doctrines($template['tier']) as $doctrine) {
		$ships = Lairs::scaledGarrison($doctrine, $strength);
		$doctrines[] = array(
			'name'		=> $doctrine['name'],
			'min_day'	=> (int) $doctrine['min_day'],
			'force'		=> Lairs::doctrineForce($doctrine),
			'weight'	=> (int) $doctrine['weight'],
			'garrison'	=> Lairs::garrison($doctrine),
			'today'		=> $ships,
			'cost'		=> Lairs::shipCost($ships),
			'maxRaid'	=> Lairs::maxRaid(Lairs::withCargo($ships, $depot), (float) $strength['value'], $debrisRate, $noDebris),
			'active'	=> (int) $doctrine['min_day'] <= $today,
		);
	}
	while (count($doctrines) < Lairs::MAX_DOCTRINES) {
		$doctrines[] = array('name' => '', 'min_day' => 1, 'force' => 1, 'weight' => 10, 'garrison' => array(), 'today' => array(), 'cost' => 0,
			'maxRaid' => 0, 'active' => false);
	}

	$lairs = array();
	foreach (Lairs::lairs($universe) as $lair) {
		$state = Lairs::state($lair, TIMESTAMP);
		$lairs[] = array(
			'id'		=> $lair['id'],
			'coords'	=> sprintf('%d:%d:%d', $lair['galaxy'], $lair['system'], $lair['planet']),
			'leaning'	=> $LNG['tech'][Lairs::leaning((int) $lair['planet'])],
			'doctrine'	=> $state && $state['doctrine'] ? $state['doctrine']['name'] : '-',
			'size'		=> $state ? $state['size'] : 1.0,
			'stock'		=> $state ? $state['stock'] : 1.0,
			'busy'		=> (bool) $lair['busy'],
		);
	}

	return array(
		'name'			=> $template['name'],
		'owner'			=> $owner ?: '',
		'scaling'		=> (bool) $template['scaling'],
		'value'			=> (float) $template['value'],
		'leaning'		=> $template['leaning'],
		'milestones'	=> $milestones,
		'blankRow'		=> count($milestones),
		'projection'	=> $projection,
		'projectionDays'=> implode(',', Lairs::PROJECTION_DAYS),
		'doctrines'		=> $doctrines,
		'cargo'			=> $cargo ? sprintf($LNG['lairs_cargo_today'], reset($cargo), $LNG['tech'][Lairs::CARGO_SHIP] ?? Lairs::CARGO_SHIP) : '',
		'lairs'			=> $lairs,
		'count'			=> count($lairs),
		'target'		=> (int) $template['target'],
		'dailyAttacks'	=> (int) $template['daily_attacks'],
		'spreads'		=> array_map('floatval', array_intersect_key($template, array_flip(['size_min', 'size_max', 'depot_min', 'depot_max', 'mix_spread']))),
		'lairAttacks'	=> (int) $template['lair_attacks'],
		'moveEvery'		=> (int) $template['move_every'],
		'moveRadius'	=> (int) $template['move_radius'],
	) + $view;
}

// Returns the message to show and whether it is an error.
function lairsHandlePost($universe)
{
	if (!in_array(HTTP::_GP('action', ''), ['season', 'scaling'], true)) {
		return lairsApplyPost($universe);
	}

	$db = Database::get();
	$db->beginTransaction();
	try {
		$result = lairsApplyPost($universe);
		if ($result[1]) {
			$db->rollBack();
		} else {
			$db->commit();
		}
		return $result;
	} catch (Throwable $e) {
		$db->rollBack();
		throw $e;
	}
}

function lairsApplyPost($universe)
{
	global $LNG;
	try {
		switch (HTTP::_GP('action', '')) {
			case 'season':
				$hour = HTTP::_GP('renewal_hour', '');
				// Left out of the form, the limits and the spreads stay as they are.
				if (isset($_REQUEST['daily_attacks']) || isset($_REQUEST['lair_attacks'])) {
					Lairs::saveLimits($universe, HTTP::_GP('daily_attacks', ''), HTTP::_GP('lair_attacks', ''));
				}
				if (isset($_REQUEST['move_every']) || isset($_REQUEST['move_radius'])) {
					Lairs::saveMoves($universe, HTTP::_GP('move_every', ''), HTTP::_GP('move_radius', ''));
				}
				Lairs::saveSeason($universe, HTTP::_GP('name', '', true), HTTP::_GP('start', ''), $hour === '' ? null : $hour);
				return array($LNG['lairs_season_saved'], false);
			case 'scaling':
				$value = HTTP::_GP('value', '');
				$leaning = HTTP::_GP('leaning', '');
				if (!is_numeric($value) || !is_numeric($leaning)) {
					throw new DomainException('lairs_bad_scaling');
				}
				Lairs::saveScaling($universe, HTTP::_GP('scaling', 0), $value, HTTP::_GP('milestone', array()), $leaning);
				if (isset($_REQUEST['size_min'])) {
					Lairs::saveSpreads($universe, HTTP::_GP('size_min', ''), HTTP::_GP('size_max', ''), HTTP::_GP('depot_min', ''),
						HTTP::_GP('depot_max', ''), HTTP::_GP('mix_spread', ''));
				}
				return array($LNG['lairs_scaling_saved'], false);
			case 'doctrines':
				$names		= HTTP::_GP('doctrine_name', array(), true);
				$days		= HTTP::_GP('doctrine_day', array());
				$forces		= HTTP::_GP('doctrine_force', array());
				$weights	= HTTP::_GP('doctrine_weight', array());
				$garrisons	= HTTP::_GP('doctrine', array());
				$doctrines	= array();
				for ($slot = 0; $slot < Lairs::MAX_DOCTRINES; $slot++) {
					$doctrines[] = array('name' => $names[$slot] ?? '', 'min_day' => $days[$slot] ?? 1,
						'force' => $forces[$slot] ?? '', 'weight' => $weights[$slot] ?? '', 'garrison' => $garrisons[$slot] ?? array());
				}
				Lairs::saveDoctrines($universe, $doctrines);
				return array($LNG['lairs_doctrines_saved'], false);
			case 'targets':
				$result = Lairs::sync($universe, HTTP::_GP('target', 0));
				return array(sprintf($LNG['lairs_synced'], $result['created'], $result['removed'], $result['kept'], $result['missing']), false);
			case 'add':
				Lairs::add($universe, HTTP::_GP('galaxy', 0), HTTP::_GP('system', 0), HTTP::_GP('planet', 0));
				return array($LNG['lairs_added'], false);
			case 'remove':
				Lairs::drop($universe, HTTP::_GP('id', 0));
				return array($LNG['lairs_removed'], false);
		}
	} catch (DomainException $e) {
		return array($LNG[$e->getMessage()], true);
	}
	return array('', false);
}
