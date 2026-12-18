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

class ShowBuildingsPage extends AbstractGamePage
{	
	public static $requireModule = MODULE_BUILDING;

	function __construct() 
	{
		parent::__construct();
	}
	
	private function CancelBuildingFromQueue()
	{
		global $PLANET, $USER, $resource;
		$CurrentQueue  = unserialize($PLANET['b_building_id']);
		if (empty($CurrentQueue))
		{
			$PLANET['b_building_id']	= '';
			$PLANET['b_building']		= 0;
			return false;
		}

		// Defense in depth: without the economy layer the refund below is never persisted and ecoObj would fatal.
		if(!isset($this->ecoObj)) {
			error_log('ShowBuildingsPage::CancelBuildingFromQueue: aborted, economy layer inactive');
			return false;
		}

		$Element             	= $CurrentQueue[0][0];
		$BuildMode          	= $CurrentQueue[0][4];

		// The running order was paid at the level it stores: AddBuildingToQueue and SetNextQueueElementOnTop
		// both store the level they charged. Only build_cancel_refund % of that price comes back.
		$costResources			= BuildFunctions::getElementPrice($USER, $PLANET, $Element, $BuildMode == 'destroy', $CurrentQueue[0][1]);
		$refund					= BuildFunctions::getRefund($costResources, BuildFunctions::cancelRefundRatio('build_cancel_refund', 75));

		if(isset($refund[901])) { $PLANET[$resource[901]]	+= $refund[901]; }
		if(isset($refund[902])) { $PLANET[$resource[902]]	+= $refund[902]; }
		if(isset($refund[903])) { $PLANET[$resource[903]]	+= $refund[903]; }
		if(isset($refund[921])) { $USER[$resource[921]]		+= $refund[921]; }
		$order = array_shift($CurrentQueue);
		if (count($CurrentQueue) == 0) {
			$PLANET['b_building']    	= 0;
			$PLANET['b_building_id'] 	= '';
		} else {
			// Later orders of the same building were counted on top of the cancelled one.
			$NewQueueArray	= BuildFunctions::removeLaterQueueOrders($CurrentQueue, $Element);

			if(!empty($NewQueueArray)) {
				$PLANET['b_building']    	= TIMESTAMP;
				$PLANET['b_building_id'] 	= serialize(BuildFunctions::rescheduleBuildingQueue($USER, $PLANET, $NewQueueArray, TIMESTAMP));
				$this->ecoObj->setData($USER, $PLANET);
				$this->ecoObj->SetNextQueueElementOnTop();
				list($USER, $PLANET)		= $this->ecoObj->getData();
			} else {
				$PLANET['b_building']    	= 0;
				$PLANET['b_building_id'] 	= '';
			}
		}
		PlayerTelemetry::action('building.cancel', $PLANET['id'], element: $Element,
			amount: BuildFunctions::displayedBuildingQueueLevel($order[1], $BuildMode));
		return true;
	}

	private function RemoveBuildingFromQueue($QueueID)
	{
		global $USER, $PLANET;
		if ($QueueID <= 1 || empty($PLANET['b_building_id'])) {
            return false;
        }

		$CurrentQueue  = unserialize($PLANET['b_building_id']);
        $CurrentQueue = array_values($CurrentQueue);
        if (!isset($CurrentQueue[$QueueID - 1])) {
            // Avoid race conditions
            return false;
        }

		// $QueueID counts from 1. The removed order and the later orders of the same building go:
		// their levels were counted on top of it. Other buildings keep their place and level.
		$order = $CurrentQueue[$QueueID - 1];
		$Element = $order[0];
		$BuildEndTime	= $CurrentQueue[$QueueID - 2][3];
		$LaterOrders	= array();
		foreach(BuildFunctions::removeLaterQueueOrders(array_slice($CurrentQueue, $QueueID - 1), $Element) as $ListIDArray)
		{
			if(!empty($ListIDArray[0]))
				$LaterOrders[]	= $ListIDArray;
		}
		$NewQueueArray	= array_merge(array_slice($CurrentQueue, 0, $QueueID - 1),
			BuildFunctions::rescheduleBuildingQueue($USER, $PLANET, $LaterOrders, $BuildEndTime));

		if(!empty($NewQueueArray))
			$PLANET['b_building_id'] = serialize($NewQueueArray);
		else
			$PLANET['b_building_id'] = "";

		PlayerTelemetry::action('building.remove', $PLANET['id'], element: $Element,
			amount: BuildFunctions::displayedBuildingQueueLevel($order[1], $order[4]));
        return true;
	}

