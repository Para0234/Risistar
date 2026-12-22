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

class ShowBattleSimulatorPage extends AbstractGamePage
{
	public static $requireModule = MODULE_SIMULATOR;
	private const ORBITAL_SHIP_IDS = array(212, 227, 228, 229, 230, 231);

	function __construct() 
	{
		parent::__construct();
	}

	/**
	 * Filter simulator fleet and defense lists using the same visibility rules as the
	 * techtree, while keeping any element explicitly present with a non-zero quantity in
	 * the current simulator input (e.g. imported from a spy report).
	 *
	 * @param array<int, int> $fleetIds
	 * @param array<int, int> $defenseIds
	 * @param array<int, array<int, int>> $requirements
	 * @param array<string, mixed> $user
	 * @param array<int, string> $resource
	 * @param array<int, int> $containerShips
	 * @param array<int, int> $carriedShips
	 * @param array<int|string, mixed> $battleInput
	 * @param array<int, array<string, mixed>>|null $pricelist vars cache, for the admin
	 *        "Visible Techtree" flags; null keeps the techtree's default list
	 * @return array{fleet: list<int>, defense: list<int>}
	 */
	public static function buildVisibleUnitLists(
		array $fleetIds,
		array $defenseIds,
		array $requirements,
		array $user,
		array $resource,
		array $containerShips = array(),
		array $carriedShips = array(),
		array $battleInput = array(),
		?array $pricelist = null,
		array $requirementsAny = array(),
		array $hiddenIds = array()
	): array {
		require_once 'includes/pages/game/ShowTechtreePage.class.php';

		$alwaysVisible = $pricelist === null ? null : ShowTechtreePage::resolveAlwaysVisibleElements($pricelist);

		$presentIds = array_fill_keys(self::presentIds($battleInput), true);

		// $hiddenIds (the Corsair units while their module is off) leave the lists, unless the fight brings some.
		$hidden = array_diff($hiddenIds, array_keys($presentIds));
		$visibleFleetSet = array_flip(array_diff(ShowTechtreePage::filterElements(
			$fleetIds,
			$requirements,
			$user,
			$resource,
			$containerShips,
			$carriedShips,
			$alwaysVisible,
			$requirementsAny
		), $hidden));
		$visibleDefenseSet = array_flip(ShowTechtreePage::filterElements(
			$defenseIds,
			$requirements,
			$user,
			$resource,
			$containerShips,
			$carriedShips,
			$alwaysVisible,
			$requirementsAny
		));

		$filteredFleet = array();
		foreach ($fleetIds as $id) {
			$intId = (int) $id;
			if (isset($visibleFleetSet[$intId]) || isset($presentIds[$intId])) {
				$filteredFleet[] = $intId;
			}
		}
		$filteredDefense = array();
		foreach ($defenseIds as $id) {
			$intId = (int) $id;
			if (isset($visibleDefenseSet[$intId]) || isset($presentIds[$intId])) {
				$filteredDefense[] = $intId;
			}
		}

		$orbitalList = array_values(array_intersect($filteredFleet, self::ORBITAL_SHIP_IDS));
		$fleetList = array_values(array_diff($filteredFleet, self::ORBITAL_SHIP_IDS));
		$defensiveList = array_values(array_unique(array_merge($orbitalList, $filteredDefense)));

		return array(
			'fleet' => $fleetList,
			'defense' => $defensiveList,
		);
	}

	/** @return int[] the units the fight holds (count above 0), on either side of any slot. */
	public static function presentIds(array $battleInput): array
	{
		$ids = array();
		foreach ($battleInput as $slot) {
			if (!is_array($slot)) {
				continue;
			}
			foreach ($slot as $side) {
				if (!is_array($side)) {
					continue;
				}
				foreach ($side as $id => $count) {
					if (is_numeric($count) && (float) $count > 0) {
						$ids[(int) $id] = (int) $id;
					}
				}
			}
		}
		return array_values($ids);
	}

	/** Highest combat or cargo bonus a fleet of the simulator takes, in %. */
	private const MAX_BONUS = 1000;
	/** Fleets of one side the form shows at most: each one is a column built by the server. */
	const MAX_SLOTS = 50;

