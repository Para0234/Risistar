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

class PlayerUtil
{
	/** SQL condition on a users alias: admins and the Corsair, left out of public expedition figures. */
	public static function staffOrCorsairSql(string $alias = 'u'): string
	{
		return '('.$alias.'.authlevel >= '.AUTH_ADM.' OR '.$alias.'.class_corsair = 1)';
	}

	static public function cryptPassword($password)
	{
		$salt = NULL;
		// @see: http://www.phpgangsta.de/schoener-hashen-mit-bcrypt
		require 'includes/config.php';
		
		if(!CRYPT_BLOWFISH || is_null($salt)) {
			return md5($password);
		} else {
			return crypt($password, '$2a$09$'.$salt.'$');
		}
	}

	static public function isPositionFree($universe, $galaxy, $system, $position, $type = 1)
	{
		$db = Database::get();
		$sql = "SELECT COUNT(*) as record
		FROM %%PLANETS%%
		WHERE universe = :universe
		AND galaxy = :galaxy
		AND `system` = :system
		AND planet = :position
		AND planet_type = :type;";

		$count = $db->selectSingle($sql, array(
			':universe' => $universe,
			':galaxy' 	=> $galaxy,
			':system' 	=> $system,
			':position'	=> $position,
			':type'		=> $type,
		), 'record');

		return $count == 0;
	}

	static public function isNameValid($name)
	{
		$name = (string) $name;
		if (UTF8_SUPPORT) {
			return preg_match('/^[\p{L}\p{N}_\-. ]+$/u', $name) === 1
				&& preg_match('/[\p{L}\p{N}]/u', $name) === 1;
		} else {
			return preg_match('/^[A-Za-z0-9_\-. ]+$/', $name) === 1
				&& preg_match('/[A-Za-z0-9]/', $name) === 1;
		}
	}

	static public function isMailValid($address) {
		
		if(function_exists('filter_var')) {
			return filter_var($address, FILTER_VALIDATE_EMAIL) !== FALSE;
		} else {
			return preg_match('^[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+$', $address);
		}
	}

	static public function checkPosition($universe, $galaxy, $system, $position)
	{
		$config	= Config::get($universe);

		return !(1 > $galaxy
			|| 1 > $system
			|| 1 > $position
			|| $config->max_galaxy < $galaxy
			|| $config->max_system < $system
			|| $config->max_planets < $position);
	}
	
	static public function nextStatRank(mixed $maxRank): int
	{
		return ((int) $maxRank) + 1;
	}

