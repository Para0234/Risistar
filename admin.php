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

define('MODE', 'ADMIN');
define('DATABASE_VERSION', 'OLD');

define('ROOT_PATH', str_replace('\\', '/',dirname(__FILE__)).'/');

require 'includes/common.php';
require 'includes/classes/class.Log.php';
require_once 'includes/classes/AdminInput.class.php';

if ($USER['authlevel'] == AUTH_USR)
{
	HTTP::redirectTo('game.php');
}

$page = HTTP::_GP('page', '');
try {
$session	= Session::create();
if($session->adminAccess != 1)
{
	include_once('includes/pages/adm/ShowLoginPage.php');
	ShowLoginPage();
	exit;
}

$uni	= HTTP::_GP('uni', 0);

if($USER['authlevel'] == AUTH_ADM && !empty($uni))
{
	requireAdminToken();
	Universe::setEmulated($uni);
	$back = ['page' => HTTP::_GP('page', '')];
	if (isset($_GET['sid'])) {
		$back['sid'] = session_id();
	}
	HTTP::redirectTo('admin.php?'.http_build_query($back));
}

// Limit the admin forms and their write lists to the season's catalogue.
if (in_array($page, ['activation', 'giveaway', 'accounteditor', 'accountdata', 'qeditor'], true)) {
    $excluded = array_merge([417], range(256, 279));
    // The staff-only ships are switched on the activation page and given in the account editor only.
    if (!in_array($page, ['accounteditor', 'activation'], true)) {
        $excluded = array_merge($excluded, StaffRoles::STAFF_ONLY_SHIPS);
    }
    foreach (['fleet', 'defense', 'missile', 'build'] as $group) {
        $reslist[$group] = array_values(array_diff($reslist[$group] ?? [], $excluded));
    }
    foreach ($reslist['allow'] as $type => $ids) {
        $reslist['allow'][$type] = array_values(array_diff($ids, $excluded));
    }
}
switch($page)
{
	case 'telemetry':
		include_once('includes/pages/adm/ShowTelemetryPage.php');
		ShowTelemetryPage();
	break;
	case 'logout':
		include_once('includes/pages/adm/ShowLogoutPage.php');
		ShowLogoutPage();
	break;
	case 'activity':
	case 'infos':
		include_once('includes/pages/adm/ShowInformationPage.php');
		ShowInformationPage($page === 'activity');
	break;
	case 'rights':
		include_once('includes/pages/adm/ShowRightsPage.php');
		ShowRightsPage();
	break;
	case 'config':
		include_once('includes/pages/adm/ShowConfigBasicPage.php');
		ShowConfigBasicPage();
	break;
	case 'configuni':
		include_once('includes/pages/adm/ShowConfigUniPage.php');
		ShowConfigUniPage();
	break;
	case 'chat':
		include_once('includes/pages/adm/ShowChatConfigPage.php');
		ShowChatConfigPage();
	break;
	case 'module':
		include_once('includes/pages/adm/ShowModulePage.php');
		ShowModulePage();
	break;
	case 'lairs':
		include_once('includes/pages/adm/ShowLairsPage.php');
		ShowLairsPage();
	break;
	case 'corsair':
		include_once('includes/pages/adm/ShowCorsairPage.php');
		ShowCorsairPage();
	break;
	case 'postmail':
		include_once('includes/pages/adm/ShowPostMailPage.php');
		ShowPostMailPage();
	break;
	case 'activation':
		include_once('includes/pages/adm/ShowActivationPage.php');
		ShowActivationPage();
	break;
	case 'statsconf':
		include_once('includes/pages/adm/ShowStatsPage.php');
		ShowStatsPage();
	break;
	case 'create':
		include_once('includes/pages/adm/ShowCreatorPage.php');
		ShowCreatorPage();
	break;
	case 'accounteditor':
		include_once('includes/pages/adm/ShowAccountEditorPage.php');
		ShowAccountEditorPage();
	break;
	case 'active':
		include_once('includes/pages/adm/ShowActivePage.php');
		ShowActivePage();
	break;
	case 'bans':
		include_once('includes/pages/adm/ShowBanPage.php');
		ShowBanPage();
	break;
	case 'messagelist':
		include_once('includes/pages/adm/ShowMessageListPage.php');
		ShowMessageListPage();
	break;
	case 'globalmessage':
		include_once('includes/pages/adm/ShowSendMessagesPage.php');
		ShowSendMessagesPage();
	break;
	case 'fleets':
		include_once('includes/pages/adm/ShowFlyingFleetPage.php');
		ShowFlyingFleetPage();
	break;
	case 'accountdata':
		include_once('includes/pages/adm/ShowAccountDataPage.php');
		ShowAccountDataPage();
	break;
	case 'support':
		include_once('includes/pages/adm/ShowSupportPage.php');
		new ShowSupportPage();
	break;
	case 'search':
		include_once('includes/pages/adm/ShowSearchPage.php');
		ShowSearchPage();
	break;
	case 'qeditor':
		include_once('includes/pages/adm/ShowQuickEditorPage.php');
		ShowQuickEditorPage();
	break;
	case 'statsupdate':
		include_once('includes/pages/adm/ShowStatUpdatePage.php');
		ShowStatUpdatePage();
	break;
	case 'reset':
		include_once('includes/pages/adm/ShowResetPage.php');
		ShowResetPage();
	break;
	case 'news':
		include_once('includes/pages/adm/ShowNewsPage.php');
		ShowNewsPage();
	break;
	case 'overview':
		include_once('includes/pages/adm/ShowOverviewPage.php');
		ShowOverviewPage();
	break;
	case 'clearcache':
		include_once('includes/pages/adm/ShowClearCachePage.php');
		ShowClearCachePage();
	break;
	case 'universe':
		include_once('includes/pages/adm/ShowUniversePage.php');
		ShowUniversePage();
	break;
	case 'multiips':
		include_once('includes/pages/adm/ShowMultiIPPage.php');
		ShowMultiIPPage();
	break;
	case 'log':
		include_once('includes/pages/adm/ShowLogPage.php');
		ShowLog();
	break;
	case 'cronjob':
		include_once('includes/pages/adm/ShowCronjobPage.php');
		ShowCronjob();
	break;
	case 'giveaway':
		include_once('includes/pages/adm/ShowGiveawayPage.php');
		ShowGiveaway();
	break;
	case 'autocomplete':
		include_once('includes/pages/adm/ShowAutoCompletePage.php');
		ShowAutoCompletePage();
	break;
	case 'dump':
		include_once('includes/pages/adm/ShowDumpPage.php');
		ShowDumpPage();
	break;
	case 'combatEngine':
		include_once('includes/pages/adm/ShowCombatEnginePage.php');
		ShowCombatEnginePage();
	break;
	case 'expeditionStats':
		include_once('includes/pages/adm/ShowExpeditionStatsPage.php');
		ShowExpeditionStatsPage();
	break;
	case 'expeditions':
		include_once('includes/pages/adm/ShowExpeditionsPage.php');
		ShowExpeditionsPage();
	break;
	default:
		// Unknown or retired route: show the overview and highlight it in the sidebar.
		define('ADMIN_ROUTE', 'overview');
		include_once('includes/pages/adm/ShowOverviewPage.php');
		ShowOverviewPage();
	break;
}
} catch (AdminInputError $e) {
	if ($page === 'qeditor') {
		http_response_code(422);
		exit($e->getMessage());
	}
	template::printMessage($e->getMessage());
} catch (Exception $e) {
	if ($e->getMessage() !== 'Permission error!') {
		throw $e;
	}
	http_response_code(403);
	template::printMessage($LNG['admin_denied']);
}
