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

function ShowMessageListPage()
{
	global $LNG, $USER;
	$page		= HTTP::_GP('side', 1);
	$type		= HTTP::_GP('type', 100);
	$sender		= HTTP::_GP('sender', '', UTF8_SUPPORT);
	$receiver	= HTTP::_GP('receiver', '', UTF8_SUPPORT);
	$dateStart	= HTTP::_GP('dateStart', array());
	$dateEnd	= HTTP::_GP('dateEnd', array());
	
	$perSide	= 50;

	$messageList	= array();
	$userWhereSQL	= '';
	$dateWhereSQL	= '';
	$countJoinSQL	= '';
	
	$categories	= $LNG['mg_type'];
	unset($categories[999]);
	
	$dateStart	= array_filter($dateStart, 'is_numeric');
	$dateEnd	= array_filter($dateEnd, 'is_numeric');
	
	$useDateStart	= count($dateStart) == 3;
	$useDateEnd		= count($dateEnd) == 3;
	
	if($useDateStart && $useDateEnd)
	{
		$dateWhereSQL	= ' AND message_time BETWEEN '.mktime(0, 0, 0, (int) $dateStart['month'], (int) $dateStart['day'], (int) $dateStart['year']).' AND '.mktime(23, 59, 59, (int) $dateEnd['month'], (int) $dateEnd['day'], (int) $dateEnd['year']);
	}
	elseif($useDateStart)
	{
		$dateWhereSQL	= ' AND message_time >= '.mktime(0, 0, 0, (int) $dateStart['month'], (int) $dateStart['day'], (int) $dateStart['year']);
	}
	elseif($useDateEnd)
	{
		$dateWhereSQL	= ' AND message_time <= '.mktime(23, 59, 59, (int) $dateEnd['month'], (int) $dateEnd['day'], (int) $dateEnd['year']);
	}
	
	if(!empty($sender))
	{
		$countJoinSQL	.= ' LEFT JOIN '.USERS.' as us ON message_sender = us.id';
		$userWhereSQL	.= ' AND us.username = "'.$GLOBALS['DATABASE']->escape($sender).'"';
	}
	
	if(!empty($receiver))
	{
		$countJoinSQL	.= ' LEFT JOIN '.USERS.' as u ON message_owner = u.id';
		$userWhereSQL	.= ' AND u.username = "'.$GLOBALS['DATABASE']->escape($receiver).'"';
	}
	
	if ($type != 100)
	{
		$MessageCount	= $GLOBALS['DATABASE']->getFirstCell("SELECT COUNT(*) FROM ".MESSAGES.$countJoinSQL." WHERE message_type = ".$type." AND message_universe = ".Universe::getEmulated().$dateWhereSQL.$userWhereSQL.";");
	}
	else
	{
		$MessageCount	= $GLOBALS['DATABASE']->getFirstCell("SELECT COUNT(*) FROM ".MESSAGES.$countJoinSQL." WHERE message_universe = ".Universe::getEmulated().$dateWhereSQL.$userWhereSQL.";");
	}
	
	$maxPage	= max(1, ceil($MessageCount / $perSide));
	$page		= max(1, min($page, $maxPage));
	
	$sqlLimit	= (($page - 1) * $perSide).", ".$perSide;
	
	if ($type == 100)
	{
		$messageRaw	= $GLOBALS['DATABASE']->query("SELECT u.username, us.username as senderName, m.* 
		FROM ".MESSAGES." as m 
		LEFT JOIN ".USERS." as u ON m.message_owner = u.id 
		LEFT JOIN ".USERS." as us ON m.message_sender = us.id
		WHERE m.message_universe = ".Universe::getEmulated()."
		".$dateWhereSQL."
		".$userWhereSQL."
		ORDER BY message_time DESC, message_id DESC
		LIMIT ".$sqlLimit.";");
	} else {
		$messageRaw	= $GLOBALS['DATABASE']->query("SELECT u.username, us.username as senderName, m.* 
		FROM ".MESSAGES." as m
		LEFT JOIN ".USERS." as u ON m.message_owner = u.id
		LEFT JOIN ".USERS." as us ON m.message_sender = us.id
		WHERE m.message_type = ".$type." AND message_universe = ".Universe::getEmulated()."
		".$dateWhereSQL."
		".$userWhereSQL."
		ORDER BY message_time DESC, message_id DESC
		LIMIT ".$sqlLimit.";");
	}
	
	while($messageRow = $GLOBALS['DATABASE']->fetch_array($messageRaw))
	{
		$messageList[$messageRow['message_id']]	= array(
			'sender'	=> empty($messageRow['senderName']) ? $messageRow['message_from'] : $messageRow['senderName'].' (ID:&nbsp;'.$messageRow['message_sender'].')',
			'receiver'	=> $messageRow['username'].' (ID:&nbsp;'.$messageRow['message_owner'].')',
			'subject'	=> $messageRow['message_subject'],
			'text'		=> $messageRow['message_text'],
			'type'		=> $messageRow['message_type'],
			'deleted'	=> $messageRow['message_deleted'] != NULL,
			'time'		=> str_replace(' ', '&nbsp;', _date($LNG['php_tdformat'], $messageRow['message_time']), $USER['timezone']),
		);
	}	
	
	$template 	= new template();

	$template->assign_vars(array(
		'weights'		=> adminMessageWeights($categories),
		'categories'	=> $categories,
		'maxPage'		=> $maxPage,
		'page'			=> $page,
		'messageList'	=> $messageList,
		'type'			=> $type,
		'Selected'		=> $type,
		'dateStart'		=> $dateStart,
		'dateEnd'		=> $dateEnd,
		'sender'		=> $sender,
		'receiver'		=> $receiver,
	));
				
	$template->show('MessageList.tpl');
}

/**
 * What each message category and the report tables weigh. A category is estimated from its newest 500 messages,
 * the tables come from the database's own figures: no full read of a table.
 */
function adminMessageWeights(array $categories): array
{
	$db		= Database::get();
	$rows	= array();
	foreach ($db->select('SELECT message_type, COUNT(*) AS n FROM %%MESSAGES%% WHERE message_universe = :uni
		GROUP BY message_type', array(':uni' => Universe::getEmulated())) as $row)
	{
		$average	= (float) $db->selectSingle('SELECT AVG(LENGTH(IFNULL(message_text, \'\')) + LENGTH(IFNULL(message_subject, \'\'))
			+ LENGTH(IFNULL(message_from, \'\'))) AS a FROM (SELECT message_text, message_subject, message_from
			FROM %%MESSAGES%% WHERE message_type = :type ORDER BY message_time DESC LIMIT 500) s',
			array(':type' => (int) $row['message_type']), 'a');
		// About 64 bytes of row and index for each message.
		$rows[]	= array('label' => $categories[(int) $row['message_type']] ?? (string) $row['message_type'],
			'count' => (int) $row['n'], 'bytes' => (int) $row['n'] * ($average + 64));
	}
	$tables	= array(DB_PREFIX.'raports' => 'Rapports de combat complets', DB_PREFIX.'topkb' => 'Hall of Fame',
		DB_PREFIX.'users_to_topkb' => 'Hall of Fame', DB_PREFIX.'spy_reports' => 'Rapports d\'espionnage stockés');
	$sizes	= array();
	foreach ($db->select('SELECT TABLE_NAME AS name, TABLE_ROWS AS n, DATA_LENGTH + INDEX_LENGTH AS bytes
		FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (\''.implode('\',\'', array_keys($tables)).'\')') as $row)
	{
		$label	= $tables[$row['name']];
		// The Hall of Fame counts its fights, not the players of each fight.
		if ($row['name'] !== DB_PREFIX.'users_to_topkb') {
			$sizes[$label]['count']	= (int) $row['n'];
		}
		$sizes[$label]['bytes']	= (int) ($sizes[$label]['bytes'] ?? 0) + (int) $row['bytes'];
	}
	foreach ($sizes as $label => $size)
	{
		$rows[]	= array('label' => $label, 'count' => $size['count'] ?? 0, 'bytes' => $size['bytes'], 'table' => true);
	}
	usort($rows, static fn($a, $b) => $b['bytes'] <=> $a['bytes']);
	foreach ($rows as &$row)
	{
		$row['size']	= $row['bytes'] >= 1048576 ? number_format($row['bytes'] / 1048576, 1, ',', ' ').' Mo'
			: number_format($row['bytes'] / 1024, 0, ',', ' ').' Ko';
	}
	return $rows;
}