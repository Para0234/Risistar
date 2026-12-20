<?php

require_once ROOT_PATH.'includes/classes/ExpeditionRules.class.php';
require_once ROOT_PATH.'includes/classes/ExpeditionConfig.class.php';

/** Pirates › Expéditions: the season 20 expedition settings of the current universe. */
function ShowExpeditionsPage()
{
	global $USER, $LNG;

	if (!allowedTo('ShowExpeditionsPage')) {
		throw new Exception('Permission error!');
	}

	$universe	= (int) Universe::getEmulated();
	$settings	= ExpeditionConfig::load($universe);
	$message	= '';
	$errors		= array();

	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (HTTP::_GP('sid', '') !== session_id()) {
			throw new Exception('Permission error!');
		}

		$action = HTTP::_GP('action', '');
		if ($action === 'reset') {
			$before		= $settings;
			$settings	= ExpeditionConfig::reset($universe);
			Log::settings($before, $settings);
			$message	= $LNG['expe_cfg_reset_done'];
		} elseif ($action === 'save') {
			$input = array();
			foreach (array_keys(ExpeditionConfig::FIELDS) as $field) {
				$input[$field] = HTTP::_GP($field, '');
			}
			// The hourly odds are shown and typed in % with one decimal; they are stored in per mille.
			foreach (ExpeditionConfig::EVENTS as $field) {
				$typed = str_replace(',', '.', trim((string) $input[$field]));
				if (is_numeric($typed)) {
					$input[$field] = (string) (int) round((float) $typed * 10);
				}
			}
			$errors = expeditionsErrors(ExpeditionConfig::validate($input));
			if (empty($errors)) {
				$before		= $settings;
				$settings	= ExpeditionConfig::save($universe, $input);
				Log::settings($before, $settings);
				$message	= $LNG['expe_cfg_saved'];
			} else {
				// Show what was typed so it can be fixed; nothing is stored.
				$settings	= $input + $settings;
			}
		}
	}

	$template = new template();
	$template->assign_vars(array(
		'sid'			=> session_id(),
		'heading'		=> $LNG['expe_cfg_title'].' · '.sprintf($LNG['expe_cfg_universe'], $universe),
		'message'		=> $message,
		'errors'		=> $errors,
		'groups'		=> expeditionsGroups($settings),
		'calmPerMille'	=> ExpeditionConfig::calmPerMille($settings),
		'nothingPct'	=> ExpeditionConfig::nothingPercent($settings),
	));
	$template->show('ExpeditionsPage.tpl');
}

/** The five cards of the page, each a list of fields with their label, help, value, range and default. */
function expeditionsGroups(array $settings)
{
	global $LNG;

	$defaults	= ExpeditionConfig::defaults();
	$layout		= array(
		'duration'	=> array('max_hold_hours', 'loot_cap_pct'),
		'events'	=> array('black_hole_per_mille', 'incident_per_mille', 'pirate_per_mille', 'minor_find_per_mille', 'flavour_per_mille', 'mines_per_mille', 'nebula_per_mille'),
		'last_hour'	=> array('current_pct', 'tow_pct', 'convoy_pct'),
		'finds'		=> array('find_ships_pct', 'find_resources_pct'),
		'budgets'	=> array('ship_budget_pct', 'pirate_budget_pct', 'diminishing_start_m', 'diminishing_floor_pct'),
		'treasure'	=> array('minor_find_value_pct', 'big_find_pct', 'big_find_value_pct'),
		'pirates'	=> array('retreat_loss_pct', 'debris_share_pct', 'ransom_pct', 'ransom_accept_pct', 'theft_chance_pct', 'theft_share_pct', 'corsair_pct'),
	);

	$groups = array();
	foreach ($layout as $group => $fields) {
		$rows = array();
		foreach ($fields as $field) {
			list($type, $min, $max) = ExpeditionConfig::FIELDS[$field];
			$value		= $settings[$field] ?? $defaults[$field];
			$default	= $defaults[$field];
			$step		= $type === 'int' ? 1 : 0.01;
			if (in_array($field, ExpeditionConfig::EVENTS, true)) {
				// Stored in per mille, shown in % with one decimal (70 per mille = 7 %).
				$value		= is_numeric($value) ? expeditionsPercent($value) : $value;
				$default	= expeditionsPercent($default);
				$min		= $min / 10;
				$max		= $max / 10;
				$step		= 0.1;
			}
			$rows[] = array(
				'field'		=> $field,
				'label'		=> $LNG['expe_cfg_'.$field],
				'help'		=> $LNG['expe_cfg_'.$field.'_help'],
				'unit'		=> $LNG['expe_cfg_unit_'.$field],
				'value'		=> $value,
				'default'	=> $default,
				'defaultText'	=> trim(sprintf($LNG['expe_cfg_default'], $default).' '.$LNG['expe_cfg_unit_'.$field]),
				'min'		=> $min,
				'max'		=> $max,
				'step'		=> $step,
			);
		}
		$groups[$group] = array('title' => $LNG['expe_cfg_group_'.$group], 'rows' => $rows);
	}
	return $groups;
}

/** A per mille value as a % with at most one decimal: 70 -> "7", 3 -> "0.3". */
function expeditionsPercent($perMille)
{
	return rtrim(rtrim(number_format(((float) $perMille) / 10, 1, '.', ''), '0'), '.');
}

/** French (or English) lines for ExpeditionConfig::validate() errors. */
function expeditionsErrors(array $errors)
{
	global $LNG;

	$lines = array();
	foreach ($errors as list($kind, $field)) {
		if ($kind === 'range') {
			list($type, $min, $max) = ExpeditionConfig::FIELDS[$field];
			if (in_array($field, ExpeditionConfig::EVENTS, true)) {
				$lines[] = sprintf($LNG['expe_cfg_error_range'], $LNG['expe_cfg_'.$field], $min / 10, $max / 10);
				continue;
			}
			$lines[] = sprintf($LNG[$type === 'int' ? 'expe_cfg_error_range_int' : 'expe_cfg_error_range'],
				$LNG['expe_cfg_'.$field], $min, $max);
		} else {
			$lines[] = $LNG['expe_cfg_error_'.$kind];
		}
	}
	return $lines;
}
