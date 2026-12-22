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


class ShowTraderPage extends AbstractGamePage
{
	public static $requireModule = MODULE_TRADER;

	function __construct() 
	{
		parent::__construct();
	}
	
	public static $Charge = array(
		901	=> array(901 => 1, 902 => 2, 903 => 4),
		902	=> array(901 => 0.5, 902 => 1, 903 => 2),
		903	=> array(901 => 0.25, 902 => 0.5, 903 => 1),
	);

	/** Dark matter paid per trade, less the player's Marchand discount when a player is given. */
	public static function getDarkMatterCost($USER = null)
	{
		$cost = max(0, (int) Config::get()->darkmatter_cost_trader);

		return $USER === null ? $cost : ClassAbilities::traderDarkMatterCost($cost, $USER);
	}

	/** Merchant fee in %, less the player's Marchand discount when a player is given. */
	public static function getFee($USER = null)
	{
		$fee = min(99, max(0, (int) Config::get()->trader_fee));

		return $USER === null ? $fee : ClassAbilities::traderFee($fee, $USER);
	}

	/**
	 * Resources paid for $amount of the bought resource. The fee comes out of what the player
	 * gets, so the price rises by 100 / (100 - fee), rounded up.
	 */
	public static function getPrice($amount, $charge, $fee)
	{
		$price	= $amount * $charge;
		return $fee > 0 ? ceil($price * 100 / (100 - $fee)) : $price;
	}
	
	public function show() 
	{
		global $LNG, $USER, $PLANET, $resource;

		$darkmatter_cost_trader	= self::getDarkMatterCost($USER);
		$fee					= self::getFee($USER);

		$tradeStock	= array();
		$tradeFor	= array();
		foreach(array_keys(self::$Charge) as $resourceID)
		{
			$tradeStock[$resourceID]	= floor($PLANET[$resource[$resourceID]]);
			$buys						= array_values(array_diff(array_keys(self::$Charge[$resourceID]), array($resourceID)));
			$tradeFor[$resourceID]		= sprintf($LNG['tr_card_for'], $LNG['tech'][$buys[0]], $LNG['tech'][$buys[1]]);
		}

		$this->assign(array(
			'charge'				=> self::$Charge,
			'resource'				=> $resource,
			'tradeStock'			=> $tradeStock,
			'tradeFor'				=> $tradeFor,
			'requiredDarkMatter'	=> $USER['darkmatter'] < $darkmatter_cost_trader ? sprintf($LNG['tr_not_enought'], $LNG['tech'][921]) : false,
		));
		
		$this->display("page.trader.default.tpl");
	}
		
	function trade()
	{
		global $USER, $PLANET, $LNG, $resource;
		
		// Without enough dark matter the form still opens as a price preview; send() refuses the trade.
		$darkmatter_cost_trader	= self::getDarkMatterCost($USER);
		
		$resourceID	= HTTP::_GP('resource', 0);
		
		if(!in_array($resourceID, array_keys(self::$Charge))) {
			$this->printMessage($LNG['invalid_action'], array(array(
				'label'	=> $LNG['sys_back'],
				'url'	=> 'game.php?page=trader'
			)));
		}
		
		$tradeResources	= array_values(array_diff(array_keys(self::$Charge[$resourceID]), array($resourceID)));
		$fee			= self::getFee($USER);
		$this->tplObj->loadscript("trader.js");
		$this->assign(array(
			'tradeResourceID'	=> $resourceID,
			'tradeResources'	=> $tradeResources,
			'resource'			=> $resource,
			'tradeStock'		=> floor($PLANET[$resource[$resourceID]]),
			'tr_not_enough_stock'	=> sprintf($LNG['tr_not_enought'], $LNG['tech'][$resourceID]),
			'charge' 			=> self::$Charge[$resourceID],
			'traderFee'			=> $fee,
			'traderDmCost'		=> sprintf($LNG['tr_trade_dm_cost'], pretty_number($darkmatter_cost_trader), $LNG['tech'][921]),
			'requiredDarkMatter'	=> $USER['darkmatter'] < $darkmatter_cost_trader
				? sprintf($LNG['tr_trader_preview'], pretty_number($darkmatter_cost_trader), $LNG['tech'][921]) : false,
		));

		$this->display('page.trader.trade.tpl');
	}
	
