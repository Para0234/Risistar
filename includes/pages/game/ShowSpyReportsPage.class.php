<?php

class ShowSpyReportsPage extends AbstractGamePage
{
	public static $requireModule = MODULE_MESSAGES;

	function __construct()
	{
		parent::__construct();
	}

	function show(): void
	{
		global $USER;
		// Settings: 1 = card view (default), 0 = empire table. The table's own AJAX reloads stay on the table.
		if ((int) ($USER['spy_reports_view'] ?? 1) === 1) {
			$this->renderCards();
			return;
		}
		$this->renderTable($this->readFilters(), $this->readExtraIds());
	}

	function delete(): void
	{
		$reportId = HTTP::_GP('id', 0);
		$ownerId = $this->intelOwnerId();
		if ($reportId > 0 && $this->isConfirmedPost($ownerId)) {
			SpyReportStore::deleteById($ownerId, $reportId);
		}

		$filters = $this->readFilters();
		$extraIds = $this->readExtraIds();
		$extraIds = array_values(array_filter($extraIds, static function ($id) use ($reportId) {
			return (int) $id !== (int) $reportId;
		}));
		if (AJAX_REQUEST) {
			$this->renderTable($filters, $extraIds);
			return;
		}
		$this->redirectTo($this->pageUrl($filters, $extraIds, $extraIds === array()));
	}

	function deleteAll(): void
	{
		$ownerId = $this->intelOwnerId();
		if ($this->isConfirmedPost($ownerId)) {
			SpyReportStore::deleteByOwner($ownerId);
		}

		$filters = $this->readFilters();
		if (AJAX_REQUEST) {
			$this->renderTable($filters, array());
			return;
		}
		$this->redirectTo($this->pageUrl($filters, array(), true));
	}

	function deleteOld(): void
	{
		$ownerId = $this->intelOwnerId();
		if ($this->isConfirmedPost($ownerId)) {
			SpyReportStore::deleteOlderThan($ownerId, TIMESTAMP - 86400);
		}

		$filters = $this->readFilters();
		$extraIds = $this->readExtraIds();
		if (AJAX_REQUEST) {
			$this->renderTable($filters, $extraIds);
			return;
		}
		$this->redirectTo($this->pageUrl($filters, $extraIds, $extraIds === array()));
	}

	/** Cards sent per load (full rows of 2, 3, 4 or 5 cards): the page shows the first ones, scrolling down loads the next ones. */
	const CARDS_PER_LOAD = 60;
	/** Reports listed in a card's report menu ("N rapports"), newest first. */
	private const RECENT_REPORTS = 4;

	/**
	 * Card view: one card per spied body, showing its newest report. Only the first CARDS_PER_LOAD cards
	 * are in the page; the others come with mode=cards as the player scrolls.
	 */
	private function renderCards(): void
	{
		global $USER;

		$ownerId = $this->intelOwnerId();
		$filters = $this->readFilters();
		$newIdSet = array_fill_keys(SpyReportStore::unviewedIds($ownerId), true);
		if ($ownerId === (int) $USER['id']) {
			SpyReportStore::markAllViewed($ownerId);
			$this->assign(array(
				'spy_unseen' => 0,
			));
		}

		$list = $this->cardList($ownerId, $filters, '', $newIdSet);
		$newIds = array();
		foreach ($list['cards'] as $card) {
			if ($card['is_new']) {
				$newIds[] = $card['latest_id'];
			}
		}

		$sortDefault = $filters['sort'] === 'coords' ? 'asc' : 'desc';
		$this->assign(array(
			'cards'			=> array_slice($list['cards'], 0, self::CARDS_PER_LOAD),
			'moreCards'		=> count($list['cards']) > self::CARDS_PER_LOAD,
			'newIds'		=> $newIds,
			'filters'		=> $filters,
			'sortActive'	=> $filters['sort'] !== 'time' || $filters['order'] !== $sortDefault,
			'countAll'		=> $list['reports'],
			'countBodies'	=> count($list['cards']),
			'countNew'		=> count($newIds),
			'countOld'		=> $list['old'],
			'countOlder'	=> $list['reports'] - count($list['cards']),
			'isOwnIntel'	=> $ownerId === (int) $USER['id'],
			'intelUser'		=> $ownerId === (int) $USER['id'] ? 0 : $ownerId,
			'spyToken'		=> self::deleteToken(),
			'spyDeleteConfirm'	=> (int) ($USER['spy_delete_confirm'] ?? 1) === 1,
		));
		$this->display('page.spyReports.cards.tpl');
	}