	static public function createPlayer($universe, $userName, $userPassword, $userMail, $userLanguage = NULL, $galaxy = NULL, $system = NULL, $position = NULL, $name = NULL, $authlevel = 0, $userIpAddress = NULL)
	{
		$db = Database::get();
		$db->beginTransaction();
		try {
			// The universe row serializes draws until the outermost transaction commits.
			$db->selectSingle('SELECT uni FROM %%CONFIG%% WHERE uni = :uni FOR UPDATE', [':uni' => $universe]);
			$result = self::createPlayerWithLock(...func_get_args());
			$db->commit();
			return $result;
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
	}

	private static function createPlayerWithLock($universe, $userName, $userPassword, $userMail, $userLanguage = NULL, $galaxy = NULL, $system = NULL, $position = NULL, $name = NULL, $authlevel = 0, $userIpAddress = NULL)
	{
		$config	= Config::get($universe);
		
		$automaticPosition = !isset($galaxy, $system, $position);
		if (!$automaticPosition)
		{
			if (self::checkPosition($universe, $galaxy, $system, $position) === false)
			{
				throw new Exception(sprintf("Try to create a planet at position: %s:%s:%s!", $galaxy, $system, $position));
			}

			if (self::isPositionFree($universe, $galaxy, $system, $position) === false)
			{
				throw new Exception(sprintf("Position is not empty: %s:%s:%s!", $galaxy, $system, $position));
			}
		} else {
			require_once __DIR__ . '/PlayerPlacement.class.php';
		}
		$db = Database::get();
		$petit = 0;
		$ally_id = 0;
		$score = 0;
		$ally1 = 0;
		$ally2 = 0;
		$ally3 = 0;
		$total = 0; 
		$randomizer = 0;
		$currentally = 0;
		
/*		for($valeur = 1;$valeur <=3; $valeur++)
		{
/*			$reqsql		= 'SELECT (
				(SELECT `id_owner` FROM %%STATPOINTS%% WHERE `stat_type` = 2 ORDER BY `total_points` LIMIT 1)
				);';*/
//			$ally_id	= $db->selectSingle($reqsql);
/*			$reqsql		= 'SELECT (
				(SELECT `total_points` FROM %%STATPOINTS%% WHERE `stat_type` = 2 ORDER BY `total_points` LIMIT 1)
				);';
//			$reqsql		= 'SELECT \'total_points\' FROM %%STATPOINTS%% WHERE \'stat_type\' = 2; ORDER BY \'total_points\';';
			$valeur = 1;
			$reqsql		= 'SELECT total_points FROM %%STATPOINTS%% WHERE stat_type = 2 AND id_owner = :id_owner;';//Récupération du score des factions
			$currentally	= $db->selectSingle($reqsql ,array(
					':id_owner' => $valeur));
			$ally1 = $currentally['total_points'];
			$valeur = 2;
					
			$reqsql		= 'SELECT total_points FROM %%STATPOINTS%% WHERE stat_type = 2 AND id_owner = :id_owner;';//Récupération du score des factions
			$currentally	= $db->selectSingle($reqsql ,array(
					':id_owner' => $valeur));
			$ally2 = $currentally['total_points'];
			$valeur = 3;
					
			$reqsql		= 'SELECT total_points FROM %%STATPOINTS%% WHERE stat_type = 2 AND id_owner = :id_owner;';//Récupération du score des factions
			$currentally	= $db->selectSingle($reqsql ,array(
					':id_owner' => $valeur));
			$ally3 = $currentally['total_points'];
					
			$total = $ally1+$ally2+$ally3;
			$randomizer = mt_rand(0,$total);
			if($randomizer < /*$total-$ally1)
			{
				$ally_id = 1;
			}
			else
			{
				if($randomizer < /*$total-($ally1+$ally2))
				{
					$ally_id = 2;
				}
				else
				{
					if($randomizer <($ally1+$ally2+$ally3))
					{
						$ally_id = 3;
					}
					else
					{
						if($ally1<=$ally2)
						{
							if($ally1<=$ally3)
							{
								$ally_id = 1;
							}
							else
							{
								$ally_id = 3;
							}
						}
						else
						{
							if($ally2<=$ally3)
							{
								$ally_id = 2;
							}
							else
							{
								$ally_id = 3;
							}
						}
					}
				}
			}
/*			if($score == 0)
			{
				$score = $scoreint;
				$ally_id = $valeur;
			}
			if($scoreint <= $score)
			{
				$score = $scoreint;
				$ally_id = $valeur;
			}*/
			
			
/*			$reqsql	= 'SELECT (
				(SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = :ally_id)
			) as count;';
			$scofac	= $db->selectSingle($reqsql ,array(
				':ally_id' => $valeur), 'count');
				$ally_id = $valeur;
			if($valeur == 1)
			{
					$ally_id = $valeur;
					$petit = $nbfac;
			}
			if($petit > $nbfac)
			{
				$ally_id = $valeur;
				$petit = $nbfac;
			}
		}
		$reqsql	= 'SELECT (
			(SELECT COUNT(*) FROM %%STATPOINTS%% WHERE stat_type = 1 AND total_points > 100)
		) as count;';
		$elite	= $db->selectSingle($reqsql,array(), 'count');
		if($elite <= 30)
		{
			for($valeur = 1;$valeur <=3; $valeur++)
			{
				$reqsql	= 'SELECT (
					(SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = :ally_id)
				) as count;';
				$nbfac	= $db->selectSingle($reqsql ,array(
					':ally_id' => $valeur), 'count');
				if($valeur == 1)
				{
						$ally_id = $valeur;
						$petit = $nbfac;
				}
				if($petit > $nbfac)
				{
					$ally_id = $valeur;
					$petit = $nbfac;
				}
			}
		}
		$fac1 = 0;
		$fac2 = 0;
		$fac3 = 0;
		$reqsql	= 'SELECT (
			(SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = 1)
		) as count;';
		$fac1	= $db->selectSingle($reqsql,array(), 'count');
		$reqsql	= 'SELECT (
			(SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = 2)
		) as count;';
		$fac2	= $db->selectSingle($reqsql,array(), 'count');
		$reqsql	= 'SELECT (
			(SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = 3)
		) as count;';
		$fac3	= $db->selectSingle($reqsql,array(), 'count');
		$randomizer = mt_rand(1,3);
		switch($randomizer)
		{
			case 1:
				if($fac1 > ($fac2+10))
				{
					$ally_id = 2;
				}elseif($fac1 > ($fac3+10))
				{
					$ally_id = 3;
				}else
				{
					$ally_id = 1;
				}
				break;
			case 2:
				if($fac2 > ($fac3+10))
				{
					$ally_id = 3;
				}elseif($fac2 > ($fac1+10))
				{
					$ally_id = 1;
				}else
				{
					$ally_id = 2;
				}
				break;
			case 3:
				if($fac3 > ($fac1+10))
				{
					$ally_id = 1;
				}elseif($fac3 > ($fac2+10))
				{
					$ally_id = 2;
				}else
				{
					$ally_id = 3;
				}
				break;
		}*/
			
		
		$params			= array(
			':username'				=> $userName,
			':email'				=> $userMail,
			':email2'				=> $userMail,
			':authlevel'			=> $authlevel,
			':universe'				=> $universe,
			':language'				=> $userLanguage,
			':registerAddress'		=> !empty($userIpAddress) ? $userIpAddress : Session::getClientIp(),
			':onlinetime'			=> TIMESTAMP,
			':registerTimestamp'	=> TIMESTAMP,
			':password'				=> $userPassword,
			':dpath'				=> DEFAULT_THEME,
			':timezone'				=> $config->timezone,
			':nameLastChanged'		=> 0,
			':darkmatter_start'		=> $config->darkmatter_start,
			':ally_id'				=> $ally_id,
		);

		$sql = 'INSERT INTO %%USERS%% SET
		username		= :username,
		email			= :email,
		email_2			= :email2,
		authlevel		= :authlevel,
		universe		= :universe,
		lang			= :language,
		ip_at_reg		= :registerAddress,
		onlinetime		= :onlinetime,
		register_time	= :registerTimestamp,
		password		= :password,
		dpath			= :dpath,
		timezone		= :timezone,
		uctime			= :nameLastChanged,
		darkmatter		= :darkmatter_start,
		`ally_id` 		= :ally_id;';

		$db = Database::get();

		$db->insert($sql, $params);
		
		$userId		= ($db->lastInsertId());
		$remaining = 3 + $config->max_galaxy * $config->max_system;
		do {
			if ($automaticPosition) {
				if (--$remaining < 0) {
					throw new RuntimeException('No assignable home planet remains.');
				}
				[$galaxy, $system, $position] = PlayerPlacement::assign($universe, PlayerPlacement::rules($config));
			}
			$planetId = self::createPlanet($galaxy, $system, $position, $universe, $userId, $name, true, $authlevel);
		} while ($planetId === false && $automaticPosition);

		if ($planetId === false) {
			throw new Exception(sprintf("Position is not empty: %s:%s:%s!", $galaxy, $system, $position));
		}
				

		$sql = "UPDATE %%USERS%% SET
		galaxy = :galaxy,
		`system` = :system,
		planet = :position,
		id_planet = :planetId
		WHERE id = :userId;";

		$db->update($sql, array(
			':galaxy'	=> $galaxy,
			':system'	=> $system,
			':position'	=> $position,
			':planetId'	=> $planetId,
			':userId'	=> $userId,
		));

		$sql 	= "SELECT MAX(total_rank) as `rank` FROM %%STATPOINTS%% WHERE universe = :universe AND stat_type = :type;";
		$rank	= $db->selectSingle($sql, array(
			':universe'	=> $universe,
			':type'		=> 1,
		), 'rank');
		
		$sql = "INSERT INTO %%STATPOINTS%% SET
				id_owner	= :userId,
				id_ally		= :allyId,
				universe	= :universe,
				stat_type	= :type,
				tech_rank	= :rank,
				build_rank	= :rank,
				defs_rank	= :rank,
				fleet_rank	= :rank,
				total_rank	= :rank,
				total_points	= 0;";

		$db->insert($sql, array(
		   ':universe'	=> $universe,
		   ':userId'	=> $userId,
		   ':allyId'	=> $ally_id,
		   ':type'		=> 1,
		   ':rank'		=> self::nextStatRank($rank),
		));
		
		
		$sql	= "UPDATE %%ALLIANCE%% SET ally_members = (SELECT COUNT(*) FROM %%USERS%% WHERE ally_id = :AllianceID) WHERE id = :AllianceID;";
		$db->update($sql, array(
		':AllianceID'			=> $ally_id
		));
		
		
		// Match the ranking's staff exclusion, including the first administrator at install.
		if (!in_array($config->stat, [1, 2]) || $authlevel < $config->stat_level) {
			$db->update('UPDATE %%CONFIG%% SET users_amount = users_amount + 1 WHERE uni = :uni', [':uni' => $universe]);
		}

		return array($userId, $planetId);
	}
	
	/**
	 * Dedicated capital-world image for a player's home planet (heimat01..heimat20).
	 * Only files present with both ground view (.jpg) and small sphere (small/s_*.png) are eligible;
	 * falls back to normal temperate images if none exist.
	 *
	 * @param string[]|null $available homeworld image names (null = theme's planeten folder)
	 */
	static public function pickHomePlanetImage($available = null)
	{
		if ($available === null) {
			$available = array();
			$folder = __DIR__.'/../../styles/theme/'.DEFAULT_THEME.'/planeten/';
			foreach (glob($folder.'heimat[0-9][0-9].jpg') ?: array() as $file) {
				$name = basename($file, '.jpg');
				if (is_file($folder.'small/s_'.$name.'.png')) {
					$available[] = $name;
				}
			}
		}

		if (!empty($available)) {
			return $available[array_rand($available)];
		}

		return self::pickPlanetImage(array('normaltemp'), array());
	}

	/**
	 * A planet image for the given families, one the player does not own yet when possible:
	 * every image of the position's families has the same chance; only when the player already
	 * owns all of them is one picked among all. The images are the files of the theme's
	 * planeten folder, so adding an image file is enough for it to be picked.
	 *
	 * @param string[] $families families allowed at the position (PlanetData.php)
	 * @param string[] $ownedImages images of the player's planets
	 * @param string[] $systemImages images of the planets already in the solar system
	 */
	static public function pickPlanetImage(array $families, array $ownedImages, array $systemImages = array())
	{
		$all = array();
		foreach ($families as $family) {
			$files = glob(__DIR__.'/../../styles/theme/'.DEFAULT_THEME.'/planeten/'.$family.'planet[0-9][0-9].jpg');
			foreach ($files ?: array($family.'planet01.jpg') as $file) {
				$all[] = basename($file, '.jpg');
			}
		}

		$freshPlayer = array_values(array_diff($all, $ownedImages));
		if (!empty($freshPlayer)) {
			// Priority 1: unique for both player and system; Priority 2: unique for player.
			$freshBoth = array_values(array_diff($freshPlayer, $systemImages));
			$pool = !empty($freshBoth) ? $freshBoth : $freshPlayer;
		} else {
			$freshSystem = array_values(array_diff($all, $systemImages));
			$pool = !empty($freshSystem) ? $freshSystem : $all;
		}

		return $pool[array_rand($pool)];
	}

	static public function createPlanet($galaxy, $system, $position, $universe, $userId, $name = NULL, $isHome = false, $authlevel = 0)
	{
		global $LNG;

		if (self::checkPosition($universe, $galaxy, $system, $position) === false)
		{
			throw new Exception(sprintf("Try to create a planet at position: %s:%s:%s!", $galaxy, $system, $position));
		}

		$planetData	= array();
		require 'includes/PlanetData.php';

		$config		= Config::get($universe);

		$dataIndex		= (int) ceil($position / ($config->max_planets / count($planetData)));
		$maxTemperature	= $planetData[$dataIndex]['temp'];
		$minTemperature	= $maxTemperature - 40;

		if($isHome) {
			$maxFields				= $config->initial_fields;
		} else {
			$maxFields				= (int) floor($planetData[$dataIndex]['fields'] * $config->planet_factor);
		}

		$diameter			= (int) floor(1000 * sqrt($maxFields));

		if ($isHome) {
			// The first account, the admin made at install, has its own home planet image
			$imageName			= $userId == ROOT_USER ? self::ROOT_HOME_IMAGE : self::pickHomePlanetImage();
		} else {
			$db					= Database::get();
			$ownedImages		= $db->select('SELECT image FROM %%PLANETS%% WHERE id_owner = :userId AND planet_type = 1;', array(
				':userId'	=> $userId,
			));
			$systemImages		= $db->select('SELECT image FROM %%PLANETS%% WHERE universe = :universe AND galaxy = :galaxy AND `system` = :system AND planet_type = 1 AND destruyed = 0;', array(
				':universe'	=> $universe,
				':galaxy'	=> $galaxy,
				':system'	=> $system,
			));
			$imageName			= self::pickPlanetImage(
				array_keys($planetData[$dataIndex]['image']),
				array_column($ownedImages, 'image'),
				array_column($systemImages, 'image')
			);
		}

		if(empty($name))
		{
			$name	= $isHome ? $LNG['fcm_mainplanet'] : $LNG['fcp_colony'];
		}

		$params	= array(
			':name'				=> $name,
			':universe'			=> $universe,
			':userId'			=> $userId,
			':galaxy'			=> $galaxy,
			':system'			=> $system,
			':position'			=> $position,
			':updateTimestamp'	=> TIMESTAMP,
			':type'				=> 1,
			':imageName'		=> $imageName,
			':diameter'			=> $diameter,
			':maxFields'		=> $maxFields,
			':minTemperature'	=> $minTemperature,
			':maxTemperature'	=> $maxTemperature,
			':metal_start'		=> $config->metal_start,
			':crystal_start'	=> $config->crystal_start,
			':deuterium_start'	=> $config->deuterium_start,
			// The home planet holds the Boîte aux Lettres, level 1 from the start (first 100 dark matter at 23:00).
			':postMail'			=> $isHome ? 1 : 0,
		);

		$sql = 'INSERT INTO %%PLANETS%% SET
		name		= :name,
		universe	= :universe,
		id_owner	= :userId,
		galaxy		= :galaxy,
		`system`		= :system,
		planet		= :position,
		last_update	= :updateTimestamp,
		planet_type	= :type,
		image		= :imageName,
		diameter	= :diameter,
		field_max	= :maxFields,
		temp_min 	= :minTemperature,
		temp_max 	= :maxTemperature,
		metal		= :metal_start,
		crystal		= :crystal_start,
		deuterium	= :deuterium_start,
		post_mail	= :postMail;';

		return self::insertAtCoordinate($sql, $params);
	}

	/** Home planet image of the first account, the admin made at install, and of a moon above it. */
	const ROOT_HOME_IMAGE = 'richeplanet';
	const ROOT_MOON_IMAGE = 'richemond';

	private static function insertAtCoordinate($sql, $params)
	{
		$db = Database::get();
		try {
			$db->insert($sql, $params);
		} catch (Exception $e) {
			$cause = $e->getPrevious();
			if ($cause instanceof PDOException && ($cause->errorInfo[1] ?? null) === 1062
				&& preg_match("/'([^']*\\.)?planet_coordinate'$/", $cause->errorInfo[2])) {
				return false;
			}
			throw $e;
		}
		return $db->lastInsertId();
	}
	
	/**
	 * Moon images whose sky shows a planet of that family (mondNN.jpg); NEUTRAL_MOON_IMAGES fit any planet.
	 */
	const MOON_IMAGES = array(
		'wasser'		=> array(2, 9, 21, 22, 23, 24),
		'trocken'		=> array(3, 12, 25, 26, 27, 28, 43, 44),
		'eis'			=> array(4, 11, 29, 30, 31, 32, 45, 46),
		'wuesten'		=> array(5, 8, 14, 33, 34, 35, 47, 48),
		'normaltemp'	=> array(6, 10, 15, 36, 37, 38),
		'dschjungel'	=> array(7, 13, 39, 40, 41, 42),
	);
	const NEUTRAL_MOON_IMAGES = array(16, 17, 18, 19, 20, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 62, 63);

	/**
	 * The image of a new moon, half the time from the ones whose sky matches the planet, half the time
	 * from the neutral ones (the other group when the drawn one has nothing fresh), each time one the
	 * player does not own yet; once the player owns all of them, any of
	 * them again. Only images
	 * present in the theme (full size and small/s_ thumbnail) are used; without any, the classic 'mond'.
	 *
	 * @param string $planetImage image of the planet the moon orbits
	 * @param string[] $ownedImages images of the player's moons
	 * @param string[]|null $available moon images present (null = the theme's planeten folder)
	 */
	/** Family of a planet image (trocken, eis, ...): a home planet image counts as normaltemp, anything else as none. */
	static public function imageFamily($planetImage)
	{
		return preg_match('/^([a-z]+)planet\d+$/', (string) $planetImage, $match) ? $match[1] : (preg_match('/^heimat\d+$/', (string) $planetImage) ? 'normaltemp' : '');
	}

	static public function pickMoonImage($planetImage, array $ownedImages, $available = null, array $systemImages = array())
	{
		if ($available === null) {
			$available = array();
			$folder = __DIR__.'/../../styles/theme/'.DEFAULT_THEME.'/planeten/';
			foreach (glob($folder.'mond[0-9][0-9].jpg') ?: array() as $file) {
				$name = basename($file, '.jpg');
				if (is_file($folder.'small/s_'.$name.'.png')) {
					$available[] = $name;
				}
			}
		}

		$family = self::imageFamily($planetImage);
		$names = function (array $numbers) use ($available) {
			return array_values(array_intersect(array_map(function ($n) { return sprintf('mond%02d', $n); }, $numbers), $available));
		};
		$matching = $names(isset(self::MOON_IMAGES[$family]) ? self::MOON_IMAGES[$family] : array());
		$neutral = $names(self::NEUTRAL_MOON_IMAGES);

		$pool = array_merge($matching, $neutral);
		$groups = mt_rand(0, 1) ? array($matching, $neutral) : array($neutral, $matching);
		$freshPlayer = array_values(array_diff($pool, $ownedImages));
		$candidates = !empty($freshPlayer)
			? array(array_values(array_diff($freshPlayer, $systemImages)), $freshPlayer)
			: array(array_values(array_diff($pool, $systemImages)), $pool);
		foreach ($candidates as $fresh) {
			foreach ($groups as $group) {
				$inGroup = array_values(array_intersect($fresh, $group));
				if (!empty($inGroup)) {
					return $inGroup[array_rand($inGroup)];
				}
			}
		}

		return 'mond';
	}

	/** True while a planet or moon still has the name it was created with. */
	static public function hasDefaultName($name, $LNG)
	{
		return in_array($name, array($LNG['fcm_mainplanet'], $LNG['fcp_colony'], $LNG['type_planet_3']), true);
	}

	public static function banTarget($universe, $name, bool $lock = false)
	{
		return Database::get()->selectSingle('SELECT u.id, u.authlevel, u.urlaubs_modus, u.bana, u.banaday, b.id AS ban_id, b.theme
			FROM %%USERS%% u LEFT JOIN %%BANNED%% b ON b.who = u.username AND b.universe = u.universe
				AND u.bana = 1 AND b.longer = u.banaday AND b.longer > :now
			WHERE u.universe = :universe AND u.username = :name ORDER BY b.id DESC LIMIT 1'.($lock ? ' FOR UPDATE' : ''),
			[':universe' => $universe, ':name' => $name, ':now' => TIMESTAMP]);
	}

	/** A null duration lifts the ban. Recheck permissions while the target is locked. */
	public static function changeBan(array $actor, $universe, $name, ?int $duration, $reason, bool $permanent, bool $vacation): bool
	{
		$db = Database::get();
		$db->beginTransaction();
		try {
			$target = self::banTarget($universe, $name, true);
			if (!$target || $target['id'] == ROOT_USER || !StaffRoles::canBanTarget((int) $actor['authlevel'], (int) $target['authlevel'])) {
				$db->rollBack();
				return false;
			}
			if ($duration === null) {
				self::unban($universe, $name);
			} else {
				$end = $permanent ? 2147483647 : min(2147483647, max(TIMESTAMP, $target['bana'] ? $target['banaday'] : 0) + max(0, $duration));
				$set = ' SET who = :name, universe = :universe, theme = :reason, `time` = :now, longer = :end, author = :author, email = :mail';
				$params = [':name' => $name, ':universe' => $universe, ':reason' => $reason, ':now' => TIMESTAMP,
					':end' => $end, ':author' => $actor['username'], ':mail' => $actor['email']];
				if ($target['ban_id']) {
					$db->update('UPDATE %%BANNED%%'.$set.' WHERE id = :id', $params + [':id' => $target['ban_id']]);
				} else {
					$db->insert('INSERT INTO %%BANNED%%'.$set, $params);
				}
				$db->update('UPDATE %%USERS%% SET bana = 1, banaday = :end, urlaubs_modus = :vacation WHERE id = :id',
					[':end' => $end, ':vacation' => (int) $vacation, ':id' => $target['id']]);
			}
			$db->commit();
			return true;
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
	}

	static public function unban($universe, $name)
	{
		$db = Database::get();
		$params = [':universe' => $universe, ':name' => $name];
		$db->update('UPDATE %%USERS%% SET bana = 0, banaday = 0 WHERE universe = :universe AND username = :name;', $params);
		// Keep the history of bans that expired normally.
		$db->delete('DELETE FROM %%BANNED%% WHERE universe = :universe AND who = :name AND longer > :now;',
			$params + [':now' => TIMESTAMP]);
	}

	static public function createMoon($universe, $galaxy, $system, $position, $userId, $chance, $diameter = NULL, $moonName = NULL, $fields = 1)
	{
		global $LNG;

		$db	= Database::get();

		$sql = "SELECT id_luna, planet_type, id, name, temp_max, temp_min, image
				FROM %%PLANETS%%
				WHERE universe = :universe
				AND galaxy = :galaxy
				AND `system` = :system
				AND planet = :position
				AND planet_type = :type;";

		$parentPlanet	= $db->selectSingle($sql, array(
	 		':universe'	=> $universe,
	 		':galaxy'	=> $galaxy,
	 		':system'	=> $system,
	 		':position'	=> $position,
	 		':type'		=> 1,
		));

		// A mobile moon on its way to the planet turns back and leaves the place to the new moon.
		if ($parentPlanet['id_luna'] != 0 && !CorsairMoons::giveWay((int) $parentPlanet['id_luna']))
		{
			return false;
		}

		if(is_null($diameter))
		{
			$diameter	= floor(pow(mt_rand(10, 20) + 3 * $chance, 0.5) * 1000); # New Calculation - 23.04.2011
		}

		$maxTemperature = $parentPlanet['temp_max'] - mt_rand(10, 45);
		$minTemperature = $parentPlanet['temp_min'] - mt_rand(10, 45);

		if(empty($moonName))
		{
			$moonName		= $LNG['type_planet_3'];
		}

		$ownedMoons		= $db->select('SELECT image FROM %%PLANETS%% WHERE id_owner = :userId AND planet_type = \'3\';', array(
			':userId'	=> $userId,
		));
		$systemMoons	= $db->select('SELECT image FROM %%PLANETS%% WHERE universe = :universe AND galaxy = :galaxy AND `system` = :system AND planet_type = \'3\' AND destruyed = 0;', array(
			':universe'	=> $universe,
			':galaxy'	=> $galaxy,
			':system'	=> $system,
		));
		$moonImage		= $parentPlanet['image'] === self::ROOT_HOME_IMAGE ? self::ROOT_MOON_IMAGE
			: self::pickMoonImage($parentPlanet['image'], array_column($ownedMoons, 'image'), null, array_column($systemMoons, 'image'));

		$sql	= "INSERT INTO %%PLANETS%% SET
		name				= :name,
		id_owner			= :owner,
		universe			= :universe,
		galaxy				= :galaxy,
		`system`				= :system,
		planet				= :planet,
		last_update			= :updateTimestamp,
		planet_type			= :type,
		image				= :image,
		diameter			= :diameter,
		field_max			= :fields,
		temp_min			= :minTemperature,
		temp_max			= :maxTemperature,
		metal				= :metal,
		metal_perhour		= :metPerHour,
		crystal				= :crystal,
		crystal_perhour		= :cryPerHour,
		deuterium			= :deuterium,
		deuterium_perhour	= :deuPerHour;";

		$moonId = self::insertAtCoordinate($sql, array(
			':name'				=> $moonName,
			':owner'			=> $userId,
			':universe'			=> $universe,
			':galaxy'			=> $galaxy,
			':system'			=> $system,
			':planet'			=> $position,
			':updateTimestamp'	=> TIMESTAMP,
			':type'				=> 3,
			':image'			=> $moonImage,
			':diameter'			=> $diameter,
			':fields'			=> $fields,
			':minTemperature'	=> $minTemperature,
			':maxTemperature'	=> $maxTemperature,
			':metal'			=> 0,
			':metPerHour'		=> 0,
			':crystal'			=> 0,
			':cryPerHour'		=> 0,
			':deuterium'		=> 0,
			':deuPerHour'		=> 0,
		));

		if ($moonId === false) {
			return false;
		}

		$sql	= "UPDATE %%PLANETS%% SET id_luna = :moonId WHERE id = :planetId;";

		$db->update($sql, array(
			':moonId'	=> $moonId,
			':planetId'	=> $parentPlanet['id'],
		));

		return $moonId;
	}
 
	static public function deletePlayer($userId)
	{
		if(ROOT_USER == $userId)
		{
			// superuser can not be deleted.
			throw new Exception("Superuser #".ROOT_USER." can't be deleted!");
		}

		$db			= Database::get();
		$sql		= 'SELECT universe, ally_id FROM %%USERS%% WHERE id = :userId;';
		$userData	= $db->selectSingle($sql, array(
			':userId'	=> $userId
		));

		if (empty($userData))
		{
			return false;
		}

		if (!empty($userData['ally_id']))
		{
			$sql			= 'SELECT ally_members FROM %%ALLIANCE%% WHERE id = :allianceId;';
			$memberCount	= $db->selectSingle($sql, array(
				':allianceId'	=> $userData['ally_id']
			), 'ally_members');
			
			if ($memberCount > 1)
			{
				$sql	= 'UPDATE %%ALLIANCE%% SET ally_members = ally_members - 1 WHERE id = :allianceId;';
				$db->update($sql, array(
					':allianceId'	=> $userData['ally_id']
				));

				// A founder leaves the alliance to its oldest member.
				$sql	= 'UPDATE %%ALLIANCE%% SET ally_owner = (SELECT id FROM %%USERS%% WHERE ally_id = :allianceId AND id != :userId
					ORDER BY ally_register_time, id LIMIT 1) WHERE id = :allianceId AND ally_owner = :userId;';
				$db->update($sql, array(
					':allianceId'	=> $userData['ally_id'],
					':userId'		=> $userId
				));
			}
			else
			{
				$sql	= 'DELETE FROM %%ALLIANCE%% WHERE id = :allianceId;';
				$db->delete($sql, array(
					':allianceId'	=> $userData['ally_id']
				));

				$sql	= 'DELETE FROM %%STATPOINTS%% WHERE stat_type = :type AND id_owner = :allianceId;';
				$db->delete($sql, array(
					':allianceId'	=> $userData['ally_id'],
					':type'			=> 2
				));

				$sql	= 'UPDATE %%STATPOINTS%% SET id_ally = :resetId WHERE id_ally = :allianceId;';
				$db->update($sql, array(
				  	':allianceId'	=> $userData['ally_id'],
				  	':resetId'		=> 0
			 	));
			}
		}

		$sql	= 'DELETE FROM %%ALLIANCE_REQUEST%% WHERE userID = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
	 	));

