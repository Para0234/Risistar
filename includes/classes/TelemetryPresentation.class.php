<?php

final class TelemetryPresentation
{
	private const DURATION_KEYS = ['active_seconds', 'largest_gap_seconds', 'shortest_wait', 'average_wait', 'longest_wait'];
	private const PERCENT_KEYS = ['share', 'allowance'];
	private const NUMBER_KEYS = ['metal', 'crystal', 'deuterium', 'remaining', 'unpaid', 'minimum', 'observations'];
	// JSON columns sort keys by length, so these are put back in reading order.
	private const ORDER = ['from', 'to', 'idle_hours', 'loads', 'per_hour', 'shortest_wait', 'average_wait', 'longest_wait'];

	/** Local time as a datetime-local field sends it. */
	public const MINUTE = 'Y-m-d\TH:i';

	public function __construct(private DateTimeZone $timezone)
	{
	}

	public function date(int $at): string
	{
		return $this->local($at)->format('d/m/Y H:i:s T');
	}

	/** Local day as the page asks for it. */
	public function day(int $at): string
	{
		return $this->local($at)->format('Y-m-d');
	}

	private function local(int $at): DateTimeImmutable
	{
		return (new DateTimeImmutable('@' . $at))->setTimezone($this->timezone);
	}

	public static function duration(int $seconds): string
	{
		global $LNG;
		$units = [86400 => $LNG['telemetry_duration_day'] ?? 'd', 3600 => 'h', 60 => 'min', 1 => 's'];
		$parts = [];
		foreach ($units as $unit => $label) {
			$value = intdiv($seconds, $unit);
			if ($value > 0) {
				$parts[] = $value . ' ' . $label;
			}
			$seconds %= $unit;
		}
		return $parts ? implode(' ', $parts) : '0 s';
	}

	public static function setting(string $key, $value): string
	{
		global $LNG;
		$definition = TelemetrySettings::definitions()[$key] ?? ['unit' => ''];
		if ($definition['unit'] === '0/1') {
			return $value ? $LNG['telemetry_on'] : $LNG['telemetry_off'];
		}
		if ($definition['unit'] === 'fraction') {
			return round($value * 100, 3) . ' %';
		}
		return trim($value . ' ' . TelemetrySettings::unitLabel($definition));
	}

	/** Daily average of $total over the period, counted from the day the account was created. */
	/**
	 * Average per day from the period start or the registration, whichever is later. That first day
	 * counts from that moment (a sign-up at the 16:00 opening counts 8 h); today counts as a whole day.
	 */
	public function dailyAverage(int $total, int $registered, int $from, int $to): int
	{
		$start = min($to, max($from, $registered));
		$first = $this->local($start)->setTime(0, 0);
		$today = $this->local($to)->setTime(0, 0);
		if ($first >= $today) {
			return $total;
		}
		$next = $first->modify('+1 day');
		$days = ($next->getTimestamp() - $start) / ($next->getTimestamp() - $first->getTimestamp())
			+ $next->diff($today)->days + 1;
		return (int) round($total / $days);
	}

	/** One row per local day, or per hour. */
	public function activity(array $daily, int $from, int $to, int $registered = 0, bool $hourly = false): array
	{
		$windows = TelemetryActivity::windows($daily);
		$days = [];
		$total = 0;
		$activeDays = 0;
		foreach ($this->steps($from, $to, $hourly) as $key => [$date, $dayStart, $dayEnd]) {
			$day = ['day' => $date->format($hourly ? 'H \h' : 'd/m/Y'), 'date' => $date->format('Y-m-d'), 'bars' => [], 'windows' => [], 'seconds' => 0];
			foreach (TelemetryActivity::intervals($windows, $dayStart, $dayEnd) as [$first, $last]) {
				$day['seconds'] += $last - $first;
				$day['windows'][] = [
					'from' => $this->local($first)->format(self::MINUTE),
					'to' => $this->local($last)->format(self::MINUTE),
					'range' => $this->local($first)->format('H:i:s') . ' – ' . $this->local($last)->format('H:i:s'),
					'duration' => self::duration($last - $first),
				];
				array_push($day['bars'], ...$this->bars($first, $last, $hourly ? 3600 : 86400));
			}
			$total += $day['seconds'];
			$activeDays += (int) ($day['seconds'] > 0);
			$day['duration'] = self::duration($day['seconds']);
			$days[$key] = $day;
		}
		$last = null;
		foreach ($windows as [, $at]) {
			if ($at >= $from && $at <= $to) {
				$last = max($last ?? 0, $at);
			}
		}
		$average = $this->dailyAverage($total, $registered, $from, $to);
		return [
			'days' => $hourly ? $days : array_reverse($days, true),
			'active_days' => $activeDays,
			'total_seconds' => $total,
			'total' => self::duration($total),
			'average_seconds' => $average,
			'average' => self::duration($average),
			'last_activity' => $last === null ? '—' : $this->date($last),
		];
	}

