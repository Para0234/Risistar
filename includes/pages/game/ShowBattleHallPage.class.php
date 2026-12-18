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

require_once 'includes/classes/BattleHall.class.php';

class ShowBattleHallPage extends AbstractGamePage
{
	public static $requireModule = MODULE_BATTLEHALL;

	function __construct()
	{
		parent::__construct();
	}

	function show()
	{
		global $USER, $LNG;

		$list = BattleHall::listName((string) HTTP::_GP('list', 'players'));
		$order = HTTP::_GP('order', 'units') === 'date' ? 'date' : 'units';
		// Medals and the podium belong to the ranking: the most destroyed units first.
		$ranking = $order === 'units';

		// The biggest or the newest fights, first.
		$here = 'game.php?page=battleHall&list='.$list;
		$sortLinks = array();
		foreach (array_keys(BattleHall::ORDERS) as $key) {
			$sortLinks[$key] = $here.'&order='.$key;
		}

		$rows = BattleHall::fights(Universe::current(), TIMESTAMP, (int) $USER['id'], $list, $order);
		foreach ($rows as &$row) {
			$row['date']	= _date($LNG['php_tdformat'], $row['time'], $USER['timezone']);
			$row['ago']		= BattleHall::age($row['age']);
			// Short form from 10 000 on, one decimal at most: 64,5 K, 261,1 M.
			$row['compact']	= BattleHall::compactUnits($row['units'], 10000, 1);
			$row['exact']	= preg_replace('/(?<=\d)(?=(?:\d{3})+$)/', '.', $row['units']);
		}
		unset($row);

		$this->assign(array(
			'rows'		=> $rows,
			'list'		=> $list,
			'order'		=> $order,
			'ranking'	=> $ranking,
			'sortLinks'	=> $sortLinks,
			'lists'		=> array_keys(BattleHall::LISTS),
			'delayHours'=> BattleHall::LIST_DELAY / 3600,
		));

		$this->display('page.battleHall.default.tpl');
	}
}