		$sql	= 'DELETE FROM %%BUDDY%% WHERE owner = :userId OR sender = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		$sql	= 'DELETE %%FLEETS%%, %%FLEETS_EVENT%%
		FROM %%FLEETS%% LEFT JOIN %%FLEETS_EVENT%% on fleet_id = fleetId
		WHERE fleet_owner = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		$sql	= 'DELETE FROM %%MESSAGES%% WHERE message_owner = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		$sql	= 'DELETE FROM %%SPY_REPORTS%% WHERE owner_id = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		foreach (array('EXPEDITION_LOG', 'EXPEDITION_DAILY', 'EXPEDITION_FOUND', 'RAID_LOG') as $table) {
			$db->delete('DELETE FROM %%'.$table.'%% WHERE owner = :userId;', array(':userId' => $userId));
		}
		$db->delete('DELETE FROM %%RANKING_HOURLY%% WHERE id_owner = :userId;', array(':userId' => $userId));

		$sql	= 'DELETE FROM %%NOTES%% WHERE owner = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		// A mobile moon of another account over one of these planets leaves; none of them points to this account's moons.
		CorsairMoons::release(array_column($db->select('SELECT id FROM %%PLANETS%% WHERE id_owner = :userId AND planet_type = 1;',
			array(':userId' => $userId)), 'id'));
		$db->update('UPDATE %%PLANETS%% p INNER JOIN %%PLANETS%% m ON m.id = p.id_luna SET p.id_luna = 0 WHERE m.id_owner = :userId;',
			array(':userId' => $userId));

		$sql	= 'DELETE FROM %%PLANETS%% WHERE id_owner = :userId;';
		$db->delete($sql, array(
		   	':userId'	=> $userId
	  	));

		$sql	= 'DELETE FROM %%USERS%% WHERE id = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId
		));

		$sql	= 'DELETE FROM %%STATPOINTS%% WHERE stat_type = :type AND id_owner = :userId;';
		$db->delete($sql, array(
			':userId'	=> $userId,
			':type'		=> 1
		));
		
		$fleetIds	= $db->select('SELECT fleet_id FROM %%FLEETS%% WHERE fleet_target_owner = :userId;', array(
			':userId'	=> $userId
		));

		foreach($fleetIds as $fleetId)
		{
			FleetFunctions::SendFleetBack(array('id' => $userId), $fleetId['fleet_id']);
		}

		return true;
	}

	static public function deletePlanet($planetId)
	{
		$db			= Database::get();
		$sql		= 'SELECT id_owner, planet_type, id_luna FROM %%PLANETS%% WHERE id = :planetId AND id NOT IN (SELECT id_planet FROM %%USERS%%);';
		$planetData = $db->selectSingle($sql, array(
			':planetId'	=> $planetId
		));
		
		if(empty($planetData))
		{
			throw new Exception("Can not found planet #".$planetId."!");
		}

		$sql		= 'SELECT fleet_id FROM %%FLEETS%% WHERE fleet_end_id = :planetId OR (fleet_end_type = 3 AND fleet_end_id = :moondId);';
		$fleetIds	= $db->select($sql, array(
			':planetId'	=> $planetId,
			':moondId'	=> $planetData['id_luna']
		));

		foreach($fleetIds as $fleetId)
		{
			FleetFunctions::SendFleetBack(array('id' => $planetData['id_owner']), $fleetId['fleet_id']);
		}

		if ($planetData['planet_type'] == 3) {
			$sql	= 'DELETE FROM %%PLANETS%% WHERE id = :planetId;';
			$db->delete($sql, array(
				':planetId'	=> $planetId
			));

			$sql	= 'UPDATE %%PLANETS%% SET id_luna = :resetId WHERE id_luna = :planetId;';
			$db->update($sql, array(
				':resetId'	=> 0,
				':planetId'	=> $planetId
			));
		} else {
			CorsairMoons::release(array($planetId));
			$sql	= 'DELETE FROM %%PLANETS%% WHERE id = :planetId OR id_luna = :planetId;';
			$db->delete($sql, array(
			   ':planetId'	=> $planetId
			));
		}

		return true;
	}
	
	static public function maxPlanetCount($USER)
	{
		global $resource;
		$config	= Config::get($USER['universe']);

		$planetPerTech	= $config->planets_tech;
		$planetPerBonus	= $config->planets_officier;
		
		if($config->min_player_planets == 0)
		{
			$planetPerTech = 999;
		}

		if($config->min_player_planets == 0)
		{
			$planetPerBonus = 999;
		}
		
		// http://owiki.de/index.php/Astrophysik#.C3.9Cbersicht
		return (int) ceil($config->min_player_planets + min($planetPerTech, $USER[$resource[124]] * $config->planets_per_tech) + min($planetPerBonus, $USER['factor']['Planets']));
	}

	/** Astrophysics level needed to colonise a position: the three outer slots on each side ask for more. */
	static public function requiredAstrophysics(int $position, int $universe): int
	{
		$edge = min($position, (int) Config::get($universe)->max_planets + 1 - $position);
		return [1 => 8, 2 => 6, 3 => 4][$edge] ?? 1;
	}

	static public function allowPlanetPosition($position, $USER)
	{
		global $resource;
		return $USER[$resource[124]] >= self::requiredAstrophysics((int) $position, (int) $USER['universe']);
	}

	/** $kind: the fleet event of a Flottes message (MessageKind), 0 for any other message. */
	static public function sendMessage($userId, $senderId, $senderName, $messageType, $subject, $text, $time, $parentID = NULL, $unread = 1, $universe = NULL, $kind = MessageKind::OTHER)
	{
		if(is_null($universe))
		{
			$universe = Universe::current();
		}

		$db = Database::get();

		$sql = "INSERT INTO %%MESSAGES%% SET
		message_owner		= :userId,
		message_sender		= :sender,
		message_time		= :time,
		message_type		= :type,
		message_kind		= :kind,
		message_from		= :from,
		message_subject 	= :subject,
		message_text		= :text,
		message_unread		= :unread,
		message_universe 	= :universe;";

		$db->insert($sql, array(
			':userId'	=> $userId,
			':sender'	=> $senderId,
			':time'		=> $time,
			':type'		=> $messageType,
			':kind'		=> $kind,
			':from'		=> $senderName,
			':subject'	=> $subject,
			':text'		=> $text,
			':unread'	=> $unread,
			':universe'	=> $universe,
		));
	}
}