	/**
	 * Card view (AJAX): the next cards for the current sort and search, from `offset`.
	 */
	function cards(): void
	{
		global $USER;
		$ownerId = $this->intelOwnerId();
		$offset = max(0, HTTP::_GP('offset', 0));
		$list = $this->cardList($ownerId, $this->readFilters(), HTTP::_GP('q', '', true), array());
		$reports = 0;
		foreach ($list['cards'] as $card) {
			$reports += $card['count'];
		}
		$this->assign(array(
			'cards'			=> array_slice($list['cards'], $offset, self::CARDS_PER_LOAD),
			'moreCards'		=> count($list['cards']) > $offset + self::CARDS_PER_LOAD,
			'matchBodies'	=> count($list['cards']),
			'matchReports'	=> $reports,
			'isOwnIntel'	=> $ownerId === (int) $USER['id'],
		));
		$this->display('page.spyReports.chunk.tpl');
	}

	/**
	 * Every body's card, matching `query` (player, planet name or coordinates), sorted by the filters.
	 *
	 * @param array<string, mixed> $filters
	 * @param array<int, bool> $newIdSet
	 * @return array{cards: list<array<string, mixed>>, reports: int, old: int}
	 */
	private function cardList(int $ownerId, array $filters, string $query, array $newIdSet): array
	{
		$rows = SpyReportStore::listAllByOwner($ownerId);
		$bodies = array();
		$old = 0;
		foreach ($rows as $row) {
			$bodies[$this->targetKey($row)][] = $row;
			if ((int) $row['report_time'] < TIMESTAMP - 86400) {
				$old++;
			}
		}

		// Only the newest report of each body is shown on its card: read the content of those, not of the history.
		$latestIds = array();
		foreach ($bodies as $history) {
			$latestIds[] = (int) $history[0]['report_id'];
		}
		$payloads = SpyReportStore::payloadsByIds($ownerId, $latestIds);

		$query = str_replace(array('[', ']'), '', mb_strtolower(trim($query)));
		$origin = $this->currentOrigin();
		$cards = array();
		foreach ($bodies as $history) {
			$history[0]['payload'] = $payloads[(int) $history[0]['report_id']] ?? '';
			$card = $this->cardData($history, $history[0], $origin, $newIdSet);
			if ($query === '' || mb_strpos($card['search'], $query) !== false) {
				$cards[] = $card;
			}
		}

		$sort = $filters['sort'];
		$direction = $filters['order'] === 'asc' ? 1 : -1;
		usort($cards, static function (array $a, array $b) use ($sort, $direction) {
			if ($sort === 'coords') {
				$cmp = ($a['sort_dist'] <=> $b['sort_dist']) ?: ($a['planet_type'] <=> $b['planet_type']);
			} else {
				$cmp = 0;
				if ($sort === 'resources') {
					$cmp = $a['sort_res'] <=> $b['sort_res'];
				} elseif ($sort === 'fleet' || $sort === 'defense') {
					if ($a[$sort]['seen'] !== $b[$sort]['seen']) {
						return $a[$sort]['seen'] ? -1 : 1;
					}
					$cmp = $a[$sort]['total'] <=> $b[$sort]['total'];
				}
				$cmp = $cmp ?: ($a['sort_time'] <=> $b['sort_time']) ?: ($a['latest_id'] <=> $b['latest_id']);
			}
			return $cmp * $direction;
		});

		return array('cards' => $cards, 'reports' => count($rows), 'old' => $old);
	}

	/**
	 * One body for the card view (AJAX): its card and its detail panel, showing report `id`.
	 */
	function body(): void
	{
		$this->renderBody($this->intelOwnerId(), HTTP::_GP('id', 0));
	}

	/**
	 * Card view: deletes one report, then sends the body back showing `view` (or its newest report).
	 */
	function deleteReport(): void
	{
		$ownerId = $this->intelOwnerId();
		$reportId = HTTP::_GP('id', 0);
		$viewId = HTTP::_GP('view', 0);
		$found = SpyReportStore::findByIds($ownerId, array($reportId));
		if (!$found || !$this->isConfirmedPost($ownerId)) {
			$this->renderBody($ownerId, $viewId);
			return;
		}
		$report = $found[0];
		SpyReportStore::deleteById($ownerId, $reportId);
		if ($viewId === $reportId || !SpyReportStore::findByIds($ownerId, array($viewId))) {
			$latest = $this->bodyReports($ownerId, $report);
			$viewId = $latest ? (int) $latest[0]['report_id'] : 0;
		}
		$this->renderBody($ownerId, $viewId);
	}

	/**
	 * Card view: deletes every report of one body (the card's cross).
	 */
	function deleteBody(): void
	{
		$ownerId = $this->intelOwnerId();
		$found = SpyReportStore::findByIds($ownerId, array(HTTP::_GP('id', 0)));
		if ($found && $this->isConfirmedPost($ownerId)) {
			$report = $found[0];
			SpyReportStore::deleteBody(
				$ownerId,
				(int) $report['galaxy'],
				(int) $report['system'],
				(int) $report['planet'],
				(int) $report['planet_type']
			);
		}
		if (AJAX_REQUEST) {
			$this->sendJSON(array('ok' => true));
		}
		$this->redirectTo($this->pageUrl($this->readFilters(), array()));
	}

