<?php

require_once ROOT_PATH.'includes/classes/ElementActivation.class.php';

/**
 * Configuration › Vaisseaux & Classes: enable or disable ships, defenses, missiles
 * and classes/abilities for every universe, and choose which disabled ones stay
 * visible in the techtree ("Visible Techtree"). Administrators only.
 */
function ShowActivationPage()
{
	global $USER, $LNG, $reslist;

	if (!allowedTo('ShowActivationPage')) {
		throw new Exception('Permission error!');
	}
	// The Staff grade sees what is on; only administrators switch it.
	$canChange	= StaffRoles::isAdmin((int) $USER['authlevel']);

	$db			= Database::get();
	$sections	= ElementActivation::sectionIds($reslist);
	$message	= '';
	$changes	= array('enable' => array(), 'disable' => array(), 'show' => array(), 'hide' => array());
	$error		= '';

	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		if (!$canChange || HTTP::_GP('sid', '') !== session_id()) {
			throw new Exception('Permission error!');
		}
		list($message, $error, $changes) = activationHandlePost($db, ElementActivation::allowedIds($reslist));
	}

	$requirements	= ElementActivation::loadRequirements($db);
	$requirementsAny	= ElementActivation::loadAnyRequirements($db);
	$shipClasses	= ElementActivation::loadShipClasses($db);
	$visible		= ElementActivation::loadTechtreeVisible($db);

	$template = new template();
	$template->assign_vars(array(
		'sid'			=> session_id(),
		'canChange'		=> $canChange,
		'message'		=> $message,
		'error'			=> $error,
		'enabledNames'	=> activationNames($changes['enable']),
		'disabledNames'	=> activationNames($changes['disable']),
		'shownNames'	=> activationNames($changes['show']),
		'hiddenNames'	=> activationNames($changes['hide']),
		'sections'		=> activationSections($sections, $requirements, $shipClasses, $visible, $requirementsAny),
	));
	$template->show('ActivationPage.tpl');
}

/**
 * Saves the posted form: activation and "Visible Techtree" of the listed elements, then the audit line.
 *
 * @return array{0: string, 1: string, 2: array{enable: int[], disable: int[], show: int[], hide: int[]}}
 *         message, error ('' when none) and what changed
 */
function activationHandlePost(Database $db, array $allowed)
{
	global $LNG;

	$message	= '';
	$changes	= array('enable' => array(), 'disable' => array(), 'show' => array(), 'hide' => array());
	$error		= '';

	$shown			= ElementActivation::sanitizeIds(HTTP::_GP('shown', array()), $allowed);
	$wantedEnabled	= ElementActivation::sanitizeIds(HTTP::_GP('enabled', array()), $allowed);
	$wantedVisible	= ElementActivation::sanitizeIds(HTTP::_GP('visible', array()), $allowed);
	$current		= ElementActivation::loadRequirements($db);
	$diff			= ElementActivation::diff($shown, ElementActivation::disabledIds($current, $shown), $wantedEnabled);
	$visibility		= ElementActivation::visibilityDiff($shown, ElementActivation::loadTechtreeVisible($db), $wantedVisible);

	if (empty($diff['enable']) && empty($diff['disable']) && empty($visibility['show']) && empty($visibility['hide'])) {
		return array($LNG['ea_no_change'], $error, $changes);
	}

	try {
		ElementActivation::apply($db, $diff['enable'], $diff['disable'], $visibility['show'], $visibility['hide']);
		$changes	= array(
			'enable'	=> $diff['enable'],
			'disable'	=> $diff['disable'],
			'show'		=> $visibility['show'],
			'hide'		=> $visibility['hide'],
		);
		$message	= sprintf($LNG['ea_saved'], count($diff['enable']), count($diff['disable']), count($visibility['show']), count($visibility['hide']));
	} catch (Exception $e) {
		$error = sprintf($LNG['ea_error'], $e->getMessage());
	}
	if ($error === '') {
		try {
			activationLog($changes['enable'], $changes['disable'], $changes['show'], $changes['hide']);
		} catch (Exception $e) {
			// The changes are saved; only the audit line is missing.
			$error = sprintf($LNG['ea_log_failed'], $e->getMessage());
		}
	}
	return array($message, $error, $changes);
}

