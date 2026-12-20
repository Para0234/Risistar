<?php

/**
 * A pause of the attacks between players, set by the staff (attack_pause_from, attack_pause_to: 0 and 0, none). Nothing
 * hostile sent by a player may land on another's planet or moon in that time: attacks, moon destruction, missiles.
 * The lairs stay open. Setting the pause turns back the fleets already flying that would land in it, but those that
 * arrive within attack_pause_recall hours, and the missiles.
 */
class AttackPause
{
	private const MISSIONS = array(1, 2, 9, 10);

	public static function stops(int $mission, array $targetPlanet, int $arrival): bool
	{
		$config = Config::get();
		return in_array($mission, self::MISSIONS, true)
			&& empty($targetPlanet['lair_tier'])
			&& $arrival >= (int) $config->attack_pause_from
			&& $arrival < (int) $config->attack_pause_to;
	}

	/** Retry the recall independently of the already saved pause. Only outward flights qualify. */
	public static function tryRecall(int $universe): bool
	{
		for ($attempt = 1; $attempt <= 3; $attempt++) {
			try {
				self::recall($universe);
				return true;
			} catch (Throwable $e) {
				error_log(sprintf('Attack pause, universe %d, recall attempt %d: %s', $universe, $attempt, $e->getMessage()));
				if ($attempt < 3) {
					usleep(100000 * $attempt);
				}
			}
		}
		return false;
	}

	/** Turns back what is already flying in $universe; each owner is told once. Returns the number of fleets. */
	public static function recall(int $universe): int
	{
		$config = Config::get($universe);
		$db = Database::get();
		$recalled = 0;
		$told = array();
		$db->beginTransaction();
		try {
			// The participants (2) before the leader (1), whose recall dissolves the group.
			$flights = $db->select('SELECT f.fleet_id, f.fleet_owner, u.lang FROM %%FLEETS%% f
				INNER JOIN %%PLANETS%% p ON p.id = f.fleet_end_id INNER JOIN %%USERS%% u ON u.id = f.fleet_owner
				WHERE f.fleet_universe = :universe AND f.fleet_mess = :outward AND f.fleet_mission IN (1, 2, 9) AND p.lair_tier = 0
				AND f.fleet_start_time >= :from AND f.fleet_start_time < :to AND f.fleet_start_time > :soon
				ORDER BY f.fleet_mission DESC, f.fleet_id;', array(
				':universe'	=> $universe,
				':outward'	=> FLEET_OUTWARD,
				':from'		=> (int) $config->attack_pause_from,
				':to'		=> (int) $config->attack_pause_to,
				':soon'		=> TIMESTAMP + 3600 * (int) $config->attack_pause_recall,
			));
			foreach ($flights as $flight) {
				$owner = (int) $flight['fleet_owner'];
				if (!FleetFunctions::SendFleetBack(array('id' => $owner), $flight['fleet_id'])) {
					// A player may already have recalled it. Retry only if it is still on its way.
					$pending = $db->selectSingle('SELECT fleet_id FROM %%FLEETS%% WHERE fleet_id = :id AND fleet_mess = :outward AND fleet_start_time > :now FOR UPDATE;',
						[':id' => $flight['fleet_id'], ':outward' => FLEET_OUTWARD, ':now' => TIMESTAMP]);
					if ($pending) {
						throw new RuntimeException('Recall refused for fleet '.(int) $flight['fleet_id']);
					}
					continue;
				}
				$recalled++;
				if (isset($told[$owner])) {
					continue;
				}
				$told[$owner] = true;
				$LNG = new Language($flight['lang']);
				$LNG->includeData(array('L18N', 'INGAME'));
				PlayerUtil::sendMessage($owner, 0, $LNG['fl_attack_pause_subject'], MessageKind::FLEET_TYPE, $LNG['fl_attack_pause_subject'],
					$LNG['fl_attack_pause_recall'], TIMESTAMP, null, 1, $universe);
			}
			$db->commit();
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
		return $recalled;
	}

	public static function message(array $USER, $LNG): string
	{
		$config = Config::get();
		return sprintf($LNG['fl_attack_pause'],
			_date($LNG['php_tdformat'], (int) $config->attack_pause_from, $USER['timezone']),
			_date($LNG['php_tdformat'], (int) $config->attack_pause_to, $USER['timezone']));
	}
}
