<?php

class Corsairs
{
	/** Corvette corsaire and the Corsair class, tied to the module. */
	public const ELEMENTS = [280, 667];

	/** Elements the lists leave out while the module is off. Corvettes already built keep flying. */
	public static function hiddenElements($universe = 0): array
	{
		return self::enabled($universe) ? [] : self::ELEMENTS;
	}

	// isModuleAvailable() lets staff through, so read the flag directly.
	public static function enabled($universe = 0): bool
	{
		$modules = explode(';', Config::get($universe)->moduls);
		return ($modules[MODULE_CORSAIRS] ?? 1) == 1;
	}

	/** The account holds the Corsair class and the module is on. */
	public static function hasClass(array $user): bool
	{
		return ($user['class_corsair'] ?? 0) == 1 && self::enabled($user['universe'] ?? 0);
	}

	/**
	 * A Corsair account (Onchbot) named $name: a player's home planet, the non-player status and the Corsair class,
	 * at the home position of the reserved systems, the centre first. It has no password until the staff sets one.
	 * Returns its coordinates. Throws a DomainException with a text key.
	 */
	public static function createAccount($universe, $name): array
	{
		global $LNG;
		if (!self::enabled($universe)) {
			throw new DomainException('lairs_module_off');
		}
		$name = trim((string) $name);
		if ($name === '' || !PlayerUtil::isNameValid($name)) {
			throw new DomainException('cs_bad_name');
		}
		$db = Database::get();
		if ($db->selectSingle('SELECT id FROM %%USERS%% WHERE universe = :universe AND username = :name;',
			[':universe' => $universe, ':name' => $name])) {
			throw new DomainException('cs_name_taken');
		}
		require_once __DIR__.'/PlayerPlacement.class.php';
		$config = Config::get($universe);
		$rules = PlayerPlacement::rules($config);
		$position = PlayerPlacement::HOME_POSITION;
		foreach (PlayerPlacement::reservedSystems($rules) as $galaxy => list($from, $to)) {
			$center = PlayerPlacement::center($rules);
			for ($step = 0; $step <= $to - $from; $step++) {
				foreach (array_unique([$center + $step, $center - $step]) as $system) {
					if ($system < $from || $system > $to || !PlayerUtil::isPositionFree($universe, $galaxy, $system, $position)) {
						continue;
					}
					list($userId) = PlayerUtil::createPlayer($universe, $name, '!', 'corsair'.bin2hex(random_bytes(6)).'@corsairs.invalid',
						$config->lang, $galaxy, $system, $position, $LNG['fcm_planet'] ?? null);
					$db->update('UPDATE %%USERS%% SET is_corsair = 1, class_corsair = 1, spy_tech = GREATEST(spy_tech, 2), inactive_mail = 1 WHERE id = :id;',
						[':id' => $userId]);
					return [$galaxy, $system, $position];
				}
			}
		}
		throw new DomainException('cs_no_position');
	}
}
