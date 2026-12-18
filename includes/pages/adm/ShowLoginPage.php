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

if ($USER['authlevel'] == AUTH_USR)
{
	throw new Exception("Permission error!");
}

function ShowLoginPage()
{
	global $USER, $LNG;
	
	$session	= Session::create();
	if($session->adminAccess == 1)
	{
		HTTP::redirectTo('admin.php');
	}
	
	$error	= '';
	if(isset($_POST['admin_pw']))
	{
		requireAdminToken(true);
		$error	= adminLoginAttempt($session, $USER, $_POST['admin_pw']);
		if ($error === '') {
			HTTP::redirectTo('admin.php');
		}
	}

	$template	= new template();

	$template->assign_vars(array(	
		'bodyclass'	=> 'standalone',
		'username'	=> $USER['username'],
		'error'		=> $error,
	));
	$template->show('LoginPage.tpl');
}

/** Opens the admin session when $password is the account's own; otherwise returns the error to show. */
function adminLoginAttempt($session, array $user, $password)
{
	global $LNG;

	if (PlayerUtil::cryptPassword($password) == $user['password']) {
		$session->adminAccess	= 1;
		return '';
	}

	return $LNG['adm_bad_password'] ?? 'Mot de passe administrateur incorrect.';
}