<?php

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

require_once 'includes/classes/cronjob/DmMailCronjob.class.php';

/** How the 23:00 round of the Boîte aux Lettres raises the box (DmMailCronjob::rules()). */
function ShowPostMailPage()
{
	global $LNG;
	$universe	= (int) Universe::getEmulated();
	$config		= Config::get($universe);
	$saved		= false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (HTTP::_GP('sid', '') !== session_id()) {
			throw new Exception("Permission error!");
		}
		$before = array('post_mail_mode' => (int) $config->post_mail_mode, 'post_mail_carry' => (int) $config->post_mail_carry);
		$config->post_mail_mode		= max(DmMailCronjob::MODE_GAUGE, min(DmMailCronjob::MODE_DAILY, HTTP::_GP('post_mail_mode', DmMailCronjob::MODE_GAUGE)));
		$config->post_mail_carry	= HTTP::_GP('post_mail_carry', 0) ? 1 : 0;
		$config->save();
		Log::settings($before, array('post_mail_mode' => (int) $config->post_mail_mode, 'post_mail_carry' => (int) $config->post_mail_carry));
		$saved = true;
	}

	$template = new template();
	$template->assign_vars(array(
		'sid'			=> session_id(),
		'saved'			=> $saved,
		'mode'			=> (int) $config->post_mail_mode,
		'carry'			=> (int) $config->post_mail_carry,
		'modeOptions'	=> $LNG['pm_mode_options'],
		'carryOptions'	=> $LNG['pm_carry_options'],
	));
	$template->show('PostMailPage.tpl');
}
