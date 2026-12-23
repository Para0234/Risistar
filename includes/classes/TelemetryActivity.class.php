<?php

final class TelemetryActivity
{
	// Gaps are counted in buckets 5 % wide, so a second of network delay does not matter.
	public const GAP_STEP = 1.05;
	// Longer pauses are breaks, not part of a rhythm.
	public const MAX_GAP = 3600;

	/**
	 * Store first/last interaction timestamps, before adding the final minute. A third value is the
	 * connection: windows of one connection merge together, apart from the others.
	 */
	public static function merge(array $windows): array
	{
		usort($windows, static fn($a, $b) => $a[0] <=> $b[0]);
		$merged = [];
		$latest = [];
		foreach ($windows as $window) {
			[$first, $last] = $window;
			$connection = (string) ($window[2] ?? '');
			$index = $latest[$connection] ?? null;
			if ($index !== null && $first <= $merged[$index][1] + 300) {
				$merged[$index][1] = max($merged[$index][1], $last);
			} else {
				$latest[$connection] = count($merged);
				$merged[] = $connection === '' ? [$first, $last] : [$first, $last, $connection];
			}
		}
		return $merged;
	}

	/** Active periods of the account, all connections together. */
	public static function windows(array $daily): array
	{
		$windows = [];
		foreach ($daily as $row) {
			foreach (json_decode($row['windows'], true, 512, JSON_THROW_ON_ERROR) as $window) {
				$windows[] = [$window[0], $window[1]];
			}
		}
		return self::merge($windows);
	}

	/** Active periods of each connection: [first, last, connection]. Older days have none. */
	public static function connectionWindows(array $daily): array
	{
		$windows = [];
		foreach ($daily as $row) {
			foreach (json_decode($row['windows'], true, 512, JSON_THROW_ON_ERROR) as $window) {
				if (isset($window[2])) {
					$windows[] = $window;
				}
			}
		}
		return self::merge($windows);
	}

	/**
	 * A connection of one UTC day (address, forwarded address, client) as a short key. Keyed with the
	 * server salt, so the key does not give the address back once the network rows are removed.
	 */
	public static function connection(string $day, string $ip, string $forwarded, string $client): string
	{
		static $key = null;
		$key ??= (static function (): string {
			$salt = '';
			$file = (defined('ROOT_PATH') ? ROOT_PATH : '') . 'includes/config.php';
			if (is_file($file)) {
				require $file;
			}
			return (string) $salt;
		})();
		return substr(hash_hmac('sha256', $day . "\n" . $ip . "\n" . $forwarded . "\n" . $client, 'telemetry-connection' . $key), 0, 10);
	}

	/** Active periods cut to [from, until), also across midnight UTC. */
	public static function intervals(array $windows, int $from, int $until): array
	{
		$intervals = [];
		foreach ($windows as [$first, $last]) {
			$start = max($from, $first);
			$end = min($until, $last + 60);
			if ($start < $end) {
				$intervals[] = [$start, $end];
			}
		}
		return $intervals;
	}

	/** Active time in [from, until), in seconds. */
	public static function seconds(array $windows, int $from, int $until): int
	{
		$seconds = 0;
		foreach (self::intervals($windows, $from, $until) as [$start, $end]) {
			$seconds += $end - $start;
		}
		return $seconds;
	}

	/**
	 * Adds the gaps between these request times to the histogram. Returns it with the last time
	 * seen, and the shortest and longest wait before the requests of each hour (UTC).
	 */
	public static function addGaps(array $gaps, array $times, int $last): array
	{
		sort($times);
		$waits = [];
		foreach ($times as $at) {
			$gap = $at - $last;
			if ($last > 0 && $gap >= 1) {
				$hour = (int) gmdate('G', $at);
				$waits[$hour] = [min($waits[$hour][0] ?? $gap, $gap), max($waits[$hour][1] ?? $gap, $gap)];
				if ($gap < self::MAX_GAP) {
					$bucket = (int) round(log($gap) / log(self::GAP_STEP));
					$gaps[$bucket] = ($gaps[$bucket] ?? 0) + 1;
				}
			}
			$last = max($last, $at);
		}
		return [$gaps, $last, $waits];
	}

	/** Shortest of two waits, where 0 means no wait was seen. */
	public static function shortest(int $first, int $second): int
	{
		return $first && $second ? min($first, $second) : max($first, $second);
	}

	public static function gapSeconds(int $bucket): float
	{
		return self::GAP_STEP ** $bucket;
	}
}
