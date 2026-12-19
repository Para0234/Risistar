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


class ShowRulesPage extends AbstractLoginPage
{
	public static $requireModule = 0;

	function __construct() 
	{
		parent::__construct();
        $this->setWindow('light');
	}
	
	function show() 
	{
		global $LNG;
		$this->assign(array(
			'rules'		=> strtr($LNG->getTemplate('rules'), array(
				'{BASH_COUNT}'		=> BASH_COUNT,
				'{BASH_HOURS}'		=> BASH_TIME / 3600,
				'{ALLIANCE_MAX}'	=> Config::get()->alliance_max_members ?: '∞',
			)),
		));
		
		$this->display('page.rules.default.tpl');
	}
}