/** The three cards of the page with one row per element. */
function activationSections(array $sections, array $requirements, array $shipClasses, array $visible, array $requirementsAny = array())
{
	global $LNG;

	$visibleLookup = array_flip($visible);
	$cards = array();
	foreach ($sections as $section => $ids) {
		$rows		= array();
		$enabled	= 0;
		foreach ($ids as $id) {
			$isEnabled = !ElementActivation::isDisabled($requirements, $id);
			if ($isEnabled) {
				$enabled++;
			}

			$tags = array();
			foreach (ElementActivation::tags($id, $shipClasses) as $tag) {
				$help = $LNG['ea_tag_'.$tag.'_help'];
				if ($tag === 'npc' && $id === ElementActivation::PIRATE_CLASS_ID) {
					$help = $LNG['ea_tag_npc_pirate_help'];
				}
				$tags[] = array(
					'key'	=> $tag,
					'label'	=> $LNG['ea_tag_'.$tag],
					'help'	=> $help,
				);
			}

			$requires = array();
			foreach (ElementActivation::otherRequirements($requirements, $id) as $reqId => $level) {
				$requires[] = sprintf($LNG['ea_requirement'], activationName($reqId), $level);
			}
			foreach ($requirementsAny[$id] ?? array() as $alternatives) {
				$names = array();
				foreach ($alternatives as $reqId => $level) {
					$names[] = sprintf($LNG['ea_requirement'], activationName($reqId), $level);
				}
				$requires[] = implode($LNG['ea_requirement_or'], $names);
			}

			$rows[] = array(
				'id'		=> $id,
				'name'		=> activationName($id),
				'image'		=> ElementActivation::imagePath($id, ROOT_PATH),
				'enabled'	=> $isEnabled,
				'visible'	=> isset($visibleLookup[$id]),
				'tags'		=> $tags,
				'requires'	=> $section === 'officier' && !empty($requires) ? sprintf($LNG['ea_requires'], implode(', ', $requires)) : '',
				'blockedBy'	=> $isEnabled ? activationNames(ElementActivation::blockedBy($requirements, $id, $requirementsAny)) : '',
			);
		}
		$cards[$section] = array(
			'title'		=> $LNG['ea_section_'.$section],
			'count'		=> sprintf($LNG['ea_count'], $enabled, count($ids)),
			'rows'		=> $rows,
		);
	}
	return $cards;
}

function activationName($id)
{
	global $LNG;
	return isset($LNG['tech'][$id]) ? $LNG['tech'][$id] : '#'.$id;
}

/** "Name (#id), Name (#id)" or '' for an empty list. */
function activationNames(array $ids)
{
	$names = array();
	foreach ($ids as $id) {
		$names[] = activationName($id).' (#'.$id.')';
	}
	return implode(', ', $names);
}

/** Audit trail in Logs › Paramètres: one entry per save that changed something. */
function activationLog(array $enable, array $disable, array $show = array(), array $hide = array())
{
	global $LNG;

	if (empty($enable) && empty($disable) && empty($show) && empty($hide)) {
		return;
	}

	list($old, $new) = ElementActivation::logValues($enable, $disable, $show, $hide, array(
		'on'		=> $LNG['ea_status_on'],
		'off'		=> $LNG['ea_status_off'],
		'visible'	=> $LNG['ea_log_visible'],
		'hidden'	=> $LNG['ea_log_hidden'],
	));

	$LOG = new Log(3);
	$LOG->target	= ElementActivation::LOG_TARGET;
	$LOG->old		= $old;
	$LOG->new		= $new;
	$LOG->save();
}
