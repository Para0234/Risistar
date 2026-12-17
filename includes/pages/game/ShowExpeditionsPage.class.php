<?php

require_once 'includes/classes/class.MissionFunctions.php';
require_once 'includes/classes/missions/Mission.interface.php';
require_once 'includes/classes/missions/MissionCaseExpedition.class.php';
require_once 'includes/classes/SpyReportSummary.class.php';

class ShowExpeditionsPage extends AbstractGamePage
{
	public static $requireModule = MODULE_MESSAGES;
	private const PAGE_SIZE = 20;

	public function __construct()
	{
		parent::__construct();
	}

	public function show(): void
	{
		global $USER, $PLANET, $resource, $LNG;
		$owner = (int) $USER['id'];
		// Only the reports the player still has: older trips stay in the statistics.
		$count = ExpeditionLog::tripCount($owner, true);
		$pages = max(1, (int) ceil($count / self::PAGE_SIZE));
		$page = max(1, min($pages, HTTP::_GP('side', 1)));
		$reports = ExpeditionLog::trips($owner, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE, true);
		foreach ($reports as &$row) {
			$row['date'] = _date('d/m H:i', $row['ended_at'], $USER['timezone']);
			$ships = $row['ships_found'] - $row['ships_lost'];
			$row['ships'] = ($ships > 0 ? '+' : '').pretty_number($ships);
			$row['values'] = self::values(ExpeditionLog::amounts($row));
		}
		unset($row);

		$days = array_column(ExpeditionLog::days($owner), null, 'day');
		$periods = [];
		foreach ([7, 30, 0] as $length) {
			$periods[$length] = self::period($days, $length, $USER);
		}

		// Every section is player-specific, including the read action and the live timers.
		$this->tplObj->setCaching(Smarty::CACHING_OFF);
		$this->tplObj->loadscript('expeditions.js');
		$this->assign([
			'active' => self::fleets($USER),
			'slots' => FleetFunctions::getExpeditionLimit($USER),
			'periods' => $periods,
			'metalRate' => ExpeditionLog::metalRate($LNG['tech']),
			'reports' => $reports,
			'tripCount' => $count,
			'readCount' => self::readCount($owner),
			'side' => $page,
			'pages' => $pages,
			'readToken' => self::readToken(),
			'sector' => FleetFunctions::expeditionPosition(),
			// Without Astrophysics, what is missing; then the fleet page aimed at the unknown space of the current system,
			// as from the galaxy.
			'needsTech' => empty($USER[$resource[124]]) ? sprintf($LNG['fl_expedition_needs_tech'], $LNG['tech'][124]) : '',
			'launchUrl' => 'game.php?'.http_build_query(['page' => 'fleetTable', 'galaxy' => $PLANET['galaxy'],
				'system' => $PLANET['system'], 'planet' => FleetFunctions::expeditionPosition(), 'planettype' => 1,
				'target_mission' => 15]),
		]);
		$this->display('page.expeditions.default.tpl');
	}

	private static function readToken(): string
	{
		return session_id() === '' ? '' : hash_hmac('sha256', 'expeditions.read', session_id());
	}

	public function read(): void
	{
		global $USER;
		$token = self::readToken();
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $token === '' || !is_string($_POST['token'] ?? null)
			|| !hash_equals($token, $_POST['token'])) {
			$this->sendJSON(false);
		}