	function send()
	{
		$this->requirePost('game.php?page=trader');
		global $USER, $PLANET, $LNG, $resource;
		
		if ($USER['darkmatter'] < self::getDarkMatterCost($USER)) {
			$this->redirectTo('game.php?page=trader');
		}
		
		$resourceID	= HTTP::_GP('resource', 0);
		
		if(!in_array($resourceID, array_keys(self::$Charge))) {
			$this->printMessage($LNG['invalid_action'], array(array(
				'label'	=> $LNG['sys_back'],
				'url'	=> 'game.php?page=trader'
			)));
		}

		$getTradeResources	= HTTP::_GP('trade', array());
		
		$tradeResources		= array_values(array_diff(array_keys(self::$Charge[$resourceID]), array($resourceID)));
		// The whole trade, Merchant fee included, must be affordable before any balance changes.
		$fee				= self::getFee($USER);
		$tradePrice			= 0;
		foreach($tradeResources as $tradeRessID)
		{
			if(isset($getTradeResources[$tradeRessID]))
			{
				$tradePrice	+= self::getPrice(max(0, round((float) $getTradeResources[$tradeRessID])), self::$Charge[$resourceID][$tradeRessID], $fee);
			}
		}
		if($tradePrice > $PLANET[$resource[$resourceID]])
		{
			$this->printMessage(sprintf($LNG['tr_not_enought'], $LNG['tech'][$resourceID]), array(array(
				'label'	=> $LNG['sys_back'],
				'url'	=> 'game.php?page=trader'
			)));
		}
		
		$tradeSum 			= 0;
		$received = [];
		
		foreach($tradeResources as $tradeRessID)
		{
			if(!isset($getTradeResources[$tradeRessID]))
			{
				continue;
			}
			$tradeAmount	= max(0, round((float) $getTradeResources[$tradeRessID]));
			
			if(empty($tradeAmount) || !isset(self::$Charge[$resourceID][$tradeRessID]))
			{
				continue;  
			}
			
			if(isset($PLANET[$resource[$resourceID]]))
			{
				$usedResources	= self::getPrice($tradeAmount, self::$Charge[$resourceID][$tradeRessID], $fee);
				
				if($usedResources > $PLANET[$resource[$resourceID]])
				{
					$this->printMessage(sprintf($LNG['tr_not_enought'], $LNG['tech'][$resourceID]), array(array(
						'label'	=> $LNG['sys_back'],
						'url'	=> 'game.php?page=trader'
					)));
				}
				
				$tradeSum	  						+= $tradeAmount;
				$PLANET[$resource[$resourceID]]		-= $usedResources;
			}
			else
			{
				throw new Exception('Unknown resource ID #'.$resourceID);
			}
			
			if(isset($PLANET[$resource[$tradeRessID]]))
			{
				$PLANET[$resource[$tradeRessID]]	+= $tradeAmount;
				$received[$tradeRessID] = $tradeAmount;
			}
			else
			{
				throw new Exception('Unknown resource ID #'.$tradeRessID);
			}
		}
		
		if ($tradeSum > 0)
		{
			$cost = self::getDarkMatterCost($USER);
			$USER[$resource[921]] -= $cost;
			PlayerTelemetry::action('trade.exchange', $PLANET['id'], element: $resourceID, amount: $tradePrice,
				data: json_encode([$received, $cost]));
		}
		
		$this->printMessage($LNG['tr_exchange_done'], array(array(
			'label'	=> $LNG['sys_forward'],
			'url'	=> 'game.php?page=trader'
		)));
	}
}