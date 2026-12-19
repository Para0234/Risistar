<?php

/**
 * Last activity of a planet. The galaxy view shows it to everyone, or, with the universe setting activity_in_reports,
 * only the spy reports do, in steps of minutes (activity_steps).
 * Anything that updates the planet counts, a probe as well as its owner.
 */
class PlanetActivity
{
	public const DEFAULT_STEPS = '5,10,15,30,60';

	public static function inReports($universe = 0): bool
	{
		return (int) Config::get($universe)->activity_in_reports === 1;
	}

	/**
	 * Whole minutes between the last update of a planet or of its owner's moon there and $time. To be read before the
	 * spy mission updates the planet itself. Someone else's moon, or a moon on its way, says nothing about the owner.
	 */
	public static function minutesBefore(array $planet, int $time): int
	{
		$last = Database::get()->selectSingle('SELECT MAX(last_update) AS last FROM %%PLANETS%%
			WHERE universe = :universe AND galaxy = :galaxy AND `system` = :system AND planet = :planet
			AND id_owner = :owner AND abandoned_until = 0 AND moon_arrival <= :time;', array(
			':universe'	=> $planet['universe'],
			':galaxy'	=> $planet['galaxy'],
			':system'	=> $planet['system'],
			':planet'	=> $planet['planet'],
			':owner'	=> $planet['id_owner'],
			':time'		=> $time,
		), 'last');
		return max(0, (int) floor(($time - (int) $last) / 60));
	}

	/**
	 * "5, 10,15" as rising whole minutes, up to a day; empty when one of them is not.
	 *
	 * @return list<int>
	 */
	public static function steps(string $value): array
	{
		$steps = array();
		foreach (explode(',', $value) as $step) {
			$step = trim($step);
			if (!ctype_digit($step) || (int) $step < 1 || (int) $step > 1440) {
				return array();
			}
			$steps[(int) $step] = (int) $step;
		}
		sort($steps);
		return $steps;
	}

	/** "< 10 min", or "> 60 min" past the last step. */
	public static function label(int $minutes, string $steps, $LNG): string
	{
		$steps = self::steps($steps) ?: self::steps(self::DEFAULT_STEPS);
		foreach ($steps as $step) {
			if ($minutes < $step) {
				return sprintf($LNG['spy_activity_under'], $step);
			}
		}
		return sprintf($LNG['spy_activity_over'], end($steps));
	}
}
