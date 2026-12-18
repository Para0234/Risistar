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

class ShowBanListPage extends AbstractGamePage
{
	public static $requireModule = MODULE_BANLIST;

	function __construct()
	{
		parent::__construct();
		global $USER;
		if (isset($USER['bana']) && $USER['bana'] == 1) {
			$this->setWindow('popup');
		}
	}

	function show()
	{
		global $USER, $LNG;

		$page  	= HTTP::_GP('side', 1);
		$db 	= Database::get();

		$sql = "SELECT COUNT(*) as count FROM %%BANNED%% WHERE universe = :universe ORDER BY time DESC;";
		$banCount = $db->selectSingle($sql, array(
			':universe'	=> Universe::current()
		), 'count');

		$maxPage	= ceil($banCount / BANNED_USERS_PER_PAGE);
		$page		= max(1, min($page, $maxPage));

		$sql = "SELECT * FROM %%BANNED%% WHERE universe = :universe ORDER BY time DESC LIMIT :offset, :limit;";
		$banResult = $db->select($sql, array(
			':universe'	=> Universe::current(),
			':offset'   => (($page - 1) * BANNED_USERS_PER_PAGE),
			':limit'    => BANNED_USERS_PER_PAGE,
		));

		$banList	= array();

		// Ban authors link to their player card; their email address is no longer shown.
		$authorIds	= array();
		$authorNames	= array_values(array_unique(array_filter(array_column($banResult, 'author'), 'strlen')));
		if (!empty($authorNames)) {
			$placeholders	= array();
			$params			= array(':universe' => Universe::current());
			foreach ($authorNames as $index => $authorName) {
				$placeholders[]				= ':author'.$index;
				$params[':author'.$index]	= $authorName;
			}
			$sql = "SELECT id, username FROM %%USERS%% WHERE universe = :universe AND username IN (".implode(', ', $placeholders).");";
			foreach ($db->select($sql, $params) as $authorRow) {
				$authorIds[$authorRow['username']] = (int) $authorRow['id'];
			}
		}

		foreach ($banResult as $banRow)
		{
			$banList[]	= array(
				'player'	=> $banRow['who'],
				'theme'		=> $banRow['theme'],
				'from'		=> _date($LNG['php_tdformat'], $banRow['time'], $USER['timezone']),
				'to'		=> _date($LNG['php_tdformat'], $banRow['longer'], $USER['timezone']),
				'admin'		=> $banRow['author'],
				'adminId'	=> isset($authorIds[$banRow['author']]) ? $authorIds[$banRow['author']] : 0,
			);
		}

		$sql = "SELECT id, username, authlevel FROM %%USERS%% WHERE universe = :universe AND authlevel > :authlevel ORDER BY authlevel DESC, username ASC;";
		$staffList = array();
		foreach ($db->select($sql, array(
			':universe'		=> Universe::current(),
			':authlevel'	=> AUTH_USR,
		)) as $staffRow)
		{
			$staffList[] = array(
				'id'		=> (int) $staffRow['id'],
				'name'		=> $staffRow['username'],
				'role'		=> $LNG['user_level_'.(int) $staffRow['authlevel']],
			);
		}

		$this->assign(array(
			'staffList'	=> $staffList,
			'canContact'	=> empty($USER['bana']) && isset($USER['id']),
			'yourId'	=> isset($USER['id']) ? (int) $USER['id'] : 0,
			'banList'	=> $banList,
			'banCount'	=> $banCount,
			'page'		=> $page,
			'maxPage'	=> $maxPage,
		));

		$this->display('page.banList.default.tpl');
	}
}