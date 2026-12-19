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

if (isset($_POST['GLOBALS']) || isset($_GET['GLOBALS'])) {
	exit('You cannot set the GLOBALS-array from outside the script.');
}

$composerAutoloader = __DIR__.'/../vendor/autoload.php';

if (!is_file($composerAutoloader)) {
	throw new RuntimeException('Composer dependencies are missing. Run `composer install`.');
}

require $composerAutoloader;

if (function_exists('mb_internal_encoding')) {
	mb_internal_encoding("UTF-8");
}

ignore_user_abort(true);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// If date.timezone is invalid
date_default_timezone_set(@date_default_timezone_get());

// Fatal errors the handlers cannot catch go to the log only, never on screen.
ini_set('display_errors', PHP_SAPI === 'cli' ? 1 : 0);
if (PHP_SAPI !== 'cli' && !headers_sent()) {
	header('Content-Type: text/html; charset=UTF-8');
}
define('TIMESTAMP',	time());
	
require 'includes/constants.php';

ini_set('log_errors', 'On');
ini_set('error_log', 'includes/error.log');

require 'includes/GeneralFunctions.php';
set_exception_handler('exceptionHandler');
set_error_handler('errorHandler');

require 'includes/classes/Universe.class.php';
require 'includes/classes/ArrayUtil.class.php';
require 'includes/classes/Cache.class.php';
require 'includes/classes/Database.class.php';
require_once 'includes/classes/TelemetryConnection.class.php';
require_once 'includes/classes/TelemetrySettings.class.php';
require_once 'includes/classes/TelemetryActivity.class.php';
require_once 'includes/classes/TelemetryStore.class.php';
require_once 'includes/classes/PlayerTelemetry.class.php';
require_once 'includes/classes/GameRequest.class.php';
require 'includes/classes/Config.class.php';
require 'includes/classes/Corsairs.class.php';
require 'includes/classes/CorsairMoons.class.php';
require 'includes/classes/Lairs.class.php';
require 'includes/classes/class.FleetFunctions.php';
require 'includes/classes/HTTP.class.php';
require 'includes/classes/Language.class.php';
require 'includes/classes/PlayerUtil.class.php';
require 'includes/classes/MessageKind.class.php';
require 'includes/classes/SpyReportStore.class.php';
require 'includes/classes/SpyReportSummary.class.php';
require 'includes/classes/PlanetActivity.class.php';
require 'includes/classes/AttackPause.class.php';
require 'includes/classes/Session.class.php';

require 'includes/classes/class.theme.php';
require 'includes/classes/class.template.php';

// Say Browsers to Allow ThirdParty Cookies (Thanks to morktadela)
HTTP::sendHeader('P3P', 'CP="IDC DSP COR ADM DEVi TAIi PSA PSD IVAi IVDi CONi HIS OUR IND CNT"');
define('AJAX_REQUEST', HTTP::_GP('ajax', 0));

$THEME		= new Theme();

if (MODE === 'INSTALL')
{
	return;
}

if(!file_exists('includes/config.php') || filesize('includes/config.php') === 0) {
	HTTP::redirectTo('install/index.php');
}

try {
    $sql	= "SELECT dbVersion FROM %%SYSTEM%%;";

    $dbVersion	= Database::get()->selectSingle($sql, array(), 'dbVersion');

    $dbNeedsUpgrade = $dbVersion < DB_VERSION_REQUIRED;
} catch (Exception $e) {
    $dbNeedsUpgrade = true;
}

if ($dbNeedsUpgrade) {
    HTTP::redirectTo('install/index.php?mode=upgrade');
}

if(defined('DATABASE_VERSION') && DATABASE_VERSION === 'OLD')
{
	/* For our old Admin panel */
	require 'includes/classes/Database_BC.class.php';
	$DATABASE	= new Database_BC();
	
	$dbTableNames	= Database::get()->getDbTableNames();
	$dbTableNames	= array_combine($dbTableNames['keys'], $dbTableNames['names']);
	
	foreach($dbTableNames as $dbAlias => $dbName)
	{
		define(substr($dbAlias, 2, -2), $dbName);
	}	
}

$config = Config::get();
date_default_timezone_set($config->timezone);

