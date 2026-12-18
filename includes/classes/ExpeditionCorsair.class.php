<?php

require_once __DIR__.'/ExpeditionPirateFleet.class.php';

/**
 * The Corsair in expeditions: a rare pirate encounter is the Corsair account's own Corvettes corsaires, fought with
 * its current technologies and bonuses. It never takes a ransom. The fleet is virtual: the account loses and gains
 * nothing, it only receives the combat report.
 */
class ExpeditionCorsair
{
	const SHIP = 280;
	// Half the time 20 to 50 % of the expedition fleet's value, half the time 50 to 100 %. Corvettes hit about five times
	// harder per resource than the other hulls: past 30 % a light fleet is usually wiped.
	const SIZE_BANDS = array(array(20, 50), array(50, 100));

	/** Whether this pirate encounter is the Corsair: corsair_pct percent of the encounters. */
	public static function rolled(array $cfg, $rand = null)
	{
		$percent = (float) ($cfg['corsair_pct'] ?? 0);
		if ($percent <= 0) {
			return false;
		}
		$rand = $rand === null ? 'random_int' : $rand;
		return $rand(1, 10000) <= (int) round($percent * 100);
	}

	/** The Corsair fleet's size in percent of the expedition fleet's value. */
	public static function rollSize($rand = null)
	{
		$rand = $rand === null ? 'random_int' : $rand;
		list($from, $to) = self::SIZE_BANDS[$rand(0, count(self::SIZE_BANDS) - 1)];
		return $rand($from, $to);
	}

	/** Corvettes corsaires worth $percent of the fleet's value (at least one). */
	public static function fleet(array $unpackedFleet, array $pricelist, $percent, $rand = null)
	{
		$cost = array_sum(array_intersect_key($pricelist[self::SHIP]['cost'], array(901 => 1, 902 => 1, 903 => 1)));
		$budget = ExpeditionPirateFleet::fleetValue($unpackedFleet, $pricelist) * $percent / 100;
		return array(self::SHIP => max(1, ExpeditionPirateFleet::roundAtRandom($budget / $cost, $rand)));
	}

	/** The Corsair account that sails in expeditions, or null when there is none or the module is off. */
	public static function account($universe)
	{
		require_once __DIR__.'/Corsairs.class.php';
		if (!Corsairs::enabled($universe)) {
			return null;
		}
		$user = Database::get()->selectSingle('SELECT * FROM %%USERS%%
			WHERE universe = :universe AND is_corsair = 1 AND class_corsair = 1 ORDER BY id LIMIT 1;',
			array(':universe' => $universe));
		return $user ?: null;
	}
}