	/** What the engine needs of the target planet: a moon already there, or a lair. */
	private static function targetContext(array $target): array
	{
		$context = [];
		if (min($target) < 1) return $context;
		$row = Database::get()->selectSingle('SELECT id, planet, id_luna, lair_tier FROM %%PLANETS%%
			WHERE universe = :universe AND galaxy = :galaxy AND `system` = :system AND planet = :planet AND planet_type = 1;', [
			':universe' => Universe::current(), ':galaxy' => $target[0], ':system' => $target[1], ':planet' => $target[2],
		]);
		if (!$row) return $context;
		$context['id_luna'] = (int)$row['id_luna'];
		if ($row['lair_tier'] && Corsairs::enabled() && Lairs::template($row['lair_tier'])) {
			$context['lair_tier'] = (int)$row['lair_tier'];
		}
		return $context;
	}

	/** Deuterium of the simulated attacking fleet from this planet to the target at full speed, as the fleet page counts it. */
	public function fuel(): void
	{
		global $USER, $PLANET, $reslist;
		$ships = [];
		foreach ((array)($_POST['ships'] ?? []) as $id => $count) {
			if ((float)$count < 1) continue;
			if (!in_array((int)$id, $reslist['fleet']) || FleetFunctions::GetFleetMaxSpeed((int)$id, $USER) <= 0) $this->sendJSON(null);
			$ships[(int)$id] = (float)$count;
		}
		$target = [HTTP::_GP('galaxy', 0), HTTP::_GP('system', 0), HTTP::_GP('planet', 0)];
		if (!$ships || min($target) < 1) $this->sendJSON($ships ? null : 0);
		$this->sendJSON(FleetFunctions::flightQuote($ships, $USER, [$PLANET['galaxy'], $PLANET['system'], $PLANET['planet']], $target, 10)['consumption']);
	}

	private function seriesData(array $target, array $dock, ?array $real): string
	{
		global $USER, $PLANET, $LNG, $pricelist;
		require_once 'includes/classes/CombatEngine.class.php';
		CombatEngine::defineLevel();
		$data = CombatEngine::simulatorData();
		$data['recyclers'] = FleetFunctions::RECYCLERS;
		$data['cargoShips'] = FleetFunctions::cargoShips($USER);
		$data['maxBonus'] = self::MAX_BONUS;
		$context = self::targetContext($target);
		$LNG->includeData(['FLEET']);
		$labels = $LNG['bs_series'];
		$labels['page'] = $LNG['bs_page'];
		foreach ([
			'bs_combat_failed', 'bs_atter', 'bs_deffer', 'bs_acs_slot',
			'bs_derbis_raport', 'bs_steal_raport', 'sys_attack_title', 'sys_attack_round',
			'sys_attack_after', 'sys_ship_type', 'sys_destroyed', 'sys_attacker_won',
			'sys_defender_won', 'sys_both_won', 'sys_stealed_ressources', 'sys_attacker_lostunits',
			'sys_defender_lostunits', 'sys_units', 'debree_field_1', 'debree_field_2',
			'sys_moonproba', 'sys_raport_close',
		] as $key) {
			$labels[$key] = $LNG[$key];
		}
		$origin = [(int)$PLANET['galaxy'], (int)$PLANET['system'], (int)$PLANET['planet']];
		// The fuel of the first attacking fleet comes from fuel(), for a known target.
		$flight = min($target) > 0;
		require_once 'includes/classes/SpyReportStore.class.php';
		require_once 'includes/classes/SpyReportSummary.class.php';
		$names = $icons = [];
		$prices = (array)$pricelist;
		foreach (array_merge(array_keys($data['units']), [109,110,111,901,902,903]) as $id) {
			$names[$id] = $LNG['tech'][$id] ?? (string)$id;
			if (!isset($data['units'][$id])) continue;
			$icons[$id] = SpyReportSummary::classIcon($id, $prices);
			$data['units'][$id]['capacity'] = (float)($pricelist[$id]['capacity'] ?? 0);
		}
		// Losses as battle reports count them: metal + crystal + deuterium.
		if ($real !== null) {
			foreach (['attacker','defender'] as $side) {
				$real['loss'][$side] = 0;
				foreach ($real[$side] as $slot=>$units) {
					foreach ($units as $id=>$left) {
						[$m,$c,$d] = $data['units'][$id]['cost'];
						$real['loss'][$side] += ($real['sent'][$side][$slot][$id] - $left) * ($m + $c + $d);
					}
				}
			}
			unset($real['sent']);
		}
		// Cargo bonus of the player, for the first attacker (their own fleet). Combat bonuses stay out, like the
		// enemy's that spy reports never show.
		$storage = (float)($USER['factor']['ShipStorage'] ?? 0);
		return json_encode(compact('data', 'labels', 'names', 'icons', 'flight', 'origin', 'target', 'context', 'dock', 'real', 'storage'), JSON_HEX_TAG | JSON_THROW_ON_ERROR);
	}

	/** The simulators, with the image of each tab in gebaeude/ (the class pictures exist only in jpg). */
	private const MENU = ['combat'=>'207.gif', 'flight'=>'202.gif', 'cost'=>'14.gif', 'production'=>'1.gif', 'payback'=>'656.jpg', 'moon'=>'214.gif', 'missiles'=>'503.gif', 'probes'=>'210.gif'];

	/** Solar satellite: the production simulator counts how many give an energy. */
	private const SOLAR = 212;

	public function tools(): void
	{
		global $USER, $PLANET, $reslist, $resource, $pricelist, $requeriments, $requirementsAny, $LNG;
		require_once 'includes/classes/SimulatorTools.class.php';
		require_once 'includes/pages/game/ShowTechtreePage.class.php';
		$menu = self::MENU;
		$tool = HTTP::_GP('tool','');
		if (!isset($menu[$tool])) $tool = '';
		$groups = $fields = $units = $result = $rows = $columns = [];
		$batch = false;
		$kind = '';
		$primary = 401;
		$arrivalOn = false;
		$spyNote = '';
		$mailRows = [];
		$strike = $sections = $limits = $tips = [];
		// Simulators counted in the browser: the page sends the rules' parameters, nothing is posted.
		$model = null;
		$element = HTTP::_GP('element', 1);
		// Costs: a click on a unit picks it and calculates straight away.
		$pick = (int) HTTP::_GP('pick', 0);
		if ($pick > 0) $element = $pick;
		$speed = HTTP::_GP('speed', 100);
		$submitted = isset($_POST['calculate']) || $pick > 0;
		$labels = $LNG['sim_tools'];
		if ($tool !== '') {
			$hidden = ShowTechtreePage::loadHiddenShipClasses();
			$always = ShowTechtreePage::resolveAlwaysVisibleElements((array)$pricelist);
			foreach (['build','tech','fleet','defense'] as $group) {
				$ids = $group === 'fleet' ? ShowTechtreePage::orderFleet($reslist[$group]) : $reslist[$group];
				$groups[$group] = self::active(ShowTechtreePage::filterElements($ids, $requeriments, [], $resource,
					$hidden['containers'], $hidden['carried'], $always,
					(array)($requirementsAny ?? [])), $tool === 'cost' ? [self::QUATSANSDISSE] : []);
			}
			$groups['fleet'] = array_diff($groups['fleet'], Corsairs::hiddenElements());
		}
		$num = static fn($key, $default=0) => max(0, min(1000000000000, HTTP::_GP($key, $default)));
		$counts = static function(array $ids) use ($num) {
			$values = [];
			foreach ($ids as $id) $values[$id] = $num('u'.$id);
			return $values;
		};
		if ($tool === 'flight') {
			$origin = implode(':', [$PLANET['galaxy'],$PLANET['system'],$PLANET['planet']]);
			// Drives and reductions start at the player's own, and can be typed to plan someone else's flight.
			$fields = ['origin'=>HTTP::_GP('origin',$origin), 'target'=>HTTP::_GP('target','')];
			foreach ([115, 117, 118] as $id) $fields[$id] = $num((string) $id, (int) $USER[$resource[$id]]);
			$fields['flybonus'] = $num('flybonus', round(-100 * ($USER['factor']['FlyTime'] ?? 0), 1) + 0.0);
			$fields['fuelbonus'] = min(100, $num('fuelbonus', SimulatorTools::fuelReduction($USER)));
			// A departure or an arrival time, when ticked: the other times of that flight (the way back lasts as long).
			// Today's date is prefilled, the player types the hour.
			$arrivalOn = !empty($_POST['arrivalon']);
			$fields['arrivalmode'] = HTTP::_GP('arrivalmode', '') === 'departure' ? 'departure' : 'arrival';
			$fields['arrival'] = '';
			$fields['arrivaldate'] = isset($_POST['arrivaldate']) ? trim((string) HTTP::_GP('arrivaldate', '')) : _date('d/m', TIMESTAMP, $USER['timezone']);
			$fields['arrivaltime'] = trim((string) HTTP::_GP('arrivaltime', ''));
			$sections = ['route'=>['origin','target','speed','arrival'], 'pilot'=>['115','117','118','flybonus','fuelbonus']];
			$units = $counts(array_filter($groups['fleet'], static fn($id)=>FleetFunctions::GetFleetMaxSpeed($id,$USER)>0));
			if ($submitted) {
				$result = SimulatorTools::flight($USER, array_filter($units), $fields['origin'], $fields['target'], $speed, $fields);
				$arrival = $arrivalOn ? SimulatorTools::localTime($fields['arrivaldate'].' '.$fields['arrivaltime'], (string) $USER['timezone']) : null;
				if ($result && $arrival !== null) {
					if ($fields['arrivalmode'] === 'departure') $arrival += $result['seconds'];
					$result['departure'] = _date($labels['clock'], $arrival - $result['seconds'], $USER['timezone']);
					$result['landing'] = _date($labels['clock'], $arrival, $USER['timezone']);
					$result['back'] = _date($labels['clock'], $arrival + $result['seconds'], $USER['timezone']);
				}
				unset($result['seconds']);
			}
		} elseif ($tool === 'moon') {
			$fields = ['diameter'=>$num('diameter',8000)];
			$units = $counts([214,233]);
			if ($submitted && $fields['diameter']) $result = SimulatorTools::moon($fields['diameter'], $units[214], $units[233]);
		} elseif ($tool === 'missiles') {
			$fields = ['117'=>$num('117', (int)$USER[$resource[117]]), 'weapons'=>$num('weapons',(int)$USER['military_tech']),
				'sent'=>$num('sent'), 'shield'=>$num('shield'), 'interceptors'=>$num('interceptors')];
			$fields['coords'] = trim((string) HTTP::_GP('coords', ''));
			$sections = ['attacker'=>['117','weapons','sent','primary'], 'defender'=>['coords','shield','interceptors']];
			// Range of the impulse drive level, from this planet's system (no wrap-around, as in the galaxy view).
			$reach = FleetFunctions::getMissileRange(min($fields['117'], 1000000));
			$result['range'] = sprintf($labels['systems'], pretty_number($reach), $PLANET['galaxy'],
				max(1, $PLANET['system'] - $reach), $PLANET['galaxy'], min((int)Config::get()->max_system, $PLANET['system'] + $reach));
			$units = $counts($groups['defense']);
			// The target's coordinates load its last spy report: defences, Shield technology and interceptors.
			if (!empty($_POST['loadspy'])) {
				require_once 'includes/classes/SpyReportStore.class.php';
				$submitted = true;
				$row = preg_match('/^(\d+):(\d+):(\d+)$/D', $fields['coords'], $m)
					? SpyReportStore::listBodyReports((int) $USER['id'], (int) $m[1], (int) $m[2], (int) $m[3], 1)[0] ?? null : null;
				if ($row) {
					$payload = SpyReportStore::decodePayload($row['payload']);
					$seen = [];
					if (isset($payload[400])) {
						foreach ($units as $id => $unused) $units[$id] = (int) ($payload[400][$id] ?? 0);
						$fields['interceptors'] = (int) ($payload[400][502] ?? 0);
					} else $seen[] = $LNG['bs_page']['unseen'][400];
					if (isset($payload[100])) $fields['shield'] = (int) ($payload[100][111] ?? 0);
					else $seen[] = $LNG['bs_page']['unseen'][100];
					$spyNote = implode(' · ', array_merge([sprintf($LNG['bs_page']['spied'],
						_date($LNG['sim_tools']['format'], $row['report_time'], $USER['timezone']))],
						array_filter([(string) ($row['target_username'] ?? '')]), $seen));
				} else $spyNote = $LNG['sim_tools']['absent'];
			}
			// The main target, as on the missile launch screen: the strike hits it first.
			$primary = HTTP::_GP('primary', 401);
			if (!isset($units[$primary])) $primary = 401;
			if ($submitted) {
				$n = SimulatorTools::missiles(array_filter($units), $fields['interceptors'], $fields['weapons'], $fields['shield'], $primary);
				$result['needed'] = $n === null ? '—' : pretty_number($n);
				// Optional partial strike: what that many missiles destroy.
				if ($fields['sent'] > 0) {
					[$stopped, $destroyed] = SimulatorTools::strike(array_filter($units), $fields['interceptors'],
						$fields['weapons'], $fields['shield'], $primary, $fields['sent']);
					$result['stopped'] = pretty_number($stopped);
					foreach (array_filter($units) as $id=>$present) {
						$strike[$id] = ['present'=>$present, 'destroyed'=>$destroyed[$id] ?? 0];
					}
				}
			}
		} elseif ($tool === 'production' || $tool === 'payback') {
			// The planet's levels and the player's research and bonuses, typed freely to plan another planet.
			$producers = array_values(array_intersect($reslist['prod'], array_merge($groups['build'], $groups['fleet'])));
			$fields = ['position' => $num('position', (int) $PLANET['planet']), 'temp' => HTTP::_GP('temp', (int) $PLANET['temp_max'])];
			foreach ($producers as $id) $fields[$id] = $num((string) $id, (int) $PLANET[$resource[$id]]);
			$boosts = array_values(array_intersect(array_merge([ResourceUpdate::ENERGY_TECH], ResourceUpdate::RESOURCE_TECHS), $groups['tech']));
			foreach ($boosts as $id) $fields[$id] = $num((string) $id, (int) $USER[$resource[$id]]);
			$fields['resbonus'] = $num('resbonus', round(100 * ((float) $USER['factor']['Resource'] + ResourceUpdate::GILBERT_BONUS * $PLANET[$resource[239]]), 2) + 0.0);
			$fields['energybonus'] = $num('energybonus', round(100 * (float) $USER['factor']['Energy'], 2) + 0.0);
			// What makes up the player's own bonuses, shown over their labels.
			$sources = [];
			getFactors($USER, 'basic', NULL, $sources);
			foreach (['resbonus' => 'Resource', 'energybonus' => 'Energy'] as $key => $bonusKey) {
				// Achievements have no name of their own: they add up on one line.
				$shares = $lines = [];
				foreach ($sources[$bonusKey] ?? [] as $id => $amount) {
					$name = $LNG['tech'][$id] ?? $LNG['achievements_name'];
					$shares[$name] = ($shares[$name] ?? 0) + $amount;
				}
				foreach ($shares as $name => $amount) {
					$lines[] = $name.' '.($amount > 0 ? '+' : '').str_replace('.', ',', (string) round(100 * $amount, 2)).' %';
				}
				if ($lines) $tips[$key] = "<div class='gtip gtip-text'>".implode('<br>', $lines).'</div>';
			}
			$sections = ['planet' => array_merge(['position', 'temp'], $producers), 'boosts' => array_merge($boosts, ['resbonus', 'energybonus'])];
			$limits = ['position' => ['min' => 1, 'max' => (int) Config::get()->max_planets], 'temp' => ['step' => 1],
				'resbonus' => ['min' => 0, 'step' => 'any'], 'energybonus' => ['min' => 0, 'step' => 'any']];
			$model = ['production' => SimulatorTools::productionModel($producers, $PLANET), 'names' => []];
			foreach (array_merge($producers, array_keys($model['production']['basic'] ?? [])) as $id) $model['names'][$id] = $LNG['tech'][$id];
			if ($tool === 'production') {
				$result = array_fill_keys(array_keys($model['production']['basic'] ?? []), '—');
				// Satellites for an energy: prefilled with what this planet lacks, if anything.
				if (in_array(self::SOLAR, $producers)) {
					$fields['wanted'] = $num('wanted', max(0, -(int) ($PLANET['energy'] + $PLANET['energy_used'])));
					$sections['solar'] = ['wanted'];
					$result['satellites'] = '—';
					$model['solar'] = self::SOLAR;
				}
				$model['colonies'] = SimulatorTools::colonies();
			} else {
				// Next level of each building, in metal equivalent.
				require_once 'includes/classes/ExpeditionLog.class.php';
				$model['metal'] = ExpeditionLog::METAL_EQUIVALENT;
				// The player's own exchange rates, typed as amounts of equal worth: 4 metal = 2 crystal = 1 deuterium.
				$dearest = max(ExpeditionLog::METAL_EQUIVALENT);
				foreach (ExpeditionLog::METAL_EQUIVALENT as $res => $rate) {
					$fields[$res] = HTTP::_GP((string) $res, (float) ($dearest / $rate));
				}
				$sections['rates'] = ['rates'];
				foreach (array_intersect($producers, $groups['build']) as $id) {
					$model['prices'][$id] = ['cost' => array_intersect_key($pricelist[$id]['cost'], ExpeditionLog::METAL_EQUIVALENT), 'factor' => (float) $pricelist[$id]['factor']];
				}
			}
			$model['labels'] = ['between' => $labels['between'], 'day' => $labels['day'], 'hour' => $labels['hour'], 'minute' => $labels['minute']];
		} elseif ($tool === 'probes') {
			// Both levels start at the player's own, officers and abilities included, as the mission counts them.
			$model = ['probes' => SimulatorTools::probes(), 'labels' => ['hidden' => $labels['hidden'], 'probeOne' => $labels['probeone'], 'probeMany' => $labels['probemany']]];
			$own = MissionCaseSpy::effectiveSpyLevel($USER, (array) $USER['factor']);
			$fields = ['spyown' => $num('spyown', $own), 'spytarget' => $num('spytarget', $own)];
			$result = array_fill_keys(array_keys($model['probes']['gaps'][0]), '—');
		} elseif ($tool === 'cost') {
			// Only the Corsair NPCs build their elements, and they sell them with a margin: no cost to plan.
			$groups['fleet'] = array_diff($groups['fleet'], Corsairs::ELEMENTS);
			$fields = ['from'=>$num('from'), 'to'=>$num('to',1)];
			$batch = in_array($element, array_merge($groups['fleet'],$groups['defense']));
			// Buildings and the time reduction start at the planet's and player's own, and can be typed to plan
			// ahead. They depend on what is built: a change of kind starts again from the own values.
			$kind = 'build';
			foreach ($groups as $group=>$ids) if (in_array($element, $ids)) $kind = $group;
			$own = HTTP::_GP('kind', '') !== $kind;
			$value = static fn($key, $default) => $own ? $default : $num($key, $default);
			$timeKey = ['build'=>'BuildTime', 'tech'=>'ResearchTime', 'fleet'=>'ShipTime', 'defense'=>'DefensiveTime'][$kind];
			$builder = $PLANET;
			$planner = $USER;
			if ($kind === 'tech') {
				$network = ResourceUpdate::getNetworkLevel($USER, $PLANET);
				$fields['labs'] = $value('labs', array_sum($network));
				$fields[6] = $value('6', (int) $PLANET[$resource[6]]);
				$builder[$resource[6]] = $fields[6];
				// the typed total replaces the network; the own one keeps the game's rule per research
				$builder[$resource[31].'_inter'] = $fields['labs'] == array_sum($network) ? $network : $fields['labs'];
				$builder[$resource[31]] = $fields['labs'];
			} else {
				foreach ($kind === 'build' ? [14, 15] : [21, 15] as $id) {
					$fields[$id] = $value((string) $id, (int) $PLANET[$resource[$id]]);
					$builder[$resource[$id]] = $fields[$id];
				}
			}
			$fields['timebonus'] = $value('timebonus', round(-100 * ($USER['factor'][$timeKey] ?? 0), 1) + 0.0);
			$planner['factor'][$timeKey] = -$fields['timebonus'] / 100;
			if ($submitted && in_array($element, array_merge(...array_values($groups)))) {
				$rows = SimulatorTools::costs($planner, $builder, $element, $fields['from'], $fields['to'], $batch);
				foreach ($rows as $row) $columns += $row['price'];
			}
			// Boîte aux Lettres: no price, it grows at 23 h with the dark matter left unspent (DmMailCronjob).
			if ((int) $element === 135) {
				require_once 'includes/classes/cronjob/DmMailCronjob.class.php';
				$level = (int) Database::get()->selectSingle('SELECT post_mail FROM %%PLANETS%% WHERE id = :id;',
					[':id' => (int) $USER['id_planet']], 'post_mail');
				$from = ($pick === 135 || !isset($_POST['from'])) ? $level : min(DmMailCronjob::MAX_LEVEL, (int) $fields['from']);
				$to = ($pick === 135 || !isset($_POST['to'])) ? min(DmMailCronjob::MAX_LEVEL, $from + 10) : min(DmMailCronjob::MAX_LEVEL, (int) $fields['to']);
				$fields = ['from' => $from, 'to' => $to];
				$rows = $columns = [];
				$mailRows = SimulatorTools::mailbox($from, $to);
			}
		}
		$live = $model !== null;
		$model = $live ? json_encode($model, JSON_HEX_TAG | JSON_THROW_ON_ERROR) : '';
		$this->assign(compact('menu','tool','labels','fields','sections','limits','units','groups','element','primary','strike','speed','submitted','result','rows','columns','batch','kind','arrivalOn','spyNote','mailRows','live','model','tips'));
		$this->display('page.simulators.tpl');
	}

	/** The QuatSansDisse, never built, closes the costs list for fun. */
	private const QUATSANSDISSE = 238;

	/**
	 * Amounts named in a pasted spy report: each element name followed by its number ("Croiseur 1.250",
	 * "Éclaireur ×20", "Technologie Armes 20 +410 %"), the combat bonus after a level, and the first
	 * coordinates ([1:2:3], a moon when "Lune" is written before them). Longest names first, so a name
	 * inside a longer one ("Métal" in "Mine de Métal") is not read twice.
	 *
	 * @param array<int, string> $names element id => name
	 * @return array{0: array<int, int>, 1: array<int, float>, 2: ?array}
	 */
	public static function readPastedSpy(string $text, array $names): array
	{
		$text = str_replace(["\u{00A0}", "\u{202F}", "\t"], ' ', $text);
		uasort($names, static fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
		$values = $bonus = [];
		foreach ($names as $id => $name) {
			$pattern = '/(?<![\p{L}\'’])'.preg_quote($name, '/').'(?![\p{L}])\s*[:×x]?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?:\s*\+\s*(\d+(?:[.,]\d+)?)\s*%)?/iu';
			if (preg_match($pattern, $text, $m)) {
				$values[$id] = (int) preg_replace('/\D/', '', $m[1]);
				if (!empty($m[2])) $bonus[$id] = (float) str_replace(',', '.', $m[2]);
			}
			$text = preg_replace('/(?<![\p{L}])'.preg_quote($name, '/').'(?![\p{L}])/iu', ' ', $text);
		}
		$coords = null;
		// Coordinates in brackets first: a copied message line starts with its time ("14:05:33").
		if (preg_match('/(lune\s*)?\[(\d{1,2}):(\d{1,3}):(\d{1,2})\]/iu', $text, $m)
			|| preg_match('/(lune\s*)?(\d{1,2}):(\d{1,3}):(\d{1,2})/iu', $text, $m)) {
			$coords = [(int) $m[2], (int) $m[3], (int) $m[4], $m[1] !== '' ? 3 : 1];
		}
		return [$values, $bonus, $coords];
	}

	private static function active(array $ids, array $keep = []): array
	{
		return array_values(array_diff($ids, array_diff(array_merge(range(256,279), [232,239,226,self::QUATSANSDISSE,417]), $keep)));
	}

	/** Report fleets retain their slot even when all ships of a type disappeared. */
	/** $carries: per carrier id, the ships each one brings ([carried id => count]). */
	public static function replay(array $report, array $allowed, array $carries = []): array
	{
		$rounds = $report['rounds'];
		$last = end($rounds);
		$slots = $real = [];
		foreach (['attacker','defender'] as $side => $name) {
			foreach ($rounds[0][$name] as $slot => $fleet) {
				$player = $report['players'][$fleet['userID']];
				$slots[$slot][$side] = array_combine([109,110,111], $player['tech']);
				$real[$name][$slot] = [];
				$real['coords'][$name][$slot] = array_map('intval', array_slice($player['koords'] ?? [], 0, 3));
				foreach ($fleet['ships'] as $id => $entry) {
					if (!in_array($id, $allowed)) continue;
					$real['sent'][$name][$slot][$id] = (int)$entry[0];
					$slots[$slot][$side][$id] = (int)$entry[0];
					$real[$name][$slot][$id] = (int)($last[$name][$slot]['ships'][$id][0] ?? 0);
				}
				// The simulator brings the carried ships back with their carrier: count only the ones fought on their own.
				foreach ($fleet['ships'] as $id => $entry) {
					if (!isset($carries[$id]) || !in_array($id, $allowed)) continue;
					foreach ($carries[$id] as $carried => $k) {
						if (!isset($slots[$slot][$side][$carried])) continue;
						$slots[$slot][$side][$carried] = max(0, $slots[$slot][$side][$carried] - (int)$k * (int)$entry[0]);
						if (!$slots[$slot][$side][$carried]) unset($slots[$slot][$side][$carried]);
					}
				}
			}
		}
		return [$slots, $real];
	}

	function show()
	{
		global $USER, $PLANET, $reslist, $resource, $requeriments, $requirementsAny, $pricelist, $LNG;
		require_once 'includes/classes/SpyReportStore.class.php';
		require_once 'includes/classes/CombatEngine.class.php';
		$Slots = max(1, min(self::MAX_SLOTS, HTTP::_GP('slots', 1)));
		$dock = [];
		foreach ([109,110,111] as $id) $dock[$id] = (int)$USER[$resource[$id]];
		// Units out of the season count too when this planet really holds some.
		$held = array_values(array_filter(array_merge($reslist['fleet'], $reslist['defense']), static fn($id) => (int)($PLANET[$resource[$id]] ?? 0) > 0));
		foreach (self::active($reslist['fleet'], $held) as $id) {
			if (FleetFunctions::GetFleetMaxSpeed($id, $USER) > 0) $dock[$id] = (int)$PLANET[$resource[$id]];
		}
		$BattleArray = HTTP::_GP('battleinput', []) ?: [[$dock]];
		// Combat bonuses in %: the player's own for their fleet, the target's from a spy report that saw its research.
		$own = [];
		foreach (SpyReportStore::COMBAT_FACTORS as $id => $factor) $own[$id] = round(100 * (float)($USER['factor'][$factor] ?? 0), 2) + 0;
		$dock['bonus'] = $own;
		// Cargo bonus in % of each attacking fleet: the player's own for the first one.
		$dock['cargo'] = round(100 * (float)($USER['factor']['ShipStorage'] ?? 0), 2) + 0;
		// "Ma défense": everything on this planet, ships that cannot fly included, and its resources.
		$dock['defence'] = [];
		foreach ($held as $id) {
			$dock['defence'][$id] = (int)$PLANET[$resource[$id]];
		}
		foreach ([901,902,903] as $id) $dock['defence'][$id] = (int)floor((float)$PLANET[$resource[$id]]);
		$battleCargo = [];
		foreach ((array)($_POST['battlecargo'] ?? []) as $slot => $value) {
			$battleCargo[(int)$slot] = max(0, min(self::MAX_BONUS, (float) str_replace(',', '.', (string) $value))) + 0;
		}
		if (!isset($_POST['battlecargo'])) $battleCargo[0] = $dock['cargo'];
		$readBonus = static function ($values): array {
			$bonus = [];
			foreach (array_keys(SpyReportStore::COMBAT_FACTORS) as $id) {
				$bonus[$id] = max(0, min(self::MAX_BONUS, (float) str_replace(',', '.', (string)($values[$id] ?? 0)))) + 0;
			}
			return $bonus;
		};
		$battleBonus = [];
		foreach ((array)($_POST['battlebonus'] ?? []) as $slot => $sides) {
			foreach ((array)$sides as $side => $values) $battleBonus[(int)$slot][(int)$side] = $readBonus((array)$values);
		}
		if (!isset($_POST['battlebonus'])) $battleBonus[0][0] = $own;
		$target = [HTTP::_GP('galaxy', 0), HTTP::_GP('system', 0), HTTP::_GP('planet', 0)];
		$type = HTTP::_GP('planettype', 1) === 3 ? 3 : 1;
		$spy = HTTP::_GP('spy', 0);
		$sourceSpy = 0;
		$coord = HTTP::_GP('coords', '');
		$link = html_entity_decode(trim(HTTP::_GP('replay', '')));
		// A spy report pasted as text (an ally's, say): the units, levels and bonuses it names.
		$pasted = trim(html_entity_decode((string) HTTP::_GP('spytext', '', true), ENT_QUOTES, 'UTF-8'));
		$real = null;
		$missing = [];
		$notice = $rid = $noticeName = '';
		$owner = (int)$USER['id'];
		// A report, a replay or a pasted spy report keeps every unit it holds, staff-only ones included.
		$allowed = array_merge($reslist['fleet'], $reslist['defense']);
		// "Ancien simulateur" (settings): the former page, one fight straight to its report. Replays keep the series.
		$old = !empty($USER['oldSimulator']) && $link === '';
		$date = static fn($time) => _date($LNG['sim_tools']['format'], $time, $USER['timezone']);
		if ($link !== '') {
			require_once 'includes/pages/game/ShowRaportPage.class.php';
			preg_match('/(?:^|[?&](?:raport|rid|report)=)([a-f0-9]{32})(?:$|[&#])/i', $link, $match);
			$report = isset($match[1]) ? ShowRaportPage::visibleReport($match[1], $USER) : null;
			if (!empty($report['rounds'][0])) {
				$rid = $match[1];
				[$initial, $real] = self::replay($report, $allowed, array_filter(array_map(static fn($u) => $u['carries'] ?? null, CombatEngine::simulatorData()['units'])));
				if (empty($_POST['battleinput'])) $BattleArray = $initial;
				$Slots = max($Slots, count($initial));
				$target = array_map('intval', array_slice($report['koords'], 0, 3));
				$type = (int)($report['koords'][3] ?? 1);
				$notice = sprintf($LNG['sim_tools']['date'], $date($report['time']));
				if (empty($report['engineVersion']) || $report['engineVersion'] !== CombatEngine::simulatorVersion()) {
					$notice .= ' · '.$LNG['sim_tools']['current'];
				}
			} else $notice = $LNG['sim_tools']['absent'];
		} elseif ($pasted !== '') {
			$names = [];
			foreach (array_merge($reslist['build'], $reslist['tech'], $reslist['fleet'], $reslist['defense'], [901, 902, 903, 911]) as $id) {
				if (isset($LNG['tech'][$id])) $names[$id] = $LNG['tech'][$id];
			}
			[$values, $seen, $coords] = self::readPastedSpy($pasted, $names);
			$values = array_intersect_key($values, array_flip(array_merge($allowed, [109,110,111,901,902,903])));
			if ($values) {
				$BattleArray[0][1] = $values;
				$battleBonus[0][1] = $readBonus($seen);
				if ($coords) [$target, $type] = [array_slice($coords, 0, 3), $coords[3]];
				$notice = $LNG['sim_tools']['pasted'];
			} else $notice = $LNG['sim_tools']['pasteNone'];
		} elseif ($spy || $coord !== '' || isset($_REQUEST['im'])) {
			$row = null;
			if ($spy) $row = SpyReportStore::findByIds($owner, [$spy])[0] ?? null;
			elseif (preg_match('/^\s*(\d+):(\d+):(\d+)\s*$/D', $coord, $m)) {
				$row = SpyReportStore::listBodyReports($owner, (int)$m[1], (int)$m[2], (int)$m[3], $type)[0] ?? null;
			}
			$values = HTTP::_GP('im', []);
			if ($row) {
				$sourceSpy = (int)$row['report_id'];
				$payload = SpyReportStore::decodePayload($row['payload']);
				$values = [];
				foreach ([900,100,200,400] as $group) {
					if (isset($payload[$group])) $values += $payload[$group];
					else $missing[$group] = true;
				}
				$target = [(int)$row['galaxy'], (int)$row['system'], (int)$row['planet']];
				$type = (int)$row['planet_type'];
				$notice = sprintf($LNG['bs_page']['spied'], $date($row['report_time']));
				$noticeName = (string)($row['target_username'] ?? '');
			} elseif (!$values) $notice = $LNG['sim_tools']['absent'];
			if (($row || $values) && empty($_POST['keepDefender'])) {
				$BattleArray[0][1] = array_map('intval', array_intersect_key($values,
					array_flip(array_merge($allowed, [109,110,111,901,902,903]))));
				$seen = $row ? SpyReportStore::combatBonus($payload) : (isset($_REQUEST['bonus']) ? (array) $_REQUEST['bonus'] : null);
				$battleBonus[0][1] = $readBonus((array) $seen);
				// Research seen without its bonuses: a report from before they were recorded.
				if ($seen === null && empty($missing[100])) $missing[SpyReportStore::COMBAT_BONUS] = true;
			}
		}
		$docked = !empty($_POST['docked']);
		$percentSlots = $real === null ? [] : [
			0 => array_keys($real['attacker']),
			1 => array_keys($real['defender']),
		];
		// What the spy report did not see, after its date.
		$unseen = array_values(array_intersect_key($LNG['bs_page']['unseen'], $missing));
		$this->assign(compact('missing','notice','noticeName','unseen','rid','percentSlots','docked','sourceSpy'));

		$this->tplObj->loadscript('battlesim.js');

		require_once 'includes/pages/game/ShowTechtreePage.class.php';
		$hiddenClasses = ShowTechtreePage::loadHiddenShipClasses();
		$visibleUnits = self::buildVisibleUnitLists(
			ShowTechtreePage::orderFleet($reslist['fleet']),
			$reslist['defense'],
			$requeriments,
			$USER,
			$resource,
			$hiddenClasses['containers'],
			$hiddenClasses['carried'],
			$BattleArray,
			(array) $pricelist,
			(array) ($requirementsAny ?? array()),
			Corsairs::hiddenElements()
		);
		// Units out of the season: listed when the fight holds some, else behind "Tous les vaisseaux".
		$present = self::presentIds($BattleArray);
		$fleetList = self::active($visibleUnits['fleet'], $present);
		$defensiveList = self::active($visibleUnits['defense'], $present);
		$offSeason = [];
		foreach (['fleet' => &$fleetList, 'defense' => &$defensiveList] as $group => &$list) {
			$extra = array_diff($group === 'fleet' ? ShowTechtreePage::orderFleet($reslist['fleet']) : $reslist['defense'], $list, self::active($reslist[$group]), Corsairs::hiddenElements());
			foreach ($extra as $id) $offSeason[(int)$id] = true;
			$list = array_values(array_merge($list, array_map('intval', $extra)));
		}
		unset($list);

		// Rows of the form: the ships by class in the game's order, then the units that cannot attack.
		$classes = $LNG['bs_page']['class'];
		$unitGroups = [];
		foreach ($fleetList as $id) {
			$class = ShowTechtreePage::listedShipClass($id, (array) $pricelist);
			if (isset($offSeason[$id])) continue;
			$last = array_key_last($unitGroups);
			if ($last === null || $unitGroups[$last]['class'] !== $class) {
				$unitGroups[] = ['class' => $class, 'label' => $classes[$class] ?? $LNG['sim_tools']['fleet'], 'static' => false, 'ids' => []];
				$last = array_key_last($unitGroups);
			}
			$unitGroups[$last]['ids'][] = $id;
		}
		// Units out of the season sit in one group, shown by the « Tous les vaisseaux » toggle.
		$offDefence = array_values(array_filter($defensiveList, fn($id) => isset($offSeason[$id])));
		$disabled = array_merge(array_values(array_filter($fleetList, fn($id) => isset($offSeason[$id]))), $offDefence);
		if ($disabled) $unitGroups[] = ['class' => -1, 'label' => $LNG['bs_page']['disabled'], 'static' => false, 'planetOnly' => array_fill_keys($offDefence, true), 'ids' => $disabled];
		$seasonDefence = array_diff($defensiveList, $offDefence);
		$orbital = array_values(array_intersect($seasonDefence, self::ORBITAL_SHIP_IDS));
		$defence = array_values(array_diff($seasonDefence, self::ORBITAL_SHIP_IDS));
		if ($orbital) $unitGroups[] = ['class' => 3, 'label' => $classes[3], 'static' => true, 'ids' => $orbital];
		if ($defence) $unitGroups[] = ['class' => 0, 'label' => $LNG['bs_page']['defense'], 'static' => true, 'ids' => $defence];

		$this->assign(array(
			'series' => $this->seriesData($target, $dock, $real),
			'old' => $old,
			'simRuns' => (int) $USER['sim_runs'],
			// The browser runs the S20 engine only.
			'legacyEngine' => CombatEngine::defineLevel() !== CombatEngine::LEVEL_S20,
			'menu' => self::MENU,
			'tool' => 'combat',
			'labels' => $LNG['sim_tools'],
			'target' => $target,
			'targetType' => $type,
			'Slots'			=> $Slots,
			'battleinput'	=> $BattleArray,
			'battlebonus'	=> $battleBonus,
			'battlecargo'	=> $battleCargo,
			'unitGroups'	=> $unitGroups,
			'offSeason'		=> $offSeason,
			'fleetList'		=> $fleetList,
			'defensiveList'	=> $defensiveList,
		));
		
		$this->display('page.battleSimulator.default.tpl');   
	}
}
