<?php

/**
 * Runs MissionCaseExpedition::EndStayEvent without a database or a game bootstrap. The few game
 * services the mission calls (Database, Config, PlayerUtil, getFactors, pretty_number) are
 * replaced by in-memory stand-ins; everything else is the real mission and rules code.
 *
 * It declares global classes, so load it only in a separate PHPUnit process or a standalone
 * script. Fights need calculateAttack(): the mission loads it from
 * includes/classes/missions/functions/ relative to the working directory, so a caller that lets
 * pirates appear runs from a directory holding its own stand-in.
 */

if (!defined('ROOT_PATH')) {
	define('ROOT_PATH', dirname(__DIR__, 3).'/');
}
if (!defined('TIMESTAMP')) {
	define('TIMESTAMP', time());
}
// ExpeditionConfig::load() only reads the settings when a database is configured.
if (!defined('DATABASE_CONFIG_FILE')) {
	define('DATABASE_CONFIG_FILE', 'expedition-harness');
}
require_once ROOT_PATH.'includes/constants.php';

class Database
{
	private static $instance = null;

	/** @var string|null JSON settings row of %%EXPEDITION_CONFIG%% */
	public $settings = null;
	/** @var array<int, int> ship => shipclass */
	public $shipClasses = array();
	public $user = array();
	/** Owner's ranking fleet points; 0 = not ranked, the fleet sent counts. */
	public $fleetPoints = 0;
	public $writes = 0;

	public static function get()
	{
		return self::$instance ?? (self::$instance = new self());
	}

	public static function reset()
	{
		self::$instance = new self();
		return self::$instance;
	}

	public function selectSingle($sql, array $params = array(), $field = false)
	{
		if (strpos($sql, '%%EXPEDITION_CONFIG%%') !== false) {
			return $this->settings;
		}
		if (strpos($sql, '%%USERS%%') !== false) {
			return $this->user;
		}
		if (strpos($sql, '%%STATPOINTS%%') !== false) {
			return $this->fleetPoints;
		}
		if (strpos($sql, '%%VARS%%') !== false) {
			$row = array('shipclass' => $this->shipClasses[(int) $params[':shipID']] ?? 0, 'carriercapacity' => null);
			return $field === false ? $row : $row[$field];
		}
		throw new RuntimeException('Expedition harness: unexpected query '.$sql);
	}

	public function insert($sql, array $params = array())
	{
		$this->writes++;
	}

	public function update($sql, array $params = array())
	{
		$this->writes++;
	}

	public function delete($sql, array $params = array())
	{
		$this->writes++;
	}

	public function lastInsertId()
	{
		return 0;
	}
}

class Config
{
	public static $values = array('halt_speed' => 1, 'Fleet_Cdr' => 50, 'Defs_Cdr' => 0, 'stat_settings' => 1000);

	public static function get($universe = 0)
	{
		return (object) self::$values;
	}
}

class PlayerUtil
{
	/** @var array<int, array{type: int, subject: string, text: string}> */
	public static $messages = array();

	public static function sendMessage($userId, $senderId, $senderName, $messageType, $subject, $text, $time, $parentID = NULL, $unread = 1, $universe = NULL)
	{
		self::$messages[] = array('type' => $messageType, 'subject' => $subject, 'text' => $text);
	}
}

if (!function_exists('floatToString')) {
	function floatToString($number, $Pro = 0, $output = false)
	{
		return $output ? str_replace(",", ".", sprintf("%.".$Pro."f", $number)) : sprintf("%.".$Pro."f", $number);
	}
}
if (!function_exists('pretty_number')) {
	function pretty_number($n, $dec = 0)
	{
		return number_format(floatToString($n, $dec), $dec, ',', '.');
	}
}
if (!function_exists('getFactors')) {
	function getFactors($USER, $Type = 'basic', $TIME = NULL)
	{
		return array('ShipStorage' => 0);
	}
}

require_once ROOT_PATH.'includes/classes/class.MissionFunctions.php';
require_once ROOT_PATH.'includes/classes/missions/Mission.interface.php';
require_once ROOT_PATH.'includes/classes/class.FleetFunctions.php';
require_once ROOT_PATH.'includes/classes/missions/MissionCaseExpedition.class.php';

class ExpeditionHarnessMission extends MissionCaseExpedition
{
	public static $lng = array();

	function getLanguage($language = NULL, $userID = NULL)
	{
		return self::$lng;
	}
}

/** The FLEET, TECH and expedition strings of a language, as the mission reads them. */
function expeditionHarnessLanguage($language)
{
	$LNG = array();
	require ROOT_PATH.'language/'.$language.'/FLEET.php';
	require ROOT_PATH.'language/'.$language.'/TECH.php';
	require ROOT_PATH.'language/fr/EXPEDITION.php';
	return $LNG;
}

/**
 * Plays one expedition stay.
 *
 * @param array<int, int> $ships ship => amount
 * @param array<int, float> $cargo 901/902/903 => amount carried at the start of the hold
 * @param array $settings ExpeditionConfig settings for the universe (empty: S20 defaults)
 * @return array{fleet: array, killed: bool, report: string, lines: string[]}
 */
function expeditionHarnessRun(array $ships, $hours, array $cargo = array(), array $settings = array(), array $user = array())
{
	$db = Database::get();
	$db->settings = empty($settings) ? null : json_encode($settings);
	$db->user = $user + array('id' => 1, 'military_tech' => 0, 'defence_tech' => 0, 'shield_tech' => 0,
		'exploration_radar' => 5, 'quantum_radar' => 0, 'lang' => 'fr');
	ExpeditionConfig::clearCache();
	PlayerUtil::$messages = array();

	$start = 1000000;
	$fleet = array(
		'fleet_id' => 1, 'fleet_owner' => 1, 'fleet_mission' => 15, 'fleet_universe' => 1,
		'fleet_array' => MissionCaseExpedition::packFleet($ships), 'fleet_amount' => array_sum($ships),
		'start_time' => $start - 3600, 'fleet_start_time' => $start, 'fleet_end_stay' => $start + (int) $hours * 3600, 'fleet_end_time' => $start + (int) $hours * 3600 + 3600,
		'fleet_start_galaxy' => 1, 'fleet_start_system' => 1, 'fleet_start_planet' => 1, 'fleet_start_type' => 1,
		'fleet_end_galaxy' => 1, 'fleet_end_system' => 1, 'fleet_end_planet' => 16, 'fleet_end_type' => 1,
		'fleet_resource_metal' => $cargo[901] ?? 0, 'fleet_resource_crystal' => $cargo[902] ?? 0,
		'fleet_resource_deuterium' => $cargo[903] ?? 0, 'fleet_resource_darkmatter' => 0, 'fleet_mess' => 0,
	);

	$mission = new ExpeditionHarnessMission($fleet);
	$mission->EndStayEvent();

	$report = '';
	foreach (PlayerUtil::$messages as $message) {
		if ($message['type'] == 15) {
			$report = $message['text'];
		}
	}
	return array(
		'fleet' => $mission->_fleet,
		'killed' => $mission->kill == 1,
		'report' => $report,
		'lines' => $report === '' ? array() : explode('<br><br>', $report),
	);
}