	/**
	 * Purge that keeps the newest report of each body.
	 */
	function deleteOlder(): void
	{
		$ownerId = $this->intelOwnerId();
		if ($this->isConfirmedPost($ownerId)) {
			SpyReportStore::deleteAllButLatest($ownerId);
		}
		$this->redirectTo($this->pageUrl($this->readFilters(), array()));
	}

	private function renderBody(int $ownerId, int $reportId): void
	{
		global $LNG, $USER;
		$found = $reportId > 0 ? SpyReportStore::findByIds($ownerId, array($reportId)) : array();
		if (!$found) {
			$this->assign(array('card' => null, 'drawer' => null));
			$this->display('page.spyReports.body.tpl');
			return;
		}
		$shown = $found[0];
		$history = $this->bodyReports($ownerId, $shown);
		$card = $this->cardData($history, $shown, $this->currentOrigin(), array());
		$payload = SpyReportStore::decodePayload((string) $shown['payload']);

		$rows = array();
		foreach ($history as $index => $row) {
			$summary = SpyReportSummary::summarize(SpyReportStore::decodePayload((string) $row['payload']), $this->pricelist(), Config::get()->stat_settings);
			$rows[] = array(
				'id'		=> (int) $row['report_id'],
				'date'		=> _date($LNG['php_tdformat'], (int) $row['report_time'], $USER['timezone']),
				'age'		=> SpyReportSummary::age(TIMESTAMP - (int) $row['report_time'], $LNG),
				'metal'		=> $summary['resources'] !== null ? $summary['resources'][901] : null,
				'fleet'		=> $summary['fleet'] !== null ? $summary['fleet']['total'] : null,
				'defense'	=> $summary['defense'] !== null ? $summary['defense']['total'] : null,
				'chance'	=> (int) $row['target_chance'],
				'latest'	=> $index === 0,
				'view'		=> (int) $row['report_id'] === (int) $shown['report_id'] && $index !== 0,
			);
		}

		$this->assign(array(
			'card'		=> $card,
			'drawer'	=> array(
				'history'	=> $rows,
				'sections'	=> $this->detailSections($payload),
			),
			'isOwnIntel'	=> $ownerId === (int) $USER['id'],
		));
		$this->display('page.spyReports.body.tpl');
	}

	/**
	 * @param array<string, mixed> $report
	 * @return list<array<string, mixed>>
	 */
	private function bodyReports(int $ownerId, array $report): array
	{
		return SpyReportStore::listBodyReports(
			$ownerId,
			(int) $report['galaxy'],
			(int) $report['system'],
			(int) $report['planet'],
			(int) $report['planet_type']
		);
	}

	private function pricelist(): array
	{
		global $pricelist;
		return is_array($pricelist) ? $pricelist : array();
	}