	private function AddBuildingToQueue($Element, $AddMode = true): bool
	{
		global $PLANET, $USER, $resource, $reslist, $pricelist;
		
		// Scientifique Fou: production buildings on moons too.
		$allowedBuildings	= ClassAbilities::allowedBuildings($USER, $reslist, (int) $PLANET['planet_type']);
		if(!in_array($Element, $allowedBuildings)
			|| !BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element)
			|| ($Element == 31 && $USER["b_tech_planet"] != 0)
			|| (($Element == 15 || $Element == 21) && !empty($PLANET['b_hangar_id']))
			|| (!$AddMode && $PLANET[$resource[$Element]] == 0)
		)
		{
			return false;
		}
		
		$CurrentQueue  		= unserialize($PLANET['b_building_id']);

				
		if (!empty($CurrentQueue)) {
			$ActualCount	= count($CurrentQueue);
		} else {
			$CurrentQueue	= array();
			$ActualCount	= 0;
		}
		
		$CurrentMaxFields  	= CalculateMaxPlanetFields($PLANET);

		$config	= Config::get();

		if (($config->max_elements_build != 0 && $ActualCount == $config->max_elements_build)
			|| ($AddMode && $PLANET["field_current"] >= ($CurrentMaxFields - $ActualCount)))
		{
			return false;
		}
	
		$BuildMode 			= $AddMode ? 'build' : 'destroy';
		$BuildLevel			= $PLANET[$resource[$Element]] + 1;
		
		if($ActualCount == 0)
		{
			if($pricelist[$Element]['max'] < $BuildLevel)
				return false;
			$costResources			= BuildFunctions::getElementPrice($USER, $PLANET, $Element, !$AddMode, $BuildLevel);
			//$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element, !$AddMode, $BuildLevel);
			
			if(!BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources, $BuildMode))
				return false;
			
			if(isset($costResources[901])) { $PLANET[$resource[901]]	-= $costResources[901]; }
			if(isset($costResources[902])) { $PLANET[$resource[902]]	-= $costResources[902]; }
			if(isset($costResources[903])) { $PLANET[$resource[903]]	-= $costResources[903]; }
			if(isset($costResources[921])) { $USER[$resource[921]]		-= $costResources[921]; }
			
			$elementTime    			= BuildFunctions::getBuildingTime($USER, $PLANET, $Element, $costResources);
			$BuildEndTime				= TIMESTAMP + $elementTime;
			