		$db = Database::get();
		$where = 'message_owner = :owner AND message_type = 15 AND message_deleted IS NULL';
		$params = [':owner' => (int) $USER['id']];
		$text = null;
		if (($_POST['all'] ?? '') !== '1') {
			$where .= ' AND message_id = :id';
			$params[':id'] = HTTP::_GP('id', 0);
			$text = $db->selectSingle('SELECT message_text FROM %%MESSAGES%% WHERE '.$where, $params, 'message_text');
			if (!$text) {
				$this->sendJSON(false);
			}
		}
		$db->update('UPDATE %%MESSAGES%% SET message_unread = 0 WHERE '.$where, $params);
		$unread = $db->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%%
			WHERE message_owner = :owner AND message_type = 15 AND message_deleted IS NULL AND message_unread = 1',
			[':owner' => $USER['id']], 'n');
		$this->sendJSON(['text' => $text, 'unread' => (int) $unread]);
	}

	/**
	 * Delete one report, or every report already read. The trip stays in the statistics. Follows the
	 * universe's message_delete_behavior like the Messages page (1 = kept hidden until the cleaner).
	 */
	public function delete(): void
	{
		global $USER;
		$token = self::readToken();
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $token === '' || !is_string($_POST['token'] ?? null)
			|| !hash_equals($token, $_POST['token'])) {
			$this->sendJSON(false);
		}

		$db = Database::get();
		$where = 'message_owner = :owner AND message_type = 15 AND message_deleted IS NULL';
		$params = [':owner' => (int) $USER['id']];
		if (($_POST['read'] ?? '') === '1') {
			$where .= ' AND message_unread = 0';
		} else {
			$where .= ' AND message_id = :id';
			$params[':id'] = HTTP::_GP('id', 0);
		}
		if (Config::get()->message_delete_behavior == 1) {
			$db->update('UPDATE %%MESSAGES%% SET message_deleted = :now, message_unread = 0 WHERE '.$where, $params + [':now' => TIMESTAMP]);
		} else {
			$db->delete('DELETE FROM %%MESSAGES%% WHERE '.$where, $params);
		}
		$this->sendJSON(['deleted' => (int) $db->rowCount()]);
	}

	/** Reports the player still has and already read: what "delete read reports" would take. */
	private static function readCount(int $owner): int
	{
		return (int) Database::get()->selectSingle('SELECT COUNT(*) AS n FROM %%MESSAGES%%
			WHERE message_owner = :owner AND message_type = 15 AND message_deleted IS NULL AND message_unread = 0',
			[':owner' => $owner], 'n');
	}

	private static function fleets(array $user): array
	{
		global $LNG, $pricelist;
		$db = Database::get();
		$rows = $db->select('SELECT f.*, l.outcome, m.message_id AS report
			FROM %%FLEETS%% f
			LEFT JOIN %%EXPEDITION_LOG%% l ON l.fleet_id = f.fleet_id AND l.owner = f.fleet_owner AND l.ended_at >= f.start_time
			LEFT JOIN %%MESSAGES%% m ON m.message_id = l.report_id AND m.message_owner = f.fleet_owner
				AND m.message_type = 15 AND m.message_deleted IS NULL
			WHERE f.fleet_owner = :owner AND f.fleet_mission = 15 ORDER BY f.fleet_end_time',
			[':owner' => $user['id']]);
		if (!$rows) {
			return [];
		}
		$classes = array_column($db->select('SELECT elementID, shipclass FROM %%VARS%% WHERE shipclass >= 1000'), 'shipclass', 'elementID');
		$active = [];
		foreach ($rows as $fleet) {
			$ships = FleetFunctions::unserialize($fleet['fleet_array']);
			$composition = [];
			foreach ($ships as $id => $n) {
				$composition[] = ['name' => $LNG['tech'][$id], 'count' => pretty_number($n),
					'icon' => SpyReportSummary::classIcon($id, $pricelist)];
			}
			$factor = getFactors($user, 'attack', $fleet['fleet_start_time']);
			$capacity = ExpeditionRules::cargoCapacity($ships, $pricelist, $classes, $factor['ShipStorage'] ?? 0);
			$cargo = $fleet['fleet_resource_metal'] + $fleet['fleet_resource_crystal']
				+ $fleet['fleet_resource_deuterium'] + $fleet['fleet_resource_darkmatter'];
			$back = $fleet['fleet_mess'] == FLEET_RETURN;
			$lines = [];
			$last = '';
			$point = null;
			if ($back) {
				$next = $fleet['fleet_end_time'];
				$status = sprintf($LNG['xp']['back'], _date('H:i', $next, $user['timezone']));
				$percent = 100;
				$last = $LNG['xp'][$fleet['outcome'] ?: 'returning'];
			} elseif ($fleet['fleet_mess'] == FLEET_HOLD) {
				$progress = MissionCaseExpedition::progress($fleet);
				$next = $progress['next'];
				$status = sprintf($LNG['xp']['hold'], $progress['played'], $progress['hours']);
				$percent = round(100 * $progress['played'] / max(1, $progress['hours']));
				$lines = $progress['lines'];
				$last = $lines ? strip_tags(end($lines)) : '';
			} else {
				$next = $fleet['fleet_start_time'];
				// Nothing is played on arrival: the journal counts down to the first hour of the hold.
				$point = MissionCaseExpedition::progress($fleet)['next'];
				$status = $LNG['xp']['out'];
				$percent = round(100 * (TIMESTAMP - $fleet['start_time']) / max(1, $next - $fleet['start_time']));
			}
			$active[] = [
				'id' => $fleet['fleet_id'], 'ships' => $composition,
				'sector' => sprintf('[%d:%d:%d]', $fleet['fleet_end_galaxy'], $fleet['fleet_end_system'], $fleet['fleet_end_planet']),
				'status' => $status, 'percent' => max(0, min(100, $percent)),
				'fill' => min(100, round(100 * $cargo / max(1, $capacity))),
				'cargo' => self::amount($cargo).' / '.self::amount($capacity),
				'lines' => $lines, 'last' => $last, 'back' => $back, 'report' => $fleet['report'],
				'remaining' => max(0, $next - TIMESTAMP),
				'point' => max(0, ($point ?? $next) - TIMESTAMP),
			];
		}
		return $active;
	}

	private static function amount(float $n): string
	{
		foreach ([1000000000000 => 'T', 1000000000 => 'G', 1000000 => 'M', 1000 => 'k'] as $scale => $unit) {
			if (abs($n) >= $scale) {
				return pretty_number($n / $scale, 1).' '.$unit;
			}
		}
		return pretty_number($n, $n == round($n) ? 0 : 2);
	}

	private static function signed(float $n): string
	{
		return ($n > 0 ? '+' : '').self::amount($n);
	}

	private static function values(array $amounts): array
	{
		$values = [];
		foreach (['metal', 'points'] as $unit) {
			$sent = self::convert($amounts['sent'], $unit);
			$net = self::convert($amounts['net'], $unit);
			$values[$unit] = [
				'net' => self::signed($net), 'sign' => $net <=> 0,
				'lost' => self::amount(-self::convert($amounts['lost'], $unit)),
				'rate' => $sent ? ($net > 0 ? '+' : '').pretty_number(100 * $net / $sent, 1).' %' : '—',
			];
		}
		return $values;
	}

	private static function convert(array $amounts, string $unit): float
	{
		return $unit === 'metal' ? ExpeditionLog::metalEquivalent($amounts)
			: ExpeditionLog::points($amounts, Config::get()->stat_settings);
	}

	private static function period(array $days, int $length, array $user): array
	{
		$today = new DateTimeImmutable('@'.TIMESTAMP);
		$today = $today->setTimezone(new DateTimeZone(date_default_timezone_get()))->setTime(0, 0);
		$start = $length ? $today->modify('-'.($length - 1).' days')
			: DateTimeImmutable::createFromFormat('!Ymd', (string) (array_key_first($days) ?? $today->format('Ymd')));
		$firstDay = (int) $start->format('Ymd');
		$rows = array_filter($days, static fn($day) => $day['day'] >= $firstDay);
		$total = ExpeditionLog::total($rows);
		$charts = [];
		foreach (['metal', 'points'] as $unit) {
			$bars = [];
			$max = 0;
			for ($date = $start; $date <= $today; $date = $date->modify('+1 day')) {
				$row = $rows[$date->format('Ymd')] ?? null;
				$value = $row ? self::convert(ExpeditionLog::amounts($row)['net'], $unit) : 0;
				$max = max($max, abs($value));
				$bars[] = ['date' => $date->format('d/m'), 'value' => $value, 'label' => self::signed($value)];
			}
			foreach ($bars as &$bar) {
				$bar['height'] = $max ? round(100 * abs($bar['value']) / $max, 2) : 0;
			}
			unset($bar);
			$charts[$unit] = $bars;
		}
		return ['total' => $total, 'values' => self::values($total), 'charts' => $charts,
			'found' => self::foundByClass(ExpeditionLog::foundShips($user['universe'], $firstDay, $user['id']))];
	}

	/** Ships found per class, most found first, each with its ships for the tooltip. */
	private static function foundByClass(array $ships): array
	{
		global $LNG, $pricelist;
		$classes = [];
		foreach ($ships as $shipId => $amount) {
			$icon = SpyReportSummary::classIcon((int) $shipId, $pricelist);
			$classes[$icon]['icon'] = $icon;
			$classes[$icon]['count'] = ($classes[$icon]['count'] ?? 0) + $amount;
			$classes[$icon]['ships'][] = htmlspecialchars(pretty_number($amount).' '.$LNG['tech'][$shipId], ENT_QUOTES, 'UTF-8');
		}
		uasort($classes, static fn($a, $b) => $b['count'] <=> $a['count']);
		return array_map(static fn($class) => ['icon' => $class['icon'], 'count' => $class['count'],
			'tip' => implode('<br>', $class['ships'])], array_values($classes));
	}
}
