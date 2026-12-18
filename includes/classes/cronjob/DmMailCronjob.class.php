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
//Ce cronjob est le cronjob qui permet de donner la MN X fois par jour.


require_once 'includes/classes/cronjob/CronjobTask.interface.php';


class DmMailCronjob implements CronjobTask
{
	/** Highest Boîte aux Lettres level (planets.post_mail is a tinyint unsigned). */
	const MAX_LEVEL = 255;

	/**
	 * One 23:00 round for one player, as [level, gauge, dark matter] after the round.
	 *
	 * The Boîte aux Lettres is a building of the home planet. Its gauge (users.post_mail_progress) holds
	 * the dark matter the player kept at the rounds of the current level, out of level x 100: each round
	 * adds what the player still has, up to the cap (a gift above it counts as one full round). A full
	 * gauge raises the box by one level and empties the gauge. Then the dark matter is set to 100 x the
	 * level, as before.
	 */
	/** Dark matter the box brings each night per level, which is also the size of its gauge. */
	const DM_PER_LEVEL = 100;

	/** post_mail_mode: the gauge fills with the dark matter kept (S20); a level only when all of it was kept (S19); a level every night. */
	const MODE_GAUGE = 0;
	const MODE_S19 = 1;
	const MODE_DAILY = 2;

	/** [mode, carry] of universe $universe; carry: in the gauge mode, what goes past a full gauge counts for the next one. */
	public static function rules($universe): array
	{
		$config = Config::get($universe);
		return array((int) $config->post_mail_mode, (bool) $config->post_mail_carry);
	}

	public static function hasGauge($universe): bool
	{
		return self::rules($universe)[0] === self::MODE_GAUGE;
	}

	/** The rule of the round as players read it, for the universe's mode (post_mail_rules). */
	public static function rulesText($LNG, $universe): string
	{
		list($mode, $carry) = self::rules($universe);
		$key = $mode === self::MODE_S19 ? 's19' : ($mode === self::MODE_DAILY ? 'daily' : ($carry ? 'carry' : 'gauge'));
		return isset($LNG['post_mail_rules'][$key]) ? $LNG['post_mail_rules'][$key] : '';
	}

	public static function amount(int $level): int
	{
		return $level * self::DM_PER_LEVEL;
	}

	/** Gauge of the current level, as array{progress: int, cap: int, percent: int}. */
	public static function gauge(int $level, int $progress): array
	{
		$cap		= self::amount(max(0, $level));
		$progress	= max(0, min($progress, $cap));
		return array('progress' => $progress, 'cap' => $cap, 'percent' => $cap > 0 ? (int) floor($progress * 100 / $cap) : 0);
	}

	public static function round(int $level, int $progress, $darkMatter, int $mode = self::MODE_GAUGE, bool $carry = false): array
	{
		$cap		= self::amount($level);
		$kept		= (int) min($cap, max(0, floor((float) $darkMatter)));

		if ($mode === self::MODE_DAILY) {
			$up			= true;
			$progress	= 0;
		} elseif ($mode === self::MODE_S19) {
			$up			= $darkMatter == $cap;
			$progress	= 0;
		} else {
			$progress	+= $kept;
			$up			= $progress >= $cap;
			if ($up) {
				$progress	= $carry ? $progress - $cap : 0;
			}
		}

		if ($up) {
			$level		= min(self::MAX_LEVEL, $level + 1);
		}

		return array($level, $progress, self::amount($level));
	}

	function run()
	{
		$db	= Database::get();

		// Read, then write each player's row: every value comes from the row as it was before the round.
		$db->beginTransaction();
		try {
			$sql	= 'SELECT u.id AS userId, u.universe, u.darkmatter, u.post_mail_progress, p.id AS planetId, p.post_mail
				FROM %%USERS%% u INNER JOIN %%PLANETS%% p ON p.id = u.id_planet
				WHERE p.post_mail >= 1 FOR UPDATE;';
			foreach ($db->select($sql) as $row) {
				list($mode, $carry) = self::rules($row['universe']);
				list($level, $progress, $darkMatter) = self::round((int) $row['post_mail'], (int) $row['post_mail_progress'], $row['darkmatter'], $mode, $carry);

				if ($level !== (int) $row['post_mail']) {
					$db->update('UPDATE %%PLANETS%% SET post_mail = :level WHERE id = :planetId;', array(
						':level'	=> $level,
						':planetId'	=> $row['planetId'],
					));
				}
				$db->update('UPDATE %%USERS%% SET darkmatter = :darkmatter, post_mail_progress = :progress WHERE id = :userId;', array(
					':darkmatter'	=> $darkMatter,
					':progress'		=> $progress,
					':userId'		=> $row['userId'],
				));
			}
			$db->commit();
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
        ClearCache();
	}
}