	/** Each local day, or hour, of the period: its start, then the part of it inside the period. */
	private function steps(int $from, int $to, bool $hourly): array
	{
		$steps = [];
		$end = $this->local($to);
		$next = $hourly ? '+1 hour' : '+1 day';
		for ($date = $this->local($from)->setTime(0, 0); $date <= $end; $date = $date->modify($next)) {
			$steps[$hourly ? $date->getTimestamp() : $date->format('Y-m-d')] =
				[$date, max($from, $date->getTimestamp()), min($to + 60, $date->modify($next)->getTimestamp())];
		}
		return $steps;
	}

	// Connection colours, in order of appearance; removed connections share the last one.
	public const CONNECTION_COLORS = ['#73cba6', '#6fa8ff', '#f2b84b', '#e57ab8', '#a98bff', '#4fd1d9', '#ff8a5c', '#c3d66b'];
	public const EXPIRED_COLOR = '#7d8b9c';

	/**
	 * Heatmap bars of each local day, or hour, coloured by connection, striped where connections overlap.
	 * $network lists the connections still kept (day, ip, forwarded_ip, client); $colors gives each
	 * connection label its colour and is shared by the accounts shown together, so a shared one matches.
	 */
	public function connectionDays(array $daily, array $network, int $from, int $to, array &$colors, bool $hourly = false): array
	{
		$labels = self::connectionLabels($network);
		$windows = TelemetryActivity::connectionWindows($daily);
		$days = [];
		foreach ($this->steps($from, $to, $hourly) as $key => [, $dayStart, $dayEnd]) {
			$pieces = [];
			$cuts = [];
			foreach ($windows as [$first, $last, $tag]) {
				foreach (TelemetryActivity::intervals([[$first, $last]], $dayStart, $dayEnd) as [$start, $stop]) {
					$pieces[] = [$start, $stop, $labels[$tag] ?? ''];
					$cuts[$start] = $cuts[$stop] = true;
				}
			}
			ksort($cuts);
			$cuts = array_keys($cuts);
			$spans = [];
			for ($i = 0; $i + 1 < count($cuts); $i++) {
				$names = [];
				foreach ($pieces as [$start, $stop, $label]) {
					if ($start < $cuts[$i + 1] && $stop > $cuts[$i]) {
						$names[$label] = true;
					}
				}
				if (!$names) {
					continue;
				}
				$names = array_keys($names);
				sort($names);
				$previous = count($spans) - 1;
				if ($previous >= 0 && $spans[$previous]['to'] === $cuts[$i] && $spans[$previous]['names'] === $names) {
					$spans[$previous]['to'] = $cuts[$i + 1];
				} else {
					$spans[] = ['from' => $cuts[$i], 'to' => $cuts[$i + 1], 'names' => $names];
				}
			}
			$bars = [];
			foreach ($spans as $span) {
				$paints = [];
				foreach ($span['names'] as $name) {
					$paints[] = self::connectionColor($name, $colors);
				}
				$title = implode(', ', array_map(fn($name) => $name === '' ? $GLOBALS['LNG']['telemetry_ui_connection_expired'] : $name, $span['names']));
				foreach ($this->bars($span['from'], $span['to'], $hourly ? 3600 : 86400) as $bar) {
					$bars[] = $bar + ['paint' => self::paint($paints), 'colors' => $paints, 'title' => $bar['date'] . ' · ' . $title];
				}
			}
			$days[$key] = $bars;
		}
		return $days;
	}

	/** Legend of the connections coloured so far. */
	public static function connectionLegend(array $colors): array
	{
		global $LNG;
		$legend = [];
		foreach ($colors as $name => $color) {
			$legend[] = ['label' => $name === '' ? $LNG['telemetry_ui_connection_expired'] : (string) $name, 'paint' => self::paint([$color])];
		}
		return $legend;
	}

