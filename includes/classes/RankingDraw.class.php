<?php

/** A public cutoff on the overall player ranking, independent of in-game grants. */
final class RankingDraw
{
	// total_points is a DOUBLE. Keep the configured integer exactly representable.
	public const MAX_POINTS = 9007199254740991;

	public static function settings(string $points, string $date, string $today): ?array
	{
		if (!preg_match('/^[1-9][0-9]{0,15}$/D', $points) || (int) $points > self::MAX_POINTS
			|| !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
			|| !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || $date < $today) {
			return null;
		}

		return ['ranking_draw_points' => (int) $points, 'ranking_draw_date' => $date];
	}

	/** Null hides the draw. Zero shows only the date and minimum, with the cutoff on another page. */
	public static function marker(int $eligible, int $offset, int $rows): ?int
	{
		if ($eligible < 3 || !$rows) {
			return null;
		}
		$after = $eligible - $offset;
		return $after > 0 && $after <= $rows ? $after : 0;
	}
}
