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

function ShowConfigUniPage()
{
	if ($_POST) {
		requireAdminToken(true);
	}

	global $LNG, $USER;

	$config = Config::get(Universe::getEmulated());
	
	if (!empty($_POST))
	{
		$config_before = array(
			'noobprotectiontime'	=> $config->noobprotectiontime,
			'noobprotectionmulti'	=> $config->noobprotectionmulti,
			'noobprotection'		=> $config->noobprotection,
			'Defs_Cdr'				=> $config->Defs_Cdr,
			'Fleet_Cdr'				=> $config->Fleet_Cdr,
			'game_disable'			=> $config->game_disable,
			'close_reason'			=> $config->close_reason,
			'OverviewNewsFrame'		=> $config->OverviewNewsFrame,
			'reg_closed'			=> $config->reg_closed,
			'OverviewNewsText'		=> $config->OverviewNewsText,
			'uni_name'				=> $config->uni_name,
			'forum_url'				=> $config->forum_url,
			'game_speed'			=> $config->game_speed,
			'fleet_speed'			=> $config->fleet_speed,
			'resource_multiplier'	=> $config->resource_multiplier,
			'storage_multiplier'	=> $config->storage_multiplier,
			'halt_speed'			=> $config->halt_speed,
			'energySpeed'			=> $config->energySpeed,
			'initial_fields'		=> $config->initial_fields,
			'metal_basic_income'	=> $config->metal_basic_income,
			'crystal_basic_income'	=> $config->crystal_basic_income,
			'deuterium_basic_income'=> $config->deuterium_basic_income,
			'debug'					=> $config->debug,
			'adm_attack'			=> $config->adm_attack,
			'lang'					=> $config->lang,
			'min_build_time'		=> $config->min_build_time,
			'user_valid'			=> $config->user_valid,
			'trade_charge'			=> $config->trade_charge,
			'trade_allowed_ships'	=> $config->trade_allowed_ships,
			'max_galaxy'			=> $config->max_galaxy,
			'max_system'			=> $config->max_system,
			'spawn_center'				=> $config->spawn_center,
			'spawn_width'				=> $config->spawn_width,
			'spawn_grow'				=> $config->spawn_grow,
			'spawn_fill'				=> $config->spawn_fill,
			'spawn_reserved'			=> $config->spawn_reserved,
			'spawn_neighbours'			=> $config->spawn_neighbours,
			'spawn_one_per_system'		=> $config->spawn_one_per_system,
			'max_planets'			=> $config->max_planets,
			'min_player_planets'	=> $config->min_player_planets,
			'planets_tech'			=> $config->planets_tech,
			'planets_officier'		=> $config->planets_officier,
			'planets_per_tech'		=> $config->planets_per_tech,
			'planet_factor'			=> $config->planet_factor,
			'max_elements_build'	=> $config->max_elements_build,
			'max_elements_tech'		=> $config->max_elements_tech,
			'build_cancel_refund'	=> $config->build_cancel_refund,
			'research_cancel_refund'	=> $config->research_cancel_refund,
			'max_elements_ships'	=> $config->max_elements_ships,
			'max_overflow'			=> $config->max_overflow,
			'moon_factor'			=> $config->moon_factor,
			'moon_chance'			=> $config->moon_chance,
			'darkmatter_cost_trader'=> $config->darkmatter_cost_trader,
			'trader_fee'			=> $config->trader_fee,
			'factor_university'		=> $config->factor_university,
			'max_fleets_per_acs'	=> $config->max_fleets_per_acs,
			'vmode_min_time'		=> $config->vmode_min_time,
			'gate_wait_time'		=> $config->gate_wait_time,
			'metal_start'			=> $config->metal_start,
			'crystal_start'			=> $config->crystal_start,
			'deuterium_start'		=> $config->deuterium_start,
			'darkmatter_start'		=> $config->darkmatter_start,
			'debris_moon'			=> $config->debris_moon,
			'deuterium_cost_galaxy'	=> $config->deuterium_cost_galaxy,
			'silo_factor'			=> $config->silo_factor,
			'max_dm_missions'		=> $config->max_dm_missions,
			'alliance_create_min_points' => $config->alliance_create_min_points,
			'alliance_max_members' => $config->alliance_max_members,
			'alliance_hostile_fleets' => $config->alliance_hostile_fleets,
			'activity_mode'			=> $config->activity_mode,
			'galaxy_star_minutes'	=> $config->galaxy_star_minutes,
			'galaxy_activity_minutes'	=> $config->galaxy_activity_minutes,
			'galaxy_activity_steps'	=> $config->galaxy_activity_steps,
			'activity_galaxy_minutes'	=> $config->activity_galaxy_minutes,
			'activity_steps'		=> $config->activity_steps,
			'attack_pause_from'		=> $config->attack_pause_from,
			'attack_pause_to'		=> $config->attack_pause_to,
			'attack_pause_recall'	=> $config->attack_pause_recall,
			'max_fleet_per_build'   => $config->max_fleet_per_build,
		);
		
		$game_disable			= isset($_POST['closed']) && $_POST['closed'] == 'on' ? 1 : 0;
		$noobprotection 		= isset($_POST['noobprotection']) && $_POST['noobprotection'] == 'on' ? 1 : 0;
		$debug 					= isset($_POST['debug']) && $_POST['debug'] == 'on' ? 1 : 0;
		$adm_attack 			= isset($_POST['adm_attack']) && $_POST['adm_attack'] == 'on' ? 1 : 0;		
		$OverviewNewsFrame  	= isset($_POST['newsframe']) && $_POST['newsframe'] == 'on' ? 1 : 0;
		$reg_closed 			= isset($_POST['reg_closed']) && $_POST['reg_closed'] == 'on' ? 1 : 0;
		$user_valid				= isset($_POST['user_valid']) && $_POST['user_valid'] == 'on' ? 1 : 0;
		$debris_moon			= AdminInput::number('debris_moon', 100);
		
		$OverviewNewsText		= $_POST['NewsText'];
		$close_reason			= HTTP::_GP('close_reason', '', true);
		$uni_name				= HTTP::_GP('uni_name', '', true);
		$forum_url 				= HTTP::_GP('forum_url', '', true);
		$game_speed 			= (2500 * AdminInput::number('game_speed', PHP_INT_MAX / 2500, 0.001, 3));
		$fleet_speed 			= (2500 * AdminInput::number('fleet_speed', PHP_INT_MAX / 2500, 0.001, 3));
		$resource_multiplier	= AdminInput::number('resource_multiplier', 65535);
        $storage_multiplier   	= AdminInput::number('storage_multiplier', 65535);
		$halt_speed				= AdminInput::number('halt_speed', 65535);
		$energySpeed			= AdminInput::number('energySpeed', 32767);
		$initial_fields			= AdminInput::number('initial_fields', 65535);
		$metal_basic_income		= AdminInput::number('metal_basic_income', 2147483647);
		$crystal_basic_income	= AdminInput::number('crystal_basic_income', 2147483647);
		$deuterium_basic_income	= AdminInput::number('deuterium_basic_income', 2147483647);
		$lang					= HTTP::_GP('lang', '');
		$Defs_Cdr				= AdminInput::number('Defs_Cdr', 100);
		$Fleet_Cdr				= AdminInput::number('Fleet_Cdr', 100);
		$noobprotectiontime		= AdminInput::number('noobprotectiontime', 2147483647);
		$noobprotectionmulti	= AdminInput::number('noobprotectionmulti', 2147483647);
		$min_build_time			= AdminInput::number('min_build_time', 127);
		$trade_allowed_ships	= HTTP::_GP('trade_allowed_ships', '');
		$trade_charge			= AdminInput::number('trade_charge', 100, 0, 2);
		$max_galaxy				= AdminInput::number('max_galaxy', 255, 1);
		$max_system				= AdminInput::number('max_system', 65535, 1);
		$max_planets			= AdminInput::number('max_planets', 255, 1);
		$min_player_planets		= AdminInput::number('min_player_planets', 255);
		$planets_tech			= AdminInput::number('planets_tech', 127);
		$planets_officier		= AdminInput::number('planets_officier', 127);
		$planets_per_tech		= AdminInput::number('planets_per_tech', 9.9, 0, 1);
		$planet_factor			= AdminInput::number('planet_factor', 9.9, 0, 1);
		$max_elements_build		= AdminInput::number('max_elements_build', 255);
		$max_elements_tech		= AdminInput::number('max_elements_tech', 255);
		$build_cancel_refund	= AdminInput::number('build_cancel_refund', 100);
		$research_cancel_refund	= AdminInput::number('research_cancel_refund', 100);
		$max_elements_ships		= AdminInput::number('max_elements_ships', 255);
		$max_overflow			= AdminInput::number('max_overflow', 9.9, 0, 1);
		$moon_factor			= AdminInput::number('moon_factor', 9.9, 0, 1);
		$moon_chance			= AdminInput::number('moon_chance', 100);
		$darkmatter_cost_trader	= AdminInput::number('darkmatter_cost_trader', 4294967295);
		$trader_fee				= AdminInput::number('trader_fee', 99);
		$factor_university		= AdminInput::number('factor_university', 255);
		$max_fleets_per_acs		= AdminInput::number('max_fleets_per_acs', 255);
		$vmode_min_time			= AdminInput::number('vmode_min_time', 2147483647);
		$gate_wait_time			= AdminInput::number('gate_wait_time', 2147483647);
		$metal_start			= AdminInput::number('metal_start', 4294967295);
		$crystal_start			= AdminInput::number('crystal_start', 4294967295);
		$deuterium_start		= AdminInput::number('deuterium_start', 4294967295);
		$darkmatter_start		= AdminInput::number('darkmatter_start', 4294967295);
		$deuterium_cost_galaxy	= AdminInput::number('deuterium_cost_galaxy', 4294967295);
		$max_fleet_per_build	= AdminInput::number('max_fleet_per_build', PHP_INT_MAX);
		$silo_factor			= AdminInput::number('silo_factor', 255);
		$max_dm_missions		= AdminInput::number('max_dm_missions', 255);
		$alliance_create_min_points = AdminInput::number('alliance_create_min_points', PHP_INT_MAX);
		$alliance_max_members = AdminInput::number('alliance_max_members', 65535);
		$alliance_hostile_fleets = AdminInput::number('alliance_hostile_fleets', 2);
		$galaxy_star_minutes = AdminInput::number('galaxy_star_minutes', 1440, 1);
		$galaxy_activity_minutes = AdminInput::number('galaxy_activity_minutes', 1440, 1);
		$rawSteps = trim(HTTP::_GP('galaxy_activity_steps', ''));
		$steps = PlanetActivity::steps($rawSteps);
		$galaxy_activity_steps = implode(',', $steps);
		if ($galaxy_star_minutes > $galaxy_activity_minutes || strlen($galaxy_activity_steps) > 60
			|| ($rawSteps !== '' && (!$steps || min($steps) <= $galaxy_star_minutes || max($steps) > $galaxy_activity_minutes))) {
			throw new AdminInputError($LNG['se_galaxy_activity_bad']);
		}
		$activity_mode			= AdminInput::number('activity_mode', PlanetActivity::REPORTS);
		$activity_galaxy_minutes	= AdminInput::number('activity_galaxy_minutes', 1440, 1);
		$activity_steps			= implode(',', PlanetActivity::steps(HTTP::_GP('activity_steps', '')));
		if ($activity_steps === '' || strlen($activity_steps) > 60) {
			throw new AdminInputError($LNG['se_activity_steps_bad']);
		}
		$attack_pause_from		= AdminInput::dateTime('attack_pause_from', $USER['timezone']);
		$attack_pause_to		= AdminInput::dateTime('attack_pause_to', $USER['timezone']);
		$attack_pause_recall	= AdminInput::number('attack_pause_recall', 9999);
		if (($attack_pause_from || $attack_pause_to) && ($attack_pause_from === 0 || $attack_pause_to <= $attack_pause_from)) {
			throw new AdminInputError($LNG['se_attack_pause_bad']);
		}
			
		$config_after = array(
			'noobprotectiontime'	=> $noobprotectiontime,
			'noobprotectionmulti'	=> $noobprotectionmulti,
			'noobprotection'		=> $noobprotection,
			'Defs_Cdr'				=> $Defs_Cdr,
			'Fleet_Cdr'				=> $Fleet_Cdr,
			'game_disable'			=> $game_disable,
			'close_reason'			=> $close_reason,
			'OverviewNewsFrame'		=> $OverviewNewsFrame,
			'reg_closed'			=> $reg_closed,
			'OverviewNewsText'		=> $OverviewNewsText,
			'uni_name'				=> $uni_name,
			'forum_url'				=> $forum_url,
			'game_speed'			=> $game_speed,
			'fleet_speed'			=> $fleet_speed,
			'resource_multiplier'	=> $resource_multiplier,
			'storage_multiplier'	=> $storage_multiplier,
			'halt_speed'			=> $halt_speed,
			'energySpeed'			=> $energySpeed,
			'initial_fields'		=> $initial_fields,
			'metal_basic_income'	=> $metal_basic_income,
			'crystal_basic_income'	=> $crystal_basic_income,
			'deuterium_basic_income'=> $deuterium_basic_income,
			'debug'					=> $debug,
			'adm_attack'			=> $adm_attack,
			'lang'					=> $lang,
			'min_build_time'		=> $min_build_time,
			'user_valid'			=> $user_valid,
			'trade_charge'			=> $trade_charge,
			'trade_allowed_ships'	=> $trade_allowed_ships,
			'max_galaxy'			=> $max_galaxy,
			'max_system'			=> $max_system,
			'spawn_center'				=> AdminInput::number('spawn_center', $max_system, 1),
			'spawn_width'				=> AdminInput::number('spawn_width', $max_system),
			'spawn_grow'				=> AdminInput::number('spawn_grow', $max_system),
			'spawn_fill'				=> AdminInput::number('spawn_fill', 100, 1),
			'spawn_reserved'			=> AdminInput::number('spawn_reserved', $max_system),
			'spawn_neighbours'			=> ($_POST['spawn_neighbours'] ?? '') === 'on' ? 1 : 0,
			'spawn_one_per_system'		=> ($_POST['spawn_one_per_system'] ?? '') === 'on' ? 1 : 0,
			'max_planets'			=> $max_planets,
			'min_player_planets'	=> $min_player_planets,
			'planets_tech'			=> $planets_tech,
			'planets_officier'		=> $planets_officier,
			'planets_per_tech'		=> $planets_per_tech,
			'planet_factor'			=> $planet_factor,
			'max_elements_build'	=> $max_elements_build,
			'max_elements_tech'		=> $max_elements_tech,
			'build_cancel_refund'	=> $build_cancel_refund,
			'research_cancel_refund'	=> $research_cancel_refund,
			'max_elements_ships'	=> $max_elements_ships,
			'max_overflow'			=> $max_overflow,
			'moon_factor'			=> $moon_factor,
			'moon_chance'			=> $moon_chance,
			'darkmatter_cost_trader'=> $darkmatter_cost_trader,
			'trader_fee'			=> $trader_fee,
			'factor_university'		=> $factor_university,
			'max_fleets_per_acs'	=> $max_fleets_per_acs,
			'vmode_min_time'		=> $vmode_min_time,
			'gate_wait_time'		=> $gate_wait_time,
			'metal_start'			=> $metal_start,
			'crystal_start'			=> $crystal_start,
			'deuterium_start'		=> $deuterium_start,
			'darkmatter_start'		=> $darkmatter_start,
			'debris_moon'			=> $debris_moon,
			'deuterium_cost_galaxy'	=> $deuterium_cost_galaxy,
			'silo_factor'			=> $silo_factor,
			'max_dm_missions'		=> $max_dm_missions,
			'alliance_create_min_points' => $alliance_create_min_points,
			'alliance_max_members' => $alliance_max_members,
			'alliance_hostile_fleets' => $alliance_hostile_fleets,
			'activity_mode'			=> $activity_mode,
			'galaxy_star_minutes'	=> $galaxy_star_minutes,
			'galaxy_activity_minutes'	=> $galaxy_activity_minutes,
			'galaxy_activity_steps'	=> $galaxy_activity_steps,
			'activity_galaxy_minutes'	=> $activity_galaxy_minutes,
			'activity_steps'		=> $activity_steps,
			'attack_pause_from'		=> $attack_pause_from,
			'attack_pause_to'		=> $attack_pause_to,
			'attack_pause_recall'	=> $attack_pause_recall,
			'max_fleet_per_build'	=> $max_fleet_per_build
        );


		foreach($config_after as $key => $value)
		{
			$config->$key	= $value;
		}
		// New launches stay blocked even if the recall of existing flights fails.
		$config->save();
		$recallFailed = $attack_pause_to > TIMESTAMP && !AttackPause::tryRecall(Universe::getEmulated());

		$LOG = new Log(3);
		$LOG->target = 1;
		$LOG->old = $config_before;
		$LOG->new = $config_after;
		$LOG->save();

		if($config->adm_attack == 0)
			$GLOBALS['DATABASE']->query("UPDATE ".USERS." SET `authattack` = '0' WHERE `universe` = '".Universe::getEmulated()."';");
	}
	
	$template	= new template();
	$template->loadscript('../base/jquery.autosize-min.js');
	$template->execscript('$(\'textarea\').autosize();');

	$localTime = static fn($time) => $time ? (new DateTime('@'.$time))->setTimezone(new DateTimeZone($USER['timezone']))->format('Y-m-d\TH:i') : '';
	$template->assign_vars(array(
		'se_server_parameters'			=> $LNG['se_server_parameters'],
		'se_game_name'					=> $LNG['se_game_name'],
		'se_uni_name'					=> $LNG['se_uni_name'],
		'se_cookie_advert'				=> $LNG['se_cookie_advert'],
		'se_lang'						=> $LNG['se_lang'],
		'se_general_speed'				=> $LNG['se_general_speed'],
		'se_fleet_speed'				=> $LNG['se_fleet_speed'],
		'se_energy_speed'				=> $LNG['se_energy_speed'],
		'se_halt_speed'					=> $LNG['se_halt_speed'],
		'se_normal_speed'				=> $LNG['se_normal_speed'],
		'se_normal_speed_fleet'			=> $LNG['se_normal_speed_fleet'],
		'se_resources_producion_speed'	=> $LNG['se_resources_producion_speed'],
		'se_storage_producion_speed'	=> $LNG['se_storage_producion_speed'],
		'se_normal_speed_resoruces'		=> $LNG['se_normal_speed_resoruces'],
		'se_normal_speed_halt'			=> $LNG['se_normal_speed_halt'],
		'se_forum_link'					=> $LNG['se_forum_link'	],
		'se_server_op_close'			=> $LNG['se_server_op_close'],
		'se_server_status_message'		=> $LNG['se_server_status_message'],
		'se_server_planet_parameters'	=> $LNG['se_server_planet_parameters'],
		'se_initial_fields'				=> $LNG['se_initial_fields'],
		'se_metal_production'			=> $LNG['se_metal_production'],
		'se_admin_protection'			=> $LNG['se_admin_protection'],
		'se_crystal_production'			=> $LNG['se_crystal_production'],
		'se_deuterium_production'		=> $LNG['se_deuterium_production'],
		'se_several_parameters'			=> $LNG['se_several_parameters'],
		'se_min_build_time'				=> $LNG['se_min_build_time'],
		'se_reg_closed'					=> $LNG['se_reg_closed'],
		'se_verfiy_mail'				=> $LNG['se_verfiy_mail'],
		'se_min_build_time_info'		=> $LNG['se_min_build_time_info'],
		'se_verfiy_mail_info'			=> $LNG['se_verfiy_mail_info'],
		'se_fields'						=> $LNG['se_fields'],
		'se_per_hour'					=> $LNG['se_per_hour'],
		'se_debug_mode'					=> $LNG['se_debug_mode'],
		'se_title_admins_protection'	=> $LNG['se_title_admins_protection'],
		'se_debug_message'				=> $LNG['se_debug_message'],
		'se_ships_cdr_message'			=> $LNG['se_ships_cdr_message'],
		'se_def_cdr_message'			=> $LNG['se_def_cdr_message'],
		'se_ships_cdr'					=> $LNG['se_ships_cdr'],
		'se_def_cdr'					=> $LNG['se_def_cdr'],
		'se_noob_protect'				=> $LNG['se_noob_protect'],
		'se_noob_protect3'				=> $LNG['se_noob_protect3'],
		'se_noob_protect2'				=> $LNG['se_noob_protect2'],
		'se_noob_protect_e2'			=> $LNG['se_noob_protect_e2'],
		'se_noob_protect_e3'			=> $LNG['se_noob_protect_e3'],
		'se_trader_head'				=> $LNG['se_trader_head'],
		'se_trader_ships'				=> $LNG['se_trader_ships'],
		'se_trader_charge'				=> $LNG['se_trader_charge'],
		'se_news_head'					=> $LNG['se_news_head'],
		'se_news_active'				=> $LNG['se_news_active'],
		'se_news_info'					=> $LNG['se_news_info'],
		'se_news'						=> $LNG['se_news'],
		'se_news_limit'					=> $LNG['se_news_limit'],
		'se_recaptcha_head'				=> $LNG['se_recaptcha_head'],
		'se_recaptcha_active'			=> $LNG['se_recaptcha_active'],
		'se_recaptcha_desc'				=> $LNG['se_recaptcha_desc'],
		'se_recaptcha_public'			=> $LNG['se_recaptcha_public'],
		'se_recaptcha_private'			=> $LNG['se_recaptcha_private'],
		'se_smtp'						=> $LNG['se_smtp'],
		'se_mail_active'				=> $LNG['se_mail_active'],
		'se_mail_use'					=> $LNG['se_mail_use'],
		'se_smail_path'					=> $LNG['se_smail_path'],
		'se_smtp_info'					=> $LNG['se_smtp_info'],
		'se_smtp_host'					=> $LNG['se_smtp_host'],
		'se_smtp_host_info'				=> $LNG['se_smtp_host_info'],
		'se_smtp_ssl'					=> $LNG['se_smtp_ssl'],
		'se_smtp_ssl_info'				=> $LNG['se_smtp_ssl_info'],
		'se_smtp_port'					=> $LNG['se_smtp_port'],
		'se_smtp_port_info'				=> $LNG['se_smtp_port_info'],
		'se_smtp_user'					=> $LNG['se_smtp_user'],
		'se_smtp_pass'					=> $LNG['se_smtp_pass'],
		'se_smtp_sendmail'				=> $LNG['se_smtp_sendmail'],
		'se_smtp_sendmail_info'			=> $LNG['se_smtp_sendmail_info'],
		'se_google'						=> $LNG['se_google'],
		'se_google_active'				=> $LNG['se_google_active'],
		'se_google_info'				=> $LNG['se_google_info'],
		'se_google_key'					=> $LNG['se_google_key'],
		'se_google_key_info'			=> $LNG['se_google_key_info'],
		'se_save_parameters'			=> $LNG['se_save_parameters'],
		'se_max_galaxy'					=> $LNG['se_max_galaxy'],
		'se_max_galaxy_info'			=> $LNG['se_max_galaxy_info'],
		'se_max_system'					=> $LNG['se_max_system'],
		'se_max_system_info'			=> $LNG['se_max_system_info'],
		'se_max_planets'				=> $LNG['se_max_planets'],
		'se_max_planets_info'			=> $LNG['se_max_planets_info'],
		'se_min_player_planets'			=> $LNG['se_min_player_planets'],
		'se_max_player_planets_info'	=> $LNG['se_max_player_planets_info'],
		'se_max_player_planets'			=> $LNG['se_max_player_planets'],
		'se_min_player_planets_info'	=> $LNG['se_min_player_planets_info'],
		'se_planet_factor'				=> $LNG['se_planet_factor'],
		'se_planet_factor_info'			=> $LNG['se_planet_factor_info'],
		'se_max_elements_build'			=> $LNG['se_max_elements_build'],
		'se_max_elements_build_info'	=> $LNG['se_max_elements_build_info'],
		'se_max_elements_tech'			=> $LNG['se_max_elements_tech'],
		'se_max_elements_tech_info'		=> $LNG['se_max_elements_tech_info'],
		'se_build_cancel_refund'		=> $LNG['se_build_cancel_refund'],
		'se_build_cancel_refund_info'	=> $LNG['se_build_cancel_refund_info'],
		'se_research_cancel_refund'		=> $LNG['se_research_cancel_refund'],
		'se_research_cancel_refund_info'	=> $LNG['se_research_cancel_refund_info'],
		'se_max_elements_ships'			=> $LNG['se_max_elements_ships'],
		'se_max_elements_ships_info'	=> $LNG['se_max_elements_ships_info'],
		'se_max_fleet_per_build'		=> $LNG['se_max_fleet_per_build'],
		'se_max_fleet_per_build_info'	=> $LNG['se_max_fleet_per_build_info'],
		'se_max_overflow'				=> $LNG['se_max_overflow'],
		'se_max_overflow_info'			=> $LNG['se_max_overflow_info'],
		'se_moon_factor'				=> $LNG['se_moon_factor'],
		'se_moon_factor_info'			=> $LNG['se_moon_factor_info'],
		'se_moon_chance'				=> $LNG['se_moon_chance'],
		'se_moon_chance_info'			=> $LNG['se_moon_chance_info'],
		'se_darkmatter_cost_trader'		=> $LNG['se_darkmatter_cost_trader'],
		'se_darkmatter_cost_trader_info'=> $LNG['se_darkmatter_cost_trader_info'],
		'se_trader_fee'					=> $LNG['se_trader_fee'],
		'se_trader_fee_info'			=> $LNG['se_trader_fee_info'],
		'se_factor_university'			=> $LNG['se_factor_university'],
		'se_factor_university_info'		=> $LNG['se_factor_university_info'],
		'se_max_fleets_per_acs'			=> $LNG['se_max_fleets_per_acs'],
		'se_max_fleets_per_acs_info'	=> $LNG['se_max_fleets_per_acs_info'],
		'se_vmode_min_time'				=> $LNG['se_vmode_min_time'],
		'se_vmode_min_time_info'		=> $LNG['se_vmode_min_time_info'],
		'se_gate_wait_time'				=> $LNG['se_gate_wait_time'],
		'se_gate_wait_time_info'		=> $LNG['se_gate_wait_time_info'],
		'se_metal_start'				=> $LNG['se_metal_start'],
		'se_metal_start_info'			=> $LNG['se_metal_start_info'],
		'se_crystal_start'				=> $LNG['se_crystal_start'],
		'se_crystal_start_info'			=> $LNG['se_crystal_start_info'],
		'se_deuterium_start'			=> $LNG['se_deuterium_start'],
		'se_deuterium_start_info'		=> $LNG['se_deuterium_start_info'],
		'se_darkmatter_start'			=> $LNG['se_darkmatter_start'],
		'se_darkmatter_start_info'		=> $LNG['se_darkmatter_start_info'],
		'se_debris_moon'				=> $LNG['se_debris_moon'],
		'se_debris_moon_info'			=> $LNG['se_debris_moon_info'],
		'se_deuterium_cost_galaxy'		=> $LNG['se_deuterium_cost_galaxy'],
		'se_deuterium_cost_galaxy_info'	=> $LNG['se_deuterium_cost_galaxy_info'],
		'se_buildlist'					=> $LNG['se_buildlist'],
		'Deuterium'						=> $LNG['tech'][903],
		'Darkmatter'					=> $LNG['tech'][921],
		'se_ref'						=> $LNG['se_ref'],
		'se_ref_active'					=> $LNG['se_ref_active'],
		'se_ref_active_info'			=> $LNG['se_ref_active_info'],
		'se_ref_max_referals'			=> $LNG['se_ref_max_referals'],
		'se_ref_max_referals_info'		=> $LNG['se_ref_max_referals_info'],
		'se_ref_bonus'					=> $LNG['se_ref_bonus'],
		'se_ref_bonus_info'				=> $LNG['se_ref_bonus_info'],
		'se_ref_minpoints'				=> $LNG['se_ref_minpoints'],
		'se_ref_minpoints_info'			=> $LNG['se_ref_minpoints_info'],
		'se_silo_factor'				=> $LNG['se_silo_factor'],
		'se_silo_factor_info'			=> $LNG['se_silo_factor_info'],
		'se_max_dm_missions'			=> $LNG['se_max_dm_missions'],
		'se_alliance_create_min_points' => $LNG['se_alliance_create_min_points'],
		'se_alliance_max_members' => $LNG['se_alliance_max_members'],
		'se_alliance_hostile_fleets' => $LNG['se_alliance_hostile_fleets'],
		'alliance_hostile_options' => $LNG['se_alliance_hostile_options'],
		'se_activity_head'			=> $LNG['se_activity_head'],
		'se_activity_mode'			=> $LNG['se_activity_mode'],
		'activity_modes'			=> $LNG['se_activity_modes'],
		'se_galaxy_star_minutes'	=> $LNG['se_galaxy_star_minutes'],
		'se_galaxy_activity_minutes'	=> $LNG['se_galaxy_activity_minutes'],
		'se_galaxy_activity_steps'	=> $LNG['se_galaxy_activity_steps'],
		'se_galaxy_activity_steps_info' => $LNG['se_galaxy_activity_steps_info'],
		'se_activity_galaxy_minutes'	=> $LNG['se_activity_galaxy_minutes'],
		'se_activity_galaxy_minutes_info'	=> $LNG['se_activity_galaxy_minutes_info'],
		'se_activity_steps'			=> $LNG['se_activity_steps'],
		'se_activity_steps_info'	=> $LNG['se_activity_steps_info'],
		'recallWarning' => !empty($recallFailed) ? $LNG['se_attack_pause_failed'] : '',
		'se_attack_pause_head'		=> $LNG['se_attack_pause_head'],
		'se_attack_pause_from'		=> $LNG['se_attack_pause_from'],
		'se_attack_pause_to'		=> $LNG['se_attack_pause_to'],
		'se_attack_pause_info'		=> $LNG['se_attack_pause_info'],
		'se_attack_pause_recall'	=> $LNG['se_attack_pause_recall'],
		'se_attack_pause_recall_info'	=> $LNG['se_attack_pause_recall_info'],
		'game_name'						=> $config->game_name,
		'uni_name'						=> $config->uni_name,
		'game_speed'					=> ($config->game_speed / 2500),
		'fleet_speed'					=> ($config->fleet_speed / 2500),
		'resource_multiplier'			=> $config->resource_multiplier,
		'storage_multiplier'			=> $config->storage_multiplier,
		'halt_speed'					=> $config->halt_speed,
		'energySpeed'					=> $config->energySpeed,
		'forum_url'						=> $config->forum_url,
		'initial_fields'				=> $config->initial_fields,
		'metal_basic_income'			=> $config->metal_basic_income,
		'crystal_basic_income'			=> $config->crystal_basic_income,
		'deuterium_basic_income'		=> $config->deuterium_basic_income,
		'game_disable'					=> $config->game_disable,
		'close_reason'					=> $config->close_reason,
		'debug'							=> $config->debug,
		'adm_attack'					=> $config->adm_attack,
		'defenses'						=> $config->Defs_Cdr,
		'shiips'						=> $config->Fleet_Cdr,
		'noobprot'						=> $config->noobprotection,
		'noobprot2'						=> $config->noobprotectiontime,
		'noobprot3'						=> $config->noobprotectionmulti,
		'mail_active'					=> $config->mail_active,
		'mail_use'						=> $config->mail_use,
		'smail_path'					=> $config->smail_path,
		'smtp_host' 					=> $config->smtp_host,
		'smtp_port' 					=> $config->smtp_port,
		'smtp_user' 					=> $config->smtp_user,
		'smtp_pass' 					=> $config->smtp_pass,
		'smtp_sendmail' 				=> $config->smtp_sendmail,
		'smtp_ssl'						=> $config->smtp_ssl,
		'user_valid'           	 		=> $config->user_valid,
	    'newsframe'                 	=> $config->OverviewNewsFrame,
        'reg_closed'                	=> $config->reg_closed,
        'NewsTextVal'               	=> $config->OverviewNewsText,  
		'capprivate' 					=> $config->capprivate,
		'cappublic' 	   				=> $config->cappublic,
		'capaktiv'      	           	=> $config->capaktiv,
		'min_build_time'    	        => $config->min_build_time,
		'trade_allowed_ships'        	=> $config->trade_allowed_ships,
		'trade_charge'		        	=> $config->trade_charge,
		'Selector'						=> array(
			'langs' => $LNG->getAllowedLangs(false), 
			'mail'  => array(0 => $LNG['se_mail_sel_0'], 1 => $LNG['se_mail_sel_1'], 2 => $LNG['se_mail_sel_2']),
			'encry' => array('' => $LNG['se_smtp_ssl_1'], 'ssl' => $LNG['se_smtp_ssl_2'], 'tls' => $LNG['se_smtp_ssl_3'])
		),
		'lang'							=> $config->lang,
		'max_galaxy'					=> $config->max_galaxy,
		'max_system'					=> $config->max_system,
		'spawn_center'					=> $config->spawn_center,
		'spawn_width'					=> $config->spawn_width,
		'spawn_grow'					=> $config->spawn_grow,
		'spawn_fill'					=> $config->spawn_fill,
		'spawn_reserved'				=> $config->spawn_reserved,
		'spawn_neighbours'				=> $config->spawn_neighbours,
		'spawn_one_per_system'			=> $config->spawn_one_per_system,
		'max_planets'					=> $config->max_planets,
		'min_player_planets'			=> $config->min_player_planets,
		'max_player_planets'			=> 0, // Clé obsolète présente uniquement dans un bloc HTML commenté de ConfigBodyUni.tpl
		'planets_tech'					=> $config->planets_tech,
		'planets_officier'				=> $config->planets_officier,
		'planets_per_tech'				=> $config->planets_per_tech,
		'planet_factor'					=> $config->planet_factor,
		'max_elements_build'			=> $config->max_elements_build,
		'max_elements_tech'				=> $config->max_elements_tech,
		'build_cancel_refund'			=> $config->build_cancel_refund,
		'research_cancel_refund'		=> $config->research_cancel_refund,
		'max_elements_ships'			=> $config->max_elements_ships,
		'max_fleet_per_build'			=> $config->max_fleet_per_build,
		'max_overflow'					=> $config->max_overflow,
		'moon_factor'					=> $config->moon_factor,
		'moon_chance'					=> $config->moon_chance,
		'darkmatter_cost_trader'		=> $config->darkmatter_cost_trader,
		'trader_fee'					=> $config->trader_fee,
		'factor_university'				=> $config->factor_university,
		'max_fleets_per_acs'			=> $config->max_fleets_per_acs,
		'vmode_min_time'				=> $config->vmode_min_time,
		'gate_wait_time'				=> $config->gate_wait_time,
		'metal_start'					=> $config->metal_start,
		'crystal_start'					=> $config->crystal_start,
		'deuterium_start'				=> $config->deuterium_start,
		'darkmatter_start'				=> $config->darkmatter_start,
		'debris_moon'					=> $config->debris_moon,
		'deuterium_cost_galaxy'			=> $config->deuterium_cost_galaxy,
		'ref_active'					=> $config->ref_active,
		'ref_bonus'						=> $config->ref_bonus,
		'ref_minpoints'					=> $config->ref_minpoints,
		'ref_max_referals'				=> $config->ref_max_referals,
		'silo_factor'					=> $config->silo_factor,
		'max_dm_missions'				=> $config->max_dm_missions,
		'alliance_create_min_points' 	=> $config->alliance_create_min_points,
		'alliance_max_members' 		=> $config->alliance_max_members,
		'alliance_hostile_fleets' 	=> (int) $config->alliance_hostile_fleets,
		'activity_mode'				=> (int) $config->activity_mode,
		'galaxy_star_minutes'	=> (int) $config->galaxy_star_minutes,
		'galaxy_activity_minutes'	=> (int) $config->galaxy_activity_minutes,
		'galaxy_activity_steps'	=> $config->galaxy_activity_steps,
		'activity_galaxy_minutes'	=> (int) $config->activity_galaxy_minutes,
		'activity_steps'			=> $config->activity_steps,
		'attack_pause_from'			=> $localTime($config->attack_pause_from),
		'attack_pause_to'			=> $localTime($config->attack_pause_to),
		'attack_pause_recall'		=> (int) $config->attack_pause_recall
	));
	
	$template->show('ConfigBodyUni.tpl');
}