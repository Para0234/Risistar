<?php

if (!allowedTo(str_replace(array(dirname(__FILE__), '\\', '/', '.php'), '', __FILE__))) throw new Exception("Permission error!");

function ShowCorsairPage()
{
	global $USER;
	$universe	= (int) Universe::getEmulated();
	// Making the Corsair account is an account creation: administrators only.
	$isAdmin	= StaffRoles::isAdmin((int) $USER['authlevel']);
	$message	= '';
	$error		= false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (HTTP::_GP('sid', '') !== session_id()) {
			throw new Exception("Permission error!");
		}
		$before = corsairLogState($universe);
		[$message, $error] = corsairHandlePost($universe, $isAdmin);
		Log::settings($before, corsairLogState($universe));
	}

	$template = new template();
	$template->assign_vars(corsairMoonsView($universe) + array(
		'sid'		=> session_id(),
		'enabled'	=> Corsairs::enabled($universe),
		'isAdmin'	=> $isAdmin,
		'message'	=> $message,
		'error'		=> $error,
	));
	$template->show('CorsairPage.tpl');
}

// What the Corsair actions change, for the staff log.
function corsairLogState($universe): array
{
	$config = Config::get($universe);
	$state = array();
	foreach (['corsair_mobile_moons', 'mobile_moon_chance', 'mobile_moon_respawn', 'bastion_chance', 'bastion_respawn',
		'corsair_moon_respawn', 'corsair_moon_trip', 'corsair_daily_corvettes', 'corsair_bash', 'corsair_moon_stops'] as $key) {
		$state[$key] = $config->$key;
	}
	$state['corsairs'] = implode(', ', CorsairMoons::corsairs($universe));
	$state['corsair_moons'] = count(CorsairMoons::moons($universe));
	return $state;
}

// The settings and the moons of the Corsair accounts.
function corsairMoonsView($universe)
{
	global $LNG, $USER;

	$moons = array();
	foreach (CorsairMoons::moons($universe) as $moon) {
		$moons[] = array(
			'role'		=> $LNG[$moon['moon_role'] == CorsairMoons::BASTION ? 'cm_bastion' : 'cm_mobile'],
			'coords'	=> sprintf('%d:%d:%d', $moon['galaxy'], $moon['system'], $moon['planet']),
			'owner'		=> $moon['username'],
			'arrival'	=> CorsairMoons::away($moon) ? _date($LNG['php_tdformat'], $moon['moon_arrival'], $USER['timezone']) : '',
		);
	}
	$config = Config::get($universe);
	return array(
		'moonSettings'	=> array(
			'corsair_mobile_moons'	=> (int) $config->corsair_mobile_moons,
			'mobile_moon_chance'	=> (int) $config->mobile_moon_chance,
			'mobile_moon_respawn'	=> (int) $config->mobile_moon_respawn,
			'bastion_chance'		=> (int) $config->bastion_chance,
			'bastion_respawn'		=> (int) $config->bastion_respawn,
			'corsair_moon_respawn'	=> (int) $config->corsair_moon_respawn,
			'corsair_moon_trip'		=> (int) $config->corsair_moon_trip,
			'corsair_daily_corvettes'	=> (int) $config->corsair_daily_corvettes,
			'corsair_bash'			=> (int) $config->corsair_bash,
		),
		'moonStops'		=> (int) $config->corsair_moon_stops,
		'corsairs'		=> CorsairMoons::corsairs($universe),
		'moonStopsList'	=> array(CorsairMoons::STOPS_LAIRS => $LNG['cm_stops_lairs'], CorsairMoons::STOPS_PLAYERS => $LNG['cm_stops_players']),
		'corsairMoons'	=> $moons,
	);
}

// Returns the message to show and whether it is an error.
function corsairHandlePost($universe, bool $isAdmin)
{
	global $LNG;
	try {
		switch (HTTP::_GP('action', '')) {
			case 'bastion':
				CorsairMoons::saveSettings($universe, $_POST);
				return array($LNG['cm_saved'], false);
			case 'add_moon':
				CorsairMoons::addFor($universe, HTTP::_GP('corsair', 0));
				return array($LNG['cm_added'], false);
			case 'corsair_account':
				if (!$isAdmin) {
					throw new Exception("Permission error!");
				}
				$name = HTTP::_GP('corsair_name', '', UTF8_SUPPORT);
				list($galaxy, $system, $planet) = Corsairs::createAccount($universe, $name);
				return array(sprintf($LNG['cs_created'], trim($name), $galaxy, $system, $planet), false);
		}
	} catch (DomainException $e) {
		return array($LNG[$e->getMessage()], true);
	}
	return array('', false);
}