	/**
	 * @param list<array<string, mixed>> $history reports of one body, newest first
	 * @param array<string, mixed> $shown the report the card shows
	 * @param array{0:int,1:int,2:int} $origin
	 * @param array<int, bool> $newIdSet
	 * @return array<string, mixed>
	 */
	private function cardData(array $history, array $shown, array $origin, array $newIdSet): array
	{
		global $LNG, $USER;
		$pricelist = $this->pricelist();
		$reportId = (int) $shown['report_id'];
		$latest = $history ? $history[0] : $shown;
		$payload = SpyReportStore::decodePayload((string) $shown['payload']);
		$summary = SpyReportSummary::summarize($payload, $pricelist, Config::get()->stat_settings);

		$units = array();
		foreach (array('fleet' => 200, 'defense' => 400) as $name => $classId) {
			$section = $summary[$name];
			$unit = array('seen' => $section !== null, 'total' => 0, 'top' => null);
			if ($section !== null) {
				$unit['total'] = $section['total'];
				if ($section['top'] > 0) {
					$unit['top'] = array(
						'id'	=> $section['top'],
						'name'	=> $LNG['tech'][$section['top']] ?? ('#' . $section['top']),
						'icon'	=> SpyReportSummary::classIcon($section['top'], $pricelist),
						'count'	=> $section['count'],
						'share'	=> (int) round($section['share'] * 100),
					);
				}
			}
			$units[$name] = $unit;
		}

		$simQuery = $this->simulatorQuery($payload, $shown);
		$isBattleSim = ENABLE_SIMULATOR_LINK == true && isModuleAvailable(MODULE_SIMULATOR);
		$name = (string) $shown['planet_name'];
		$username = (string) $shown['target_username'];
		$coords = (int) $shown['galaxy'] . ':' . (int) $shown['system'] . ':' . (int) $shown['planet'];

		// The card's report menu: the newest reports of the body, the shown one marked.
		$recent = array();
		foreach (array_slice($history, 0, self::RECENT_REPORTS) as $index => $row) {
			$recent[] = array(
				'id'		=> (int) $row['report_id'],
				'age'		=> SpyReportSummary::shortAge(TIMESTAMP - (int) $row['report_time'], $LNG),
				'date'		=> _date($LNG['php_tdformat'], (int) $row['report_time'], $USER['timezone']),
				'latest'	=> $index === 0,
				'shown'		=> (int) $row['report_id'] === $reportId,
			);
		}

		return array(
			'report_id'		=> $reportId,
			'latest_id'		=> (int) $latest['report_id'],
			'pinned'		=> $reportId !== (int) $latest['report_id'],
			'is_new'		=> isset($newIdSet[(int) $latest['report_id']]),
			'name'			=> $name,
			'username'		=> $username,
			'galaxy'		=> (int) $shown['galaxy'],
			'system'		=> (int) $shown['system'],
			'planet'		=> (int) $shown['planet'],
			'planet_type'	=> (int) $shown['planet_type'],
			'age'			=> SpyReportSummary::age(TIMESTAMP - (int) $shown['report_time'], $LNG),
			'date'			=> _date($LNG['php_tdformat'], (int) $shown['report_time'], $USER['timezone']),
			'chance'		=> (int) $shown['target_chance'],
			'destroyed'		=> (int) $shown['spy_destroyed'] === 1,
			'activity'		=> self::activityLabel($payload),
			'resources'		=> $summary['resources'],
			'fleet'			=> $units['fleet'],
			'defense'		=> $units['defense'],
			'count'			=> count($history),
			'recent'		=> $recent,
			'search'		=> mb_strtolower($name . ' ' . $username . ' ' . $coords),
			'sort_time'		=> (int) $latest['report_time'],
			'sort_dist'		=> self::reportDistance($origin, $shown),
			'sort_res'		=> (int) SpyReportStore::metalEquivalent($summary['resources'] ?? array()),
			'attack_url'	=> 'game.php?page=fleetTable&galaxy=' . (int) $shown['galaxy']
				. '&system=' . (int) $shown['system']
				. '&planet=' . (int) $shown['planet']
				. '&planettype=' . (int) $shown['planet_type']
				. '&target_mission=1',
			'sim_url'		=> $isBattleSim && $simQuery !== '' ? 'game.php?page=battleSimulator&' . $simQuery : '',
		);
	}

	/**
	 * Detail tables of one report: resources, fleet and defence (with points), buildings, research.
	 * A section the probes did not reach is marked unseen; elements at 0 are left out.
	 *
	 * @param array<int, array<int, int|float>> $payload
	 * @return list<array<string, mixed>>
	 */
	private function detailSections(array $payload): array
	{
		global $LNG, $reslist;
		$pricelist = $this->pricelist();
		$classMap = SpyReportStore::classElementMap($reslist);
		$labels = array(
			900	=> $LNG['spy_cards_resources'],
			200	=> $LNG['spy_cards_fleet'],
			400	=> $LNG['spy_cards_defense'],
			0	=> $LNG['spy_cards_buildings'],
			100	=> $LNG['spy_cards_research'],
		);
		$sections = array();
		foreach ($labels as $classId => $label) {
			$seen = array_key_exists($classId, $payload);
			$withPoints = $classId === 200 || $classId === 400;
			$rows = array();
			$total = 0.0;
			$bonus = $classId === 100 ? SpyReportStore::combatBonus($payload) : null;
			if ($seen) {
				$ids = $classId === 900 ? array(901, 902, 903, 911) : ($classMap[$classId] ?? array());
				foreach ($ids as $elementId) {
					$amount = $payload[$classId][$elementId] ?? 0;
					if ($amount == 0 && ($classId !== 900 || $elementId === 911) && empty($bonus[$elementId])) {
						continue;
					}
					$points = $withPoints ? $amount * SpyReportSummary::elementPoints($elementId, $pricelist, Config::get()->stat_settings) : 0;
					$total += $points;
					$rows[] = array(
						'id'		=> $elementId,
						'name'		=> $LNG['tech'][$elementId] ?? ('#' . $elementId),
						'amount'	=> $amount,
						'points'	=> $points,
						'image'		=> $classId === 900,
						'icon'		=> $withPoints ? SpyReportSummary::classIcon($elementId, $pricelist) : null,
						'bonus'		=> SpyReportStore::formatBonus($bonus[$elementId] ?? null),
						'total'		=> empty($bonus[$elementId]) ? '' : sprintf($LNG['spy_bonus_total'],
							SpyReportStore::formatBonus(SpyReportStore::levelBonus($elementId, $amount) + $bonus[$elementId])),
					);
				}
			}
			if ($classId === 200 && count($rows) > 1) {
				// The game's ship order.
				require_once ROOT_PATH . 'includes/pages/game/ShowTechtreePage.class.php';
				$position = array_flip(ShowTechtreePage::orderFleet(array_column($rows, 'id')));
				usort($rows, static function (array $a, array $b) use ($position): int {
					return $position[$a['id']] <=> $position[$b['id']];
				});
			}
			$sections[] = array(
				'class'		=> $classId,
				'label'		=> $label,
				'seen'		=> $seen,
				'points'	=> $withPoints,
				'total'		=> $total,
				'rows'		=> $rows,
				'empty'		=> $classId === 200 ? $LNG['spy_cards_no_fleet'] : ($classId === 400 ? $LNG['spy_cards_no_defense'] : $LNG['spy_cards_nothing']),
				'level'		=> $classId === 0 || $classId === 100,
				'flyTime'	=> $classId === 100 && $seen ? SpyReportStore::flyTime($payload) : '',
			);
		}
		return $sections;
	}

