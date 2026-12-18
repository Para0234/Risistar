<?php

require_once ROOT_PATH.'includes/classes/CombatEngine.class.php';

/** Combat engine: the level every battle is played at, the timing of real battles and the bench. Moderators see it;
 * only administrators change it or run the bench. */
function ShowCombatEnginePage()
{
	global $USER, $LNG;

	if (!allowedTo('ShowCombatEnginePage')) {
		throw new Exception('Permission error!');
	}
	$canChange	= StaffRoles::isAdmin((int) $USER['authlevel']);

	$config		= Config::get(ROOT_UNI);
	$message	= '';
	$bench		= null;
	$benchLevel	= null;

	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (HTTP::_GP('sid', '') !== session_id() || !$canChange) {
			throw new Exception('Permission error!');
		}
		$before	= array('combat_engine_level' => $config->combat_engine_level, 'combat_telemetry_until' => $config->combat_telemetry_until);
		$action	= HTTP::_GP('action', '');
		$level	= HTTP::_GP('level', -1);
		// A change is followed by a redirect: reloading the page afterwards must not send the change again
		// (a level picked by mistake would come back at every refresh).
		if ($action === 'level' && isset(CombatEngine::LEVELS[$level])) {
			$config->combat_engine_level	= $level;
			$config->save();
			Log::settings($before, array('combat_engine_level' => $level) + $before);
			HTTP::redirectTo('admin.php?page=combatEngine&done=saved');
		} elseif ($action === 'timing_on' || $action === 'timing_off') {
			$config->combat_telemetry_until	= $action === 'timing_on' ? TIMESTAMP + CombatEngine::TELEMETRY_HOURS * 3600 : 0;
			$config->save();
			Log::settings($before, array('combat_telemetry_until' => $config->combat_telemetry_until) + $before);
			HTTP::redirectTo('admin.php?page=combatEngine&done=saved');
		} elseif ($action === 'clear') {
			CombatEngine::clear();
			HTTP::redirectTo('admin.php?page=combatEngine&done=cleared');
		} elseif ($action === 'bench' && isset(CombatEngine::LEVELS[$level])) {
			// this request plays at the level asked for, whatever the level of the game
			$benchLevel	= CombatEngine::defineLevel($level);
			$bench		= CombatEngine::bench();
		}
	}

	$done		= HTTP::_GP('done', '');
	if ($done === 'saved' || $done === 'cleared') {
		$message	= $LNG['ce_'.$done];
	}

	$until		= CombatEngine::telemetryUntil();
	$failures = CombatEngine::failures((int) HTTP::_GP('before', 0));
	$more = count($failures) > 50;
	if ($more) {
		array_pop($failures);
	}
	foreach ($failures as &$failure) {
		$failure['date'] = _date($LNG['php_tdformat'], $failure['time'], $USER['timezone']);
	}
	unset($failure);
	$template	= new template();
	$template->assign_vars(array(
		'sid'			=> session_id(),
		'canChange'		=> $canChange,
		'message'		=> $message,
		'level'			=> CombatEngine::chosenLevel(),
		'levels'		=> array_keys(CombatEngine::LEVELS),
		'timingOn'		=> $until > TIMESTAMP,
		'timingUntil'	=> $until > TIMESTAMP ? _date($LNG['php_tdformat'], $until, $USER['timezone']) : '',
		'timingHours'	=> CombatEngine::TELEMETRY_HOURS,
		'failures' => $failures,
		'older' => $more ? end($failures)['id'] : 0,
		'summary'		=> CombatEngine::summary(),
		'bench'			=> $bench,
		'benchLevel'	=> $benchLevel,
		'benchBudget'	=> (int) CombatEngine::BENCH_BUDGET,
	));
	$template->show('CombatEnginePage.tpl');
}