	private static function connectionColor(string $name, array &$colors): string
	{
		if (!isset($colors[$name])) {
			$used = count(array_filter($colors, static fn($color) => $color !== self::EXPIRED_COLOR));
			$colors[$name] = $name === '' ? self::EXPIRED_COLOR : self::CONNECTION_COLORS[$used % count(self::CONNECTION_COLORS)];
		}
		return $colors[$name];
	}

	/** One colour, or diagonal stripes of several. */
	private static function paint(array $colors): string
	{
		if (count($colors) === 1) {
			return 'background:' . $colors[0];
		}
		$stops = [];
		foreach ($colors as $i => $color) {
			$stops[] = $color . ' ' . (4 * $i) . 'px ' . (4 * ($i + 1)) . 'px';
		}
		return 'background:repeating-linear-gradient(135deg,' . implode(',', $stops) . ')';
	}

	/** Label of each connection key still kept. */
	public static function connectionLabels(array $network): array
	{
		$labels = [];
		foreach ($network as $row) {
			$tag = TelemetryActivity::connection($row['day'], (string) $row['ip'], (string) $row['forwarded_ip'], (string) $row['client']);
			$labels[$tag] = self::connectionLabel($row);
		}
		return $labels;
	}

	private static function connectionLabel(array $row): string
	{
		$client = $row['client'] === null || $row['client'] === '' ? '—' : self::client((string) $row['client']);
		$ip = $row['ip'] === null || $row['ip'] === '' ? '—' : $row['ip'];
		return $client . ' · ' . $ip . (empty($row['forwarded_ip']) ? '' : ' → ' . $row['forwarded_ip']);
	}

	/** Heatmap bars as percentages of the local day or hour ($unit seconds), split at clock changes. */
	private function bars(int $first, int $last, int $unit): array
	{
		$period = [
			'date' => $this->date($first) . ' – ' . $this->date($last),
			'from' => $this->local($first)->format(self::MINUTE),
			'to' => $this->local($last)->format(self::MINUTE),
		];
		$stops = array_column($this->timezone->getTransitions($first, $last) ?: [], 'ts');
		$stops[] = $last;
		$bars = [];
		$at = $first;
		foreach ($stops as $stop) {
			if ($stop <= $at) {
				continue;
			}
			$local = $this->local($at);
			$secondOfDay = (int) $local->format('G') * 3600 + (int) $local->format('i') * 60 + (int) $local->format('s');
			$bars[] = ['start' => $secondOfDay % $unit / $unit * 100, 'width' => ($stop - $at) / $unit * 100] + $period;
			$at = $stop;
		}
		return $bars;
	}

	/** Game pages by their menu name; pages outside the menu have their own label. */
	private const PAGE_MENU = [
		'overview' => 'lm_overview', 'imperium' => 'lm_empire', 'spyreports' => 'lm_spy_reports',
		'research' => 'lm_research', 'buildings' => 'lm_buildings', 'shipyard' => 'lm_shipshard',
		'fleettable' => 'lm_fleet', 'resources' => 'lm_resources', 'techtree' => 'lm_technology',
		'achievements' => 'lm_achievements', 'officier' => 'lm_officiers', 'trader' => 'lm_trader',
		'fleetdealer' => 'lm_fleettrader', 'galaxy' => 'lm_galaxy', 'expeditions' => 'lm_expeditions',
		'alliance' => 'lm_alliance', 'statistics' => 'lm_statistics', 'records' => 'lm_records',
		'battlehall' => 'lm_topkb', 'banlist' => 'lm_banned', 'battlesimulator' => 'lm_battlesim',
		'messages' => 'lm_messages', 'buddylist' => 'lm_buddylist', 'board' => 'lm_forums',
		'chat' => 'lm_chat', 'settings' => 'lm_options', 'questions' => 'lm_faq', 'ticket' => 'lm_support',
		'notes' => 'lm_notes', 'changelog' => 'lm_changelog', 'playercard' => 'lm_playercard',
		'information' => 'lm_info', 'logout' => 'lm_logout',
	];

	public static function page(string $page): string
	{
		global $LNG;
		return $LNG['telemetry_page_' . $page] ?? $LNG[self::PAGE_MENU[$page] ?? ''] ?? $page;
	}

	public static function label(string $key): string
	{
		global $LNG;
		if (str_starts_with($key, 'pushing.')) {
			$key = 'pushing';
		}
		return $LNG['telemetry_label_' . str_replace('.', '_', $key)]
			?? TelemetrySettings::definitions()[$key]['label']
			?? $key;
	}

	public static function explanation(string $kind): string
	{
		global $LNG;
		return $LNG['telemetry_explain_' . explode('.', $kind)[0]];
	}