	/**
	 * @param array<string, mixed> $filters
	 * @param list<int> $extraIds
	 */
	private function renderTable(array $filters, array $extraIds): void
	{
		global $LNG, $USER, $reslist;

		$ownerId = $this->intelOwnerId();
		$latest = SpyReportStore::listLatestByTarget($ownerId, $filters);
		$reports = $this->visibleReports($ownerId, $filters, $extraIds, $latest);
		$newIds = SpyReportStore::unviewedIds($ownerId);
		$newIdSet = array_fill_keys($newIds, true);

		if ($ownerId === (int) $USER['id']) {
			SpyReportStore::markAllViewed($ownerId);
			$this->assign(array(
				'spy_unseen' => 0,
			));
		}

		// The history of every body shown, read in one query (newest first) instead of one query per body.
		$shown = array();
		foreach ($reports as $report) {
			$shown[$this->targetKey($report)] = true;
		}
		$history = array_fill_keys(array_keys($shown), array());
		if ($shown) {
			foreach (SpyReportStore::listAllByOwner($ownerId) as $row) {
				$key = $this->targetKey($row);
				if (isset($shown[$key])) {
					$history[$key][] = array('report_id' => $row['report_id'], 'report_time' => $row['report_time']);
				}
			}
		}

		// "Summarized spy reports" in the settings leaves out the rows that are 0 in every report.
		$summarized = (int) ($USER['spyMessagesMode'] ?? 0) === 1;
		$classMap = SpyReportStore::classElementMap($reslist);
		$classOrder = array(900, 200, 400, 0, 100);
		$payloads = array();
		foreach ($reports as $index => $report) {
			$payloads[$index] = SpyReportStore::decodePayload((string) $report['payload']);
		}

		$sections = array();
		foreach ($classOrder as $classId) {
			$visible = false;
			foreach ($payloads as $payload) {
				if (array_key_exists($classId, $payload)) {
					$visible = true;
					break;
				}
			}
			if (!$visible) {
				continue;
			}

			$rows = array();
			$elementIds = isset($classMap[$classId]) ? $classMap[$classId] : array();
			foreach ($elementIds as $elementId) {
				$values = $bonuses = $totals = array();
				$allZero = true;
				$anyPresent = false;
				foreach ($payloads as $payload) {
					$bonus = $classId === 100 ? (SpyReportStore::combatBonus($payload)[$elementId] ?? null) : null;
					$bonuses[] = SpyReportStore::formatBonus($bonus);
					$totals[] = $bonus ? sprintf($LNG['spy_bonus_total'], SpyReportStore::formatBonus(
						SpyReportStore::levelBonus($elementId, $payload[$classId][$elementId] ?? 0) + $bonus)) : '';
					if ($bonus) {
						$allZero = false;
					}
					if (!array_key_exists($classId, $payload)) {
						$values[] = null;
						continue;
					}
					$anyPresent = true;
					if (array_key_exists($elementId, $payload[$classId])) {
						$amount = $payload[$classId][$elementId];
						$values[] = $amount;
						if ($amount != 0) {
							$allZero = false;
						}
					} else {
						$values[] = 0;
					}
				}
				if (!$anyPresent || ($summarized && $allZero)) {
					continue;
				}
				$rows[] = array(
					'elementID'	=> $elementId,
					'values'	=> $values,
					'bonuses'	=> $bonuses,
					'totals'	=> $totals,
					'isZero'	=> $allZero,
				);
			}

			$flyTimes = $classId === 100 ? array_map(static fn($payload) => isset($payload[100]) ? SpyReportStore::flyTime($payload) : null, $payloads) : array();
			$sections[] = array(
				'classID'	=> $classId,
				'rows'		=> $rows,
				'flyTimes'	=> array_filter($flyTimes) ? $flyTimes : array(),
			);
		}

		$latestByTarget = array();
		foreach ($latest as $row) {
			$latestByTarget[$this->targetKey($row)] = (int) $row['report_id'];
		}

		$columns = array();
		$showSnapshotRow = false;
		foreach ($reports as $index => $report) {
			$key = $this->targetKey($report);
			$reportId = (int) $report['report_id'];
			$latestId = isset($latestByTarget[$key]) ? $latestByTarget[$key] : $reportId;
			$isExtra = $reportId !== $latestId;
			$simQuery = $this->simulatorQuery($payloads[$index], $report);
			$hideExtras = array_values(array_filter($extraIds, static function ($id) use ($reportId) {
				return (int) $id !== $reportId;
			}));
			$columnHistory = $this->formatHistory(
				isset($history[$key]) ? $history[$key] : array(),
				$reportId
			);
			if ($isExtra || count($columnHistory) > 1) {
				$showSnapshotRow = true;
			}
			$columns[] = array(
				'report_id'		=> $reportId,
				'latest_id'		=> $latestId,
				'target_key'	=> $key,
				'is_new'		=> isset($newIdSet[$reportId]),
				'is_extra'		=> $isExtra,
				'name'			=> $report['planet_name'],
				'username'		=> $report['target_username'],
				'galaxy'		=> (int) $report['galaxy'],
				'system'		=> (int) $report['system'],
				'planet'		=> (int) $report['planet'],
				'planet_type'	=> (int) $report['planet_type'],
				'time'			=> _date($LNG['php_tdformat'], (int) $report['report_time'], $USER['timezone']),
				'time_date'		=> _date($LNG['php_dateformat'], (int) $report['report_time'], $USER['timezone']),
				'time_clock'	=> _date($LNG['php_timeformat'], (int) $report['report_time'], $USER['timezone']),
				'spy_destroyed'	=> (int) $report['spy_destroyed'] === 1,
				'activity'		=> self::activityLabel($payloads[$index]),
				'counter_label'	=> sprintf($LNG['spy_counter'], (int) $report['target_chance']),
				'attack_url'	=> 'game.php?page=fleetTable&galaxy=' . (int) $report['galaxy']
					. '&system=' . (int) $report['system']
					. '&planet=' . (int) $report['planet']
					. '&planettype=' . (int) $report['planet_type']
					. '&target_mission=1',
				'sim_url'		=> $simQuery !== ''
					? 'game.php?page=battleSimulator&' . $simQuery
					: '',
				'hide_url'		=> $this->pageUrl($filters, $hideExtras, true),
				'history'		=> $columnHistory,
			);
		}

		$isBattleSim = ENABLE_SIMULATOR_LINK == true && isModuleAvailable(MODULE_SIMULATOR);

		$sortDefault = $filters['sort'] === 'coords' ? 'asc' : 'desc';
		$this->assign(array(
			'colspan'		=> count($columns) + 1,
			'columns'		=> $columns,
			'sections'		=> $sections,
			'showActivity'	=> array_filter(array_column($columns, 'activity')) !== array(),
			'filters'		=> $filters,
			'searchActive'	=> (int) $filters['galaxy'] > 0
				|| (int) $filters['planet_type'] > 0
				|| $filters['from_value'] !== ''
				|| $filters['to_value'] !== ''
				|| $filters['player'] !== '',
			'sortActive'	=> $filters['sort'] !== 'time' || $filters['order'] !== $sortDefault,
			'extraParam'	=> implode(',', $extraIds),
			'queryBase'		=> $this->filterQuery($filters, array()),
			'isBattleSim'	=> $isBattleSim,
			'isOwnIntel'	=> $ownerId === (int) $USER['id'],
			'showSnapshotRow'	=> $showSnapshotRow,
			'newReportIds'	=> $newIds,
			'spyToken'		=> self::deleteToken(),
			'spyDeleteConfirm'	=> (int) ($USER['spy_delete_confirm'] ?? 1) === 1,
		));

		if (AJAX_REQUEST) {
			$this->display('page.spyReports.table.tpl');
			return;
		}

		$this->display('page.spyReports.default.tpl');
	}

