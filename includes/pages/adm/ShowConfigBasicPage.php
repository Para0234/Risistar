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

function ShowConfigBasicPage()
{
	if ($_POST) {
		requireAdminToken(true);
	}

	global $LNG, $USER;
	$config = Config::get(Universe::getEmulated());

	if (!empty($_POST))
	{
		$config_before = array(
			'ttf_file'				=> $config->ttf_file,
			'game_name'				=> $config->game_name,
			'mail_active'			=> $config->mail_active,
			'mail_use'				=> $config->mail_use,
			'smail_path'			=> $config->smail_path,
			'smtp_host'				=> $config->smtp_host,
			'smtp_port'				=> $config->smtp_port,
			'smtp_user'				=> $config->smtp_user,
			'smtp_pass'				=> $config->smtp_pass,
			'smtp_ssl'				=> $config->smtp_ssl,
			'smtp_sendmail'			=> $config->smtp_sendmail,
			'capaktiv'				=> $config->capaktiv,
			'cappublic'				=> $config->cappublic,
			'capprivate'			=> $config->capprivate,
			'del_oldstuff'			=> $config->del_oldstuff,
			'expedition_report_days'	=> $config->expedition_report_days,
			'hall_combat_days'	=> $config->hall_combat_days,
			'hall_expedition_days'	=> $config->hall_expedition_days,
			'del_user_manually'		=> $config->del_user_manually,
			'del_user_automatic'	=> $config->del_user_automatic,
			'del_user_sendmail'		=> $config->del_user_sendmail,
			'sendmail_inactive'		=> $config->sendmail_inactive,
			'timezone'				=> $config->timezone,
			'message_delete_behavior' => $config->message_delete_behavior,
			'message_delete_days'	=> $config->message_delete_days,
		);
		
		$capaktiv 				= isset($_POST['capaktiv']) && $_POST['capaktiv'] == 'on' ? 1 : 0;
		$sendmail_inactive 		= isset($_POST['sendmail_inactive']) && $_POST['sendmail_inactive'] == 'on' ? 1 : 0;
		$mail_active 			= isset($_POST['mail_active']) && $_POST['mail_active'] == 'on' ? 1 : 0;

		$ttf_file				= HTTP::_GP('ttf_file', '');
		$game_name				= HTTP::_GP('game_name', '', true);
		$capprivate				= HTTP::_GP('capprivate', '');
		$cappublic				= HTTP::_GP('cappublic', '');
		$mail_use = AdminInput::number('mail_use', 2);
		if (!isset($LNG['se_mail_sel'][$mail_use])) {
			throw new AdminInputError($LNG['po_complete_invalid']);
		}
		$smail_path				= HTTP::_GP('smail_path', '');
		$smtp_host				= HTTP::_GP('smtp_host', '', true);
		$smtp_port				= AdminInput::number('smtp_port', 32767);
		$smtp_user				= HTTP::_GP('smtp_user', '', true);
		$smtp_sendmail			= HTTP::_GP('smtp_sendmail', '', true);
		$smtp_pass				= HTTP::_GP('smtp_pass', '', true);
		$smtp_ssl				= HTTP::_GP('smtp_ssl', '');
		$del_oldstuff			= AdminInput::number('del_oldstuff', 255);
		$expedition_report_days	= AdminInput::number('expedition_report_days', 255);
		$hall_combat_days	= AdminInput::number('hall_combat_days', 3650);
		$hall_expedition_days	= AdminInput::number('hall_expedition_days', 3650);
		$del_user_manually		= AdminInput::number('del_user_manually', 255);
		$del_user_automatic		= AdminInput::number('del_user_automatic', 255);
		$del_user_sendmail		= AdminInput::number('del_user_sendmail', 255);
		$timezone = HTTP::_GP('timezone', '');
		if (!in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
			throw new AdminInputError($LNG['po_complete_invalid']);
		}
		$message_delete_behavior = AdminInput::number('message_delete_behavior', 1);
		$message_delete_days	= AdminInput::number('message_delete_days', 255);

		$config_after = array(
			'ttf_file'				=> $ttf_file,
			'game_name'				=> $game_name,
			'mail_active'			=> $mail_active,
			'mail_use'				=> $mail_use,
			'smail_path'			=> $smail_path,
			'smtp_host'				=> $smtp_host,
			'smtp_port'				=> $smtp_port,
			'smtp_user'				=> $smtp_user,
			'smtp_pass'				=> $smtp_pass,
			'smtp_ssl'				=> $smtp_ssl,
			'smtp_sendmail'			=> $smtp_sendmail,
			'capaktiv'				=> $capaktiv,
			'cappublic'				=> $cappublic,
			'capprivate'			=> $capprivate,
			'del_oldstuff'			=> $del_oldstuff,
			'expedition_report_days'	=> $expedition_report_days,
			'hall_combat_days'	=> $hall_combat_days,
			'hall_expedition_days'	=> $hall_expedition_days,
			'del_user_manually'		=> $del_user_manually,
			'del_user_automatic'	=> $del_user_automatic,
			'del_user_sendmail'		=> $del_user_sendmail,
			'sendmail_inactive'		=> $sendmail_inactive,
			'timezone'				=> $timezone,
			'message_delete_behavior' => $message_delete_behavior,
			'message_delete_days'	=> $message_delete_days,
		);

		foreach($config_after as $key => $value)
		{
			$config->$key	= $value;
		}
		$config->save();

		// Cron hours are game hours: a new timezone moves every scheduled job.
		if ($config_before['timezone'] !== $timezone)
		{
			require_once 'includes/classes/Cronjob.class.php';
			Cronjob::reCalculateCronjobs();
		}

		$LOG = new Log(3);
		$LOG->target = 0;
		$LOG->old = $config_before;
		$LOG->new = $config_after;
		$LOG->save();
	}
	
	$TimeZones		= get_timezone_selector();

	// What the last nightly cleanup deleted (CleanerCronjob writes the counts).
	$lastRun		= json_decode(isset($config->cleaner_last_run) ? (string) $config->cleaner_last_run : '', true);
	if (empty($lastRun['time'])) {
		$cleanerLastRun = $LNG['se_cleaner_never'];
	} else {
		$counts = array();
		foreach ($LNG['se_cleaner_counts'] as $key => $label) {
			if (!empty($lastRun[$key])) {
				$counts[] = pretty_number($lastRun[$key]).' '.$label;
			}
		}
		$cleanerLastRun = _date($LNG['php_tdformat'], $lastRun['time'], $USER['timezone']).' : '
			.(empty($counts) ? $LNG['se_cleaner_nothing'] : implode(', ', $counts));
	}
	
	$template	= new template();
	
	$template->assign_vars(array(
		'del_oldstuff'					=> $config->del_oldstuff,
		'expedition_report_days'		=> $config->expedition_report_days,
		'hall_combat_days'		=> $config->hall_combat_days,
		'hall_expedition_days'		=> $config->hall_expedition_days,
		'del_user_manually'				=> $config->del_user_manually,
		'del_user_automatic'			=> $config->del_user_automatic,
		'del_user_sendmail'				=> $config->del_user_sendmail,
		'sendmail_inactive'				=> $config->sendmail_inactive,
		'ttf_file'						=> $config->ttf_file,
		'game_name'						=> $config->game_name,
		'mail_active'					=> $config->mail_active,
		'mail_use'						=> $config->mail_use,
		'smail_path'					=> $config->smail_path,
		'smtp_host' 					=> $config->smtp_host,
		'smtp_port' 					=> $config->smtp_port,
		'smtp_user' 					=> $config->smtp_user,
		'smtp_pass' 					=> $config->smtp_pass,
		'smtp_sendmail' 				=> $config->smtp_sendmail,
		'smtp_ssl'						=> $config->smtp_ssl,
		'capprivate' 					=> $config->capprivate,
		'cappublic' 	   				=> $config->cappublic,
		'capaktiv'      	           	=> $config->capaktiv,
        'ga_active'               		=> $config->ga_active,
		'ga_key'           				=> $config->ga_key,
		'timezone'           			=> $config->timezone,
		'dst'           				=> $config->dst,
		'message_delete_behavior'  		=> $config->message_delete_behavior,
		'message_delete_days'         	=> $config->message_delete_days,
		'cleanerLastRun'				=> $cleanerLastRun,
		'Selector'						=> array(
		    'timezone' => $TimeZones,
            'mail' => $LNG['se_mail_sel'],
            'encry' => array('' => $LNG['se_smtp_ssl_1'], 'ssl' => $LNG['se_smtp_ssl_2'], 'tls' => $LNG['se_smtp_ssl_3']),
            'message_delete_behavior' => array(0 => $LNG['se_message_delete_behavior_0'], 1 => $LNG['se_message_delete_behavior_1']),
        ),
	));
	
	$template->show('ConfigBasicBody.tpl');
}