	public function exchange(array $metrics): ?array
	{
		global $LNG;
		if (!isset($metrics['sent'], $metrics['balance'])) {
			return null;
		}
		$totals = [[$LNG['telemetry_sent'], $metrics['sent']], [$LNG['telemetry_returned'], $metrics['returned'] ?? []]];
		$lifetime = $metrics['lifetime'] ?? null;
		if ($lifetime) {
			$totals[] = [self::label('lifetime') . ' / ' . self::label('sent'), $lifetime['sent']];
			$totals[] = [self::label('lifetime') . ' / ' . self::label('returned'), $lifetime['returned']];
		}
		$resources = [];
		foreach ($totals as [$label, $values]) {
			$row = ['label' => $label];
			foreach (['metal', 'crystal', 'deuterium'] as $resource) {
				$row[$resource] = pretty_number($values[$resource] ?? 0);
			}
			$resources[] = $row;
		}
		$equivalent = $LNG['telemetry_equivalent'];
		$exchange = [
			'sender' => (int) $metrics['sender'],
			'recipient' => (int) $metrics['recipient'],
			'resources' => $resources,
			'summary' => [
				['label' => $LNG['telemetry_unpaid_benefit'], 'value' => pretty_number($metrics['balance']['remaining']) . $equivalent],
				['label' => $LNG['telemetry_threshold'], 'value' => pretty_number($metrics['minimum']) . $equivalent],
				['label' => $LNG['telemetry_allowance'], 'value' => round($metrics['allowance'] * 100, 3) . ' %'],
				['label' => $LNG['telemetry_rate'], 'value' => self::rates($metrics['allowed_rates'])],
				['label' => $LNG['telemetry_deadline'], 'value' => $this->date((int) $metrics['deadline'])],
			],
		];
		if ($lifetime) {
			foreach (['deliveries', 'returned_deliveries', 'since'] as $key) {
				$exchange['summary'][] = ['label' => self::label('lifetime') . ' / ' . self::label($key), 'value' => $this->value($key, $lifetime[$key])];
			}
		}
		return $exchange;
	}

	private static function rates(array $rates): string
	{
		return implode(' – ', array_map(static fn($rate) => implode(':', $rate), $rates));
	}

	/** Turns nested metrics into label/value rows, e.g. "Sent / Metal". */
	public function rows(array $data, string $prefix = ''): array
	{
		global $LNG;
		$order = array_flip(self::ORDER);
		uksort($data, static fn($a, $b) => ($order[$a] ?? count($order)) <=> ($order[$b] ?? count($order)));
		$rows = [];
		foreach ($data as $key => $value) {
			// Combat details are already in the timeline.
			if ($key === 'combat_context') {
				continue;
			}
			$label = is_int($key) ? (string) ($key + 1) : self::label($key);
			if ($prefix !== '') {
				$label = $prefix . ' / ' . $label;
			}
			if ($key === 'windows') {
				foreach ($value as [$first, $last]) {
					$rows[] = ['label' => $label, 'value' => $this->date($first) . ' – ' . $this->date($last)];
				}
			} elseif ($key === 'seconds' && is_array($value)) {
				$rows[] = ['label' => $label, 'value' => implode(' → ', array_map([self::class, 'duration'], $value))];
			} elseif ($key === 'per_hour') {
				$rows[] = ['label' => $label, 'value' => implode(' · ', $value)];
			} elseif ($key === 'allowed_rates') {
				$rows[] = ['label' => $label, 'value' => self::rates($value)];
			} elseif ($key === 'ships') {
				foreach ($value as $ship => $count) {
					$rows[] = ['label' => $label . ' / ' . ($LNG['tech'][$ship] ?? $ship), 'value' => pretty_number($count)];
				}
			} elseif (is_array($value)) {
				$rows = array_merge($rows, $this->rows($value, $label));
			} else {
				$rows[] = ['label' => $label, 'value' => $this->value($key, $value)];
			}
		}
		return $rows;
	}

	private function value($key, $value)
	{
		global $LNG;
		if ($value === null) {
			return '—';
		}
		if (in_array($key, ['deadline', 'since', 'from', 'to'], true)) {
			return $value ? $this->date((int) $value) : '—';
		}
		if (!is_numeric($value)) {
			return $value;
		}
		if (in_array($key, self::DURATION_KEYS, true)) {
			return self::duration((int) $value);
		}
		if (in_array($key, self::PERCENT_KEYS, true)) {
			return round($value * 100, 3) . ' %';
		}
		if (in_array($key, self::NUMBER_KEYS, true)) {
			return pretty_number($value);
		}
		return is_float($value) ? round($value, 3) : $value;
	}

	public function timeline(array $events): array
	{
		usort($events, static fn($a, $b) => $a['at'] <=> $b['at']);
		foreach ($events as &$event) {
			$event['date'] = $this->date((int) $event['at']);
			$event['label'] = self::label($event['kind'] ?? 'availability');
			$data = $event['data'] ?? array_intersect_key($event, array_flip(self::DURATION_KEYS));
			$event['details'] = $this->rows($data);
		}
		return $events;
	}

	/** Client profiles are stored as codes, e.g. "Firefox · other · desktop". */
	public function actionLine(array $row, ?array $fleet): string
	{
		global $LNG;
		$kind = $row['kind'];
		$family = TelemetryStore::ACTIONS[$kind][1] ?? '';
		$isView = $family === TelemetryStore::VIEWS;
		$parts = [$isView ? self::page($kind === 'galaxy.view' ? 'galaxy' : (string) $row['data']) : $LNG['telemetry_action_' . $kind] ?? $kind];
		$element = $row['element'];
		$name = static fn($id) => $LNG['tech'][$id] ?? '#' . $id;
		$quantity = static fn($id, $amount) => pretty_number($amount, floor($amount) == $amount ? 0 : 2) . ' ' . $name($id);
		if ($row['ref']) {
			$parts[] = '#' . $row['ref'];
		}
		if ($fleet) {
			$element = $fleet['fleet_mission'];
			$parts[] = sprintf('[%d:%d:%d] → [%d:%d:%d]', $fleet['fleet_start_galaxy'], $fleet['fleet_start_system'],
				$fleet['fleet_start_planet'], $fleet['fleet_end_galaxy'], $fleet['fleet_end_system'], $fleet['fleet_end_planet']);
			foreach (FleetFunctions::unserialize($fleet['fleet_array']) as $id => $count) {
				$parts[] = $quantity($id, $count);
			}
			foreach ([901 => 'metal', 902 => 'crystal', 903 => 'deuterium'] as $id => $resource) {
				if ($amount = $fleet['fleet_resource_' . $resource]) {
					$parts[] = $quantity($id, $amount);
				}
			}
		} elseif ($row['planet']) {
			$parts[] = $row['place'] ?? ($LNG['telemetry_planet'] ?? '') . ' #' . $row['planet'];
		}
		if ($isView) {
			if (isset($LNG['telemetry_action_' . $kind])) {
				$parts[] = sprintf($LNG['telemetry_action_' . $kind], $row['data']);
			}
		} elseif ($family === 'fleet' && $element) {
			$parts[] = $LNG['type_mission_' . $element] ?? '#' . $element;
		} elseif ($kind === 'trade.exchange') {
			[$received, $cost] = json_decode($row['data'], true);
			$parts[] = '−' . $quantity($element, $row['amount']);
			foreach ($received as $id => $amount) {
				$parts[] = '+' . $quantity($id, $amount);
			}
			$parts[] = '−' . $quantity(921, $cost);
		} elseif ($family === 'dm') {
			$parts[] = $name($element);
			$parts[] = '−' . $quantity(921, $row['amount']);
		} elseif ($family === 'buildings' || $family === 'research') {
			$parts[] = $name($element) . ' ' . ($LNG['telemetry_level'] ?? '') . ' ' . $row['amount'];
		} elseif ($kind === 'account.username') {
			$parts[] = $row['data'];
		} elseif ($kind === 'login') {
			if (isset($row['connection'])) {
				$parts[] = $row['connection'];
			}
		} elseif ($kind === 'alliance.propose') {
			$parts[] = $LNG['al_diplo_level'][$element] ?? '#' . $element;
		} elseif ($row['amount']) {
			$parts[] = $element ? $quantity($element, $row['amount']) : pretty_number($row['amount']);
		}
		return implode(' · ', $parts);
	}

	public static function client(string $client): string
	{
		global $LNG;
		if (str_starts_with($client, PlayerTelemetry::RAW_CLIENT)) {
			return sprintf($LNG['telemetry_client_raw'], substr($client, strlen(PlayerTelemetry::RAW_CLIENT)));
		}
		$parts = explode(' · ', $client);
		foreach ($parts as &$part) {
			$part = $LNG['telemetry_client_' . $part] ?? $part;
		}
		return implode(' · ', $parts);
	}
}