	/**
	 * @param array<string, mixed> $filters
	 * @param list<int> $extraIds
	 * @return list<array<string, mixed>>
	 */
	private function visibleReports(int $ownerId, array $filters, array $extraIds, array $latest): array
	{
		$byTarget = array();
		foreach ($latest as $row) {
			$byTarget[$this->targetKey($row)] = $row;
		}

		if ($extraIds) {
			foreach (SpyReportStore::findByIds($ownerId, $extraIds) as $row) {
				$byTarget[$this->targetKey($row)] = $row;
			}
		}

		$reports = array_values($byTarget);
		$sort = $filters['sort'];
		$direction = $filters['order'] === 'asc' ? 1 : -1;
		$origin = $this->currentOrigin();
		$values = array();
		if ($sort === 'resources') {
			foreach ($reports as $report) {
				$values[(int) $report['report_id']] = SpyReportStore::reportMetalEquivalent((string) $report['payload']);
			}
		} elseif ($sort === 'fleet' || $sort === 'defense') {
			$classId = $sort === 'fleet' ? 200 : 400;
			$prices = $this->pricelist();
			$settings = Config::get()->stat_settings;
			foreach ($reports as $report) {
				$payload = SpyReportStore::decodePayload((string) $report['payload']);
				$values[(int) $report['report_id']] = SpyReportSummary::sectionPoints($payload, $classId, $prices, $settings)['total'] ?? null;
			}
		}
		usort($reports, static function (array $a, array $b) use ($sort, $direction, $origin, $values) {
			if ($sort === 'coords') {
				$cmp = (self::reportDistance($origin, $a) <=> self::reportDistance($origin, $b))
					?: ((int) $a['planet_type'] <=> (int) $b['planet_type']);
			} else {
				$left = $values[(int) $a['report_id']] ?? null;
				$right = $values[(int) $b['report_id']] ?? null;
				if (($left === null) !== ($right === null)) {
					return $left === null ? 1 : -1;
				}
				$cmp = ($left <=> $right)
					?: ((int) $a['report_time'] <=> (int) $b['report_time'])
					?: ((int) $a['report_id'] <=> (int) $b['report_id']);
			}
			return $cmp * $direction;
		});

		return $reports;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readFilters(): array
	{
		$from = HTTP::_GP('from', '', true);
		$to = HTTP::_GP('to', '', true);
		$sort = HTTP::_GP('sort', 'time');
		if (!in_array($sort, array('coords', 'resources', 'fleet', 'defense'), true)) {
			$sort = 'time';
		}
		$defaultOrder = $sort === 'coords' ? 'asc' : 'desc';
		$userFilter = 0;
		global $USER;
		if ((int) $USER['authlevel'] >= AUTH_ADM) {
			$userFilter = HTTP::_GP('user', 0);
		}
		return array(
			'sort'			=> $sort,
			'order'			=> HTTP::_GP('order', $defaultOrder),
			'galaxy'		=> HTTP::_GP('galaxy', 0),
			'planet_type'	=> HTTP::_GP('planet_type', 0),
			'from'			=> $from !== '' ? strtotime($from . ' 00:00:00') : 0,
			'to'			=> $to !== '' ? strtotime($to . ' 23:59:59') : 0,
			'from_value'	=> $from,
			'to_value'		=> $to,
			'player'		=> HTTP::_GP('player', '', true),
			'user'			=> $userFilter,
		);
	}

	/**
	 * @return list<int>
	 */
	private function readExtraIds(): array
	{
		$raw = HTTP::_GP('extra', '', true);
		if ($raw === '') {
			return array();
		}
		$ids = array();
		foreach (explode(',', $raw) as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		return array_values($ids);
	}

	/**
	 * @param array<string, mixed> $filters
	 * @param list<int> $extraIds
	 */
	private function filterQuery(array $filters, array $extraIds): string
	{
		$params = array();
		if ($filters['sort'] !== 'time') {
			$params['sort'] = $filters['sort'];
		}
		$defaultOrder = $filters['sort'] === 'coords' ? 'asc' : 'desc';
		if ($filters['order'] !== $defaultOrder) {
			$params['order'] = $filters['order'];
		}
		if (!empty($filters['galaxy'])) {
			$params['galaxy'] = (int) $filters['galaxy'];
		}
		if (!empty($filters['planet_type'])) {
			$params['planet_type'] = (int) $filters['planet_type'];
		}
		if (!empty($filters['from_value'])) {
			$params['from'] = $filters['from_value'];
		}
		if (!empty($filters['to_value'])) {
			$params['to'] = $filters['to_value'];
		}
		if ($filters['player'] !== '') {
			$params['player'] = $filters['player'];
		}
		if (!empty($filters['user'])) {
			$params['user'] = (int) $filters['user'];
		}
		if ($extraIds) {
			$params['extra'] = implode(',', $extraIds);
		}
		return http_build_query($params);
	}

	/**
	 * @param array<string, mixed> $filters
	 * @param list<int> $extraIds
	 */
	private function pageUrl(array $filters, array $extraIds, bool $forceExtra = false): string
	{
		$query = $this->filterQuery($filters, $extraIds);
		if ($forceExtra && $extraIds === array() && strpos($query, 'extra=') === false) {
			$query .= ($query !== '' ? '&' : '') . 'extra=';
		}
		return 'game.php?page=spyReports' . ($query !== '' ? '&' . $query : '');
	}

	/**
	 * "Ne plus me demander" in the delete dialog: turns off the Options setting that asks before deleting.
	 */
	function skipDeleteConfirm(): void
	{
		global $USER;
		if ($this->isConfirmedPost((int) $USER['id'])) {
			Database::get()->update('UPDATE %%USERS%% SET spy_delete_confirm = 0 WHERE id = :id;', array(':id' => (int) $USER['id']));
		}
		$this->sendJSON(array('ok' => true));
	}

	/**
	 * Deleting changes the archive, so it needs a POST carrying the session token.
	 * A link or an image on another site cannot send it.
	 */
	private function isConfirmedPost(int $ownerId): bool
	{
		global $USER;
		$token = self::deleteToken();
		return $ownerId === (int) $USER['id']
			&& $_SERVER['REQUEST_METHOD'] === 'POST'
			&& $token !== ''
			&& is_string($_POST['token'] ?? null)
			&& hash_equals($token, $_POST['token']);
	}

	/**
	 * Bound to the session without showing the session id itself in the page.
	 */
	private static function deleteToken(): string
	{
		$sessionId = (string) session_id();
		return $sessionId !== '' ? hash_hmac('sha256', 'spyReports.delete', $sessionId) : '';
	}

	private function intelOwnerId(): int
	{
		global $USER;
		$self = (int) $USER['id'];
		if ((int) $USER['authlevel'] < AUTH_ADM) {
			return $self;
		}
		$other = HTTP::_GP('user', 0);
		return $other > 0 ? $other : $self;
	}

	/**
	 * @param list<array<string, mixed>> $rows
	 * @return list<array{id:int,label:string,selected:bool}>
	 */
	private function formatHistory(array $rows, int $currentId): array
	{
		global $LNG, $USER;
		$out = array();
		foreach ($rows as $row) {
			$id = (int) $row['report_id'];
			$out[] = array(
				'id'		=> $id,
				'label'		=> _date($LNG['php_tdformat'], (int) $row['report_time'], $USER['timezone']),
				'selected'	=> $id === $currentId,
			);
		}
		return $out;
	}

	/** "< 10 min" of the planet's activity, '' when the report does not tell. */
	private static function activityLabel(array $payload): string
	{
		global $LNG;
		$minutes = SpyReportStore::activity($payload);
		return $minutes === null ? '' : PlanetActivity::label($minutes, (string) Config::get()->activity_steps, $LNG);
	}

	private function targetKey(array $report): string
	{
		return $report['galaxy'] . ':' . $report['system'] . ':' . $report['planet'] . ':' . $report['planet_type'];
	}

	/**
	 * @return array{0:int,1:int,2:int}
	 */
	private function currentOrigin(): array
	{
		global $PLANET;
		if (!is_array($PLANET) || !isset($PLANET['galaxy'], $PLANET['system'], $PLANET['planet'])) {
			return array(1, 1, 1);
		}
		return array((int) $PLANET['galaxy'], (int) $PLANET['system'], (int) $PLANET['planet']);
	}

	/**
	 * @param array{0:int,1:int,2:int} $origin
	 * @param array<string, mixed> $report
	 */
	private static function reportDistance(array $origin, array $report): int
	{
		return (int) FleetFunctions::GetTargetDistance($origin, array(
			(int) $report['galaxy'],
			(int) $report['system'],
			(int) $report['planet'],
		));
	}

	/**
	 * @param array<int, array<int, int|float>> $payload
	 */
	private function simulatorQuery(array $payload, array $report): string
	{
		$parts = array();
		foreach ($payload as $classId => $elements) {
			if ($classId === SpyReportStore::COMBAT_BONUS || $classId === SpyReportStore::ACTIVITY || $classId === SpyReportStore::FLY_TIME) {
				continue;
			}
			foreach ($elements as $elementId => $amount) {
				$parts[] = 'im[' . (int) $elementId . ']=' . (int) $amount;
			}
		}
		foreach (SpyReportStore::combatBonus($payload) ?? array() as $elementId => $bonus) {
			$parts[] = 'bonus[' . $elementId . ']=' . $bonus;
		}
		if (!$parts) {
			return '';
		}
		$parts[] = 'spy=' . (int)$report['report_id'];
		$parts[] = 'galaxy=' . (int)$report['galaxy'];
		$parts[] = 'system=' . (int)$report['system'];
		$parts[] = 'planet=' . (int)$report['planet'];
		$parts[] = 'planettype=' . (int)$report['planet_type'];
		return implode('&', $parts);
	}
}
