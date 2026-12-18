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

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

require_once ROOT_PATH . 'includes/classes/RankingDraw.class.php';

function ShowStatsPage()
{
	global $LNG;

	$config = Config::get(Universe::getEmulated());

	$today = (new DateTimeImmutable('now', new DateTimeZone($config->timezone)))->format('Y-m-d');
	$notice = '';
	$error = '';
	$draw = [
		'ranking_draw_points' => $config->ranking_draw_points,
		'ranking_draw_date' => $config->ranking_draw_date,
	];
	// Selecting the admin universe already closed session writes. Bind the form to that session and universe.
	$token = adminToken('statsconf');

	$config_after = [];
	if ($_POST) {
		if ($token === '' || !is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
			$error = $LNG['cs_form_expired'] ?? 'Please reload the page.';
		} elseif (isset($_POST['draw'])) {
			$config_before = $draw;
			if ($_POST['draw'] === 'disable') {
				$config_after = ['ranking_draw_points' => 0, 'ranking_draw_date' => ''];
			} elseif ($_POST['draw'] === 'save') {
				$points = is_string($_POST['points'] ?? null) ? trim($_POST['points']) : '';
				$date = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
				$config_after = RankingDraw::settings($points, $date, $today);
				if (!$config_after) {
					$error = $LNG['cs_draw_invalid'] ?? 'Invalid minimum or date.';
				}
			}
		} elseif (isset($_POST['stat_settings'], $_POST['stat_level'])) {
			$level = AdminInput::number('stat_level', AUTH_ADM);
			$config_before = [
				'stat_settings' => $config->stat_settings,
				'stat' => $config->stat,
				'stat_level' => $config->stat_level,
			];
			$config_after = [
				'stat_settings' => AdminInput::number('stat_settings', 4294967295, 1),
				'stat' => $level ? 1 : 0,
				'stat_level' => $level ?: AUTH_MOD,
			];
			foreach (['ranking_corsair', 'ranking_staff', 'ranking_admin'] as $key) {
				$config_before[$key] = $config->$key;
				$config_after[$key] = AdminInput::number($key, 2);
			}
		}
	}

	if ($config_after) {
		foreach($config_after as $key => $value)
		{
			$config->$key	= $value;
		}
		$config->save();
		
		$LOG = new Log(3);
		$LOG->target = 2;
		$LOG->old = $config_before;
		$LOG->new = $config_after;
		$LOG->save();
		$notice = $LNG['cs_saved'] ?? 'Settings saved.';
	}
	
	$template	= new template();


	$template->assign_vars(array(	
		'statsToken' => $token,
		'statsNotice' => $notice,
		'statsError' => $error,
		'drawPoints' => $config->ranking_draw_points ?: '',
		'drawDate' => $config->ranking_draw_date,
		'drawToday' => $today,
		'drawLimit' => RankingDraw::MAX_POINTS,
		'stat_level' => $config->stat ? ($config->stat_level == AUTH_OPS ? AUTH_ADM : $config->stat_level) : 0,
		'stat_settings' => $config->stat_settings,
		'roleSettings' => [
			'ranking_corsair' => $config->ranking_corsair,
			'ranking_staff' => $config->ranking_staff,
			'ranking_admin' => $config->ranking_admin,
		],
		'cs_point_per_resources_used'		=> $LNG['cs_point_per_resources_used'],
		'cs_title'							=> $LNG['cs_title'],
		'cs_resources'						=> $LNG['cs_resources'],
		'cs_save_changes'					=> $LNG['cs_save_changes'],

	));
		
	$template->show('StatsPage.tpl');
}