if (MODE === 'INGAME' || MODE === 'ADMIN' || MODE === 'CRON')
{
	$session	= Session::load();

	if(!$session->isValidSession())
	{
	    $session->delete();
		HTTP::redirectTo('index.php?code=3');
	}

	require 'includes/vars.php';
	require 'includes/classes/class.BuildFunctions.php';
	require 'includes/classes/class.PlanetRessUpdate.php';

	// Request-scoped DB transaction for INGAME: keeps planet row locks
	// (SELECT … FOR UPDATE / lockPlanet) until save()/shutdown commit.
	// Motivating case: without this, a concurrent RestoreFleet relative deposit
	// can be wiped by SavePlanetToDB's absolute resource write.
	if (MODE === 'INGAME') {
		$db = Database::get();
		$db->beginTransaction();
		GameRequest::register();
	}
	
	if(!AJAX_REQUEST && MODE === 'INGAME' && isModuleAvailable(MODULE_FLEET_EVENTS)) {
		require('includes/FleetHandler.php');
	}
	
	$db		= Database::get();

	$sql	= "SELECT * FROM %%USERS%% WHERE id = :userId;";

	$USER	= $db->selectSingle($sql, array(
		':userId'	=> $session->userId
	));

	// Unread messages in their own indexed count: a join with GROUP BY built and sorted a temporary table on every page.
	if(!empty($USER))
	{
		$sql = "SELECT COUNT(*) AS unread, COUNT(CASE WHEN message_type = 15 THEN 1 END) AS expeditions
			FROM %%MESSAGES%% WHERE message_owner = :userId AND message_unread = 1 AND message_deleted IS NULL;";
		$counts = $db->selectSingle($sql, array(':userId' => $USER['id']));
		$USER['expedition_unseen'] = (int) $counts['expeditions'];
		$USER['messages'] = (int) $counts['unread'] - $USER['expedition_unseen'];
		// Dark matter as read now: the save at the end of the request writes only the change from it.
		ResourceUpdate::rememberLoadedDarkmatter($USER);
		ResourceUpdate::rememberLoadedResearch($USER);
	}

	if(empty($USER))
	{
		HTTP::redirectTo('index.php?code=3');
	}

	if (MODE === 'INGAME' && $USER['bana'] == 1 && $USER['banaday'] <= TIMESTAMP) {
		$db->update('UPDATE %%USERS%% SET bana = 0, banaday = 0 WHERE id = :userId;', array(
			':userId'	=> $USER['id'],
		));
		$USER['bana'] = 0;
		$USER['banaday'] = 0;
	}
	
	$LNG	= new Language($USER['lang']);
	$LNG->includeData(array('L18N', 'INGAME', 'TECH', 'CUSTOM'));
	$THEME->setUserTheme($USER['dpath']);
	
	if($config->game_disable == 0 && $USER['authlevel'] == AUTH_USR) {
		ShowErrorPage::printError($LNG['sys_closed_game'].'<br><br>'.$config->close_reason, false);
	}

	$page = HTTP::_GP('page', '');
	$allowedBannedPages = array('logout', 'banlist');
	if($USER['bana'] == 1 && !in_array(strtolower($page), $allowedBannedPages)) {
		ShowErrorPage::printError("<font size=\"6px\">".$LNG['css_account_banned_message']."</font><br><br>".sprintf($LNG['css_account_banned_expire'], _date($LNG['php_tdformat'], $USER['banaday'], $USER['timezone']))."<br><br><a href=\"game.php?page=banList\">[ ".$LNG['lm_banned']." ]</a> &nbsp;&nbsp;&nbsp;&nbsp; <a href=\"game.php?page=logout\">[ ".$LNG['lm_logout']." ]</a>", false);
	}
	
	if (MODE === 'INGAME')
	{
		$universeAmount	= count(Universe::availableUniverses());
		if(Universe::current() != $USER['universe'] && $universeAmount > 1)
		{
			HTTP::redirectToUniverse($USER['universe']);
		}

		// The Corsair class brings its two moons; a session that could not place them asks again 10 minutes later.
		if (!empty($USER['class_corsair']) && (int) $session->corsairMoons < TIMESTAMP) {
			$session->corsairMoons = CorsairMoons::ensure($USER) ? PHP_INT_MAX : TIMESTAMP + 600;
		}

		$session->selectActivePlanet();

		$sql	= "SELECT * FROM %%PLANETS%% WHERE id = :planetId AND destruyed = 0 FOR UPDATE;";
		$PLANET	= $db->selectSingle($sql, array(
			':planetId'	=> $session->planetId,
		));

		if(empty($PLANET))
		{
			$sql	= "SELECT * FROM %%PLANETS%% WHERE id = :planetId FOR UPDATE;";
			$PLANET	= $db->selectSingle($sql, array(
				':planetId'	=> $USER['id_planet'],
			));
			
			if(empty($PLANET))
			{
				throw new Exception("Main Planet does not exist!");
			}
			else
			{
				$session->planetId = $USER['id_planet'];
			}
		}

		$session->telemetryPage = PlayerTelemetry::interaction((int)$USER['id'], (int)$USER['universe'],
			(int)$session->planetId, $session->telemetryPage);
		
		$USER['factor']		= getFactors($USER);
		$USER['PLANETS']	= getPlanets($USER);
	}
	elseif (MODE === 'ADMIN')
	{
		error_reporting(E_ERROR | E_WARNING | E_PARSE);
		
		// Admin access follows the staff role (StaffRoles); the legacy per-page users.rights column is ignored.
		unset($USER['rights']);
		$LNG->includeData(array('ADMIN', 'CUSTOM'));
	}
}
elseif(MODE === 'LOGIN')
{
	$LNG	= new Language();
	$LNG->getUserAgentLanguage();
	$LNG->includeData(array('L18N', 'INGAME', 'PUBLIC', 'CUSTOM'));
}
elseif(MODE === 'CHAT')
{
	$session	= Session::load();

/*	if(!$session->isValidSession())
	{
		HTTP::redirectTo('index.php?code=3');
	}*/
}