			$PLANET['b_building_id']	= serialize(array(array($Element, $BuildLevel, $elementTime, $BuildEndTime, $BuildMode)));
			$PLANET['b_building']		= $BuildEndTime;
			
		} else {
			$addLevel = 0;
			foreach($CurrentQueue as $QueueSubArray)
			{
				if($QueueSubArray[0] != $Element)
					continue;
					
				if($QueueSubArray[4] == 'build')
					$addLevel++;
				else
					$addLevel--;
			}
			
			$BuildLevel					+= $addLevel;
			
			// A demolish stores the demolished level + 1: below 2 the queued orders leave nothing to demolish.
			if(!$AddMode && $BuildLevel <= 1)
				return false;
				
			if($pricelist[$Element]['max'] < $BuildLevel)
				return false;
				
			$elementTime    			= BuildFunctions::getBuildingTime($USER, $PLANET, $Element, NULL, !$AddMode, $BuildLevel);
			$BuildEndTime				= $CurrentQueue[$ActualCount - 1][3] + $elementTime;
			$CurrentQueue[]				= array($Element, $BuildLevel, $elementTime, $BuildEndTime, $BuildMode);
			$PLANET['b_building_id']	= serialize($CurrentQueue);		
		}
		PlayerTelemetry::action($AddMode ? 'building.add' : 'building.demolish', $PLANET['id'], element: $Element,
			amount: BuildFunctions::displayedBuildingQueueLevel($BuildLevel, $BuildMode));
		return true;
	}

	private function getQueueData()
	{
		global $LNG, $PLANET, $USER;
		
		$scriptData		= array();
		$quickinfo		= array();
		
		if ($PLANET['b_building'] == 0 || $PLANET['b_building_id'] == "")
			return array('queue' => $scriptData, 'quickinfo' => $quickinfo);
		
		$buildQueue		= unserialize($PLANET['b_building_id']);
		
		foreach($buildQueue as $BuildArray) {
			if ($BuildArray[3] < TIMESTAMP)
				continue;

			$storedLevel	= (int) $BuildArray[1];
			$buildMode		= $BuildArray[4];
			$quickinfo[$BuildArray[0]]	= BuildFunctions::buildingLevelAfterQueueEntry($storedLevel, $buildMode);
			
			$scriptData[] = array(
				'element'	=> $BuildArray[0], 
				'level' 	=> BuildFunctions::displayedBuildingQueueLevel($storedLevel, $buildMode), 
				'time' 		=> $BuildArray[2], 
				'resttime' 	=> ($BuildArray[3] - TIMESTAMP), 
				'destroy' 	=> ($buildMode == 'destroy'), 
				'endtime' 	=> _date('U', $BuildArray[3], $USER['timezone']),
				'display' 	=> _date($LNG['php_tdformat'], $BuildArray[3], $USER['timezone']),
			);
		}
		
		return array('queue' => $scriptData, 'quickinfo' => $quickinfo);
	}

	public function show()
	{
		global $ProdGrid, $LNG, $resource, $reslist, $PLANET, $USER, $pricelist;
		
		$TheCommand		= HTTP::_GP('cmd', '');

		// wellformed buildURLs
		if(!empty($TheCommand) && $_SERVER['REQUEST_METHOD'] === 'POST' && $USER['urlaubs_modus'] == 0)
		{
			$Element     	= HTTP::_GP('building', 0);
			$ListID      	= HTTP::_GP('listid', 0);
			switch($TheCommand)
			{
				case 'cancel':
					$this->CancelBuildingFromQueue();
				break;
				case 'remove':
					$this->RemoveBuildingFromQueue($ListID);
				break;
				case 'insert':
					$this->AddBuildingToQueue($Element, true);
				break;
				case 'destroy':
					if (!$this->AddBuildingToQueue($Element, false)) {
						$this->redirectTo('game.php?page=buildings&destroyFailed=1');
					}
				break;
			}
			
			$this->redirectTo('game.php?page=buildings');
		}

		$config				= Config::get();

		$queueData	 		= $this->getQueueData();
		$Queue	 			= $queueData['queue'];
		$QueueCount			= count($Queue);
		$CanBuildElement 	= isVacationMode($USER) || $config->max_elements_build == 0 || $QueueCount < $config->max_elements_build;
		$CurrentMaxFields   = CalculateMaxPlanetFields($PLANET);
		
		$RoomIsOk 			= $PLANET['field_current'] < ($CurrentMaxFields - $QueueCount);
				
		$BuildEnergy		= $USER[$resource[113]];
		$BuildLevelFactor   = 10;
		$BuildTemp          = $PLANET['temp_max'];

        $BuildInfoList      = array();
		$Elements			= ClassAbilities::allowedBuildings($USER, $reslist, (int) $PLANET['planet_type']);
		
		foreach($Elements as $Element)
		{
			// A building whose requirements fell below (a demolished Robotics Factory) stays listed, locked.
			$locked = !BuildFunctions::isTechnologieAccessible($USER, $PLANET, $Element);
			if ($locked && $PLANET[$resource[$Element]] == 0)
				continue;

			$infoEnergy	= "";
			
			if(isset($queueData['quickinfo'][$Element]))
			{
				$levelToBuild	= $queueData['quickinfo'][$Element];
			}
			else
			{
				$levelToBuild	= $PLANET[$resource[$Element]];
			}
			
			if(in_array($Element, $reslist['prod']))
			{
				$BuildLevel	= $PLANET[$resource[$Element]];
				$Need		= eval(ResourceUpdate::getProd($ProdGrid[$Element]['production'][911]));
									
				$BuildLevel	= $levelToBuild + 1;
				$Prod		= eval(ResourceUpdate::getProd($ProdGrid[$Element]['production'][911]));
					
				$requireEnergy	= $Prod - $Need;
				$requireEnergy	= round($requireEnergy * $config->energySpeed);

				if($requireEnergy < 0) {
					$infoEnergy	= sprintf($LNG['bd_need_engine'], pretty_number(abs($requireEnergy)), $LNG['tech'][911]);
				} else {
					$infoEnergy	= sprintf($LNG['bd_more_engine'], pretty_number(abs($requireEnergy)), $LNG['tech'][911]);
				}
			}
			
			$costResources		= BuildFunctions::getElementPrice($USER, $PLANET, $Element, false, $levelToBuild+1);
			$costOverflow		= BuildFunctions::getRestPrice($USER, $PLANET, $Element, $costResources);
			$elementTime    	= BuildFunctions::getBuildingTime($USER, $PLANET, $Element, $costResources);
			$destroyResources	= BuildFunctions::getElementPrice($USER, $PLANET, $Element, true, $levelToBuild + 1);
			$destroyTime		= BuildFunctions::getBuildingTime($USER, $PLANET, $Element, $destroyResources);
			$destroyOverflow	= BuildFunctions::getRestPrice($USER, $PLANET, $Element, $destroyResources);
			$buyable			= $QueueCount != 0 || BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $costResources);

			$BuildInfoList[$Element]	= array(
				'level'				=> $PLANET[$resource[$Element]],
				'maxLevel'			=> $pricelist[$Element]['max'],
				'infoEnergy'		=> $infoEnergy,
				'costResources'		=> $costResources,
				'costOverflow'		=> $costOverflow,
				'elementTime'    	=> $elementTime,
				'destroyResources'	=> $destroyResources,
				'destroyTime'		=> $destroyTime,
				'destroyOverflow'	=> $destroyOverflow,
				'destroyBuyable'	=> $QueueCount != 0 || BuildFunctions::isElementBuyable($USER, $PLANET, $Element, $destroyResources),
				'busy'				=> (in_array($Element, [6, 31]) && $USER['b_tech_planet'] != 0)
					|| (in_array($Element, [15, 21]) && !empty($PLANET['b_hangar_id'])),
				'buyable'			=> $buyable,
				'locked'			=> $locked,
				'levelToBuild'		=> $levelToBuild,
			);
		}

		
		if ($QueueCount != 0) {
			$this->tplObj->loadscript('buildlist.js');
		}
		
		require_once 'includes/classes/cronjob/DmMailCronjob.class.php';
		$mailGauge = DmMailCronjob::gauge((int) $PLANET['post_mail'], (int) ($USER['post_mail_progress'] ?? 0));
		$this->assign(array(
			'BuildInfoList'		=> $BuildInfoList,
			'CanBuildElement'	=> $CanBuildElement,
			'queueFullMessage'	=> sprintf($LNG['bd_max_builds'], $config->max_elements_build),
			'RoomIsOk'			=> $RoomIsOk,
			'Queue'				=> $Queue,
			'destroyFailed'		=> HTTP::_GP('destroyFailed', 0),
			'HaveMissiles'		=> (bool) $PLANET[$resource[503]] + $PLANET[$resource[502]],
			// Without the gauge (S19 or daily mode) the card shows no gauge.
			'postMailGauge' => DmMailCronjob::hasGauge($USER['universe']) ? $mailGauge['percent'] : null,
			'postMailRules' => DmMailCronjob::rulesText($LNG, $USER['universe']),
			'postMailRemaining' => $mailGauge['cap'] - $mailGauge['progress'],
		));
			
		$this->display('page.buildings.default.tpl');
	}
}
