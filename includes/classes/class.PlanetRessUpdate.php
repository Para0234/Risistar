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
class ResourceUpdate
{
	/** Production setting of a building running at full production (the Resources page offers 0 to 100 %). */
	const FULL_PRODUCTION = 10;

	/** Technology the production formulas read as $BuildEnergy (the fusion plant's yield). */
	const ENERGY_TECH = 113;

	/** Technology raising the production of each resource, by RESOURCE_TECH_BONUS per level. */
	const RESOURCE_TECHS = array(901 => 131, 902 => 132, 903 => 133);
	const RESOURCE_TECH_BONUS = 0.02;

	/** Production bonus of each Gilbert (239) on the planet. */
	const GILBERT_BONUS = 0.01;

	/**
	 * Production bonus of each planet position, as [metal, crystal, deuterium].
	 * Hot positions favour crystal, the middle favours metal and cold positions favour deuterium.
	 */
	const POSITION_BONUS = array(
		1  => array(0.00, 0.65, 0.00),
		2  => array(0.00, 0.60, 0.00),
		3  => array(0.00, 0.55, 0.00),
		4  => array(0.00, 0.45, 0.00),
		5  => array(0.10, 0.35, 0.00),
		6  => array(0.20, 0.20, 0.00),
		7  => array(0.30, 0.10, 0.00),
		8  => array(0.40, 0.00, 0.00),
		9  => array(0.30, 0.00, 0.10),
		10 => array(0.20, 0.00, 0.20),
		11 => array(0.10, 0.00, 0.30),
		12 => array(0.00, 0.00, 0.40),
		13 => array(0.00, 0.00, 0.45),
		14 => array(0.00, 0.00, 0.50),
		15 => array(0.00, 0.00, 0.55),
	);

	/**
	 * reference of the config object
	 * @var Config
	 */
	private $config			= NULL;
	private $isGlobalMode 	= NULL;
	private $TIME			= NULL;
	private $HASH			= NULL;
	private $ProductionTime	= NULL;
	private $PLANET			= array();
	private $USER			= array();
	private $Builded		= array();
	private $Build			= true;
	private $Tech			= true;
	function __construct($Build = true, $Tech = true)
	{
		$this->Build	= $Build;
		$this->Tech		= $Tech;
	}
	public function setData($USER, $PLANET)
	{
		$this->USER		= $USER;
		$this->PLANET	= $PLANET;
	}
	public function getData()
	{
		return array($this->USER, $this->PLANET);
	}
	
	public function ReturnVars() {
		if($this->isGlobalMode)
		{
			$GLOBALS['USER']	= $this->USER;
			$GLOBALS['PLANET']	= $this->PLANET;
			return true;
		} else {
			return array($this->USER, $this->PLANET);
		}
	}
	
	public function CreateHash() {
		global $reslist, $resource;
		$Hash	= array();
		foreach($reslist['prod'] as $ID) {
			$Hash[]	= $this->PLANET[$resource[$ID]];
			$Hash[]	= $this->PLANET[$resource[$ID].'_porcent'];
		}
		
		$ressource	= array_merge(array(), $reslist['resstype'][1], $reslist['resstype'][2]);
		foreach($ressource as $ID) {
			$Hash[]	= $this->basicIncome($ID);
		}
		
		$Hash[]	= $this->config->resource_multiplier;
		$Hash[]	= $this->config->storage_multiplier;
		$Hash[]	= $this->config->energySpeed;
		$factor = isset($this->USER['factor']) ? $this->USER['factor'] : (class_exists('BuildFunctions') ? BuildFunctions::getBonusList($this->USER) : array('Resource' => 1, 'Energy' => 1));
		$Hash[]	= isset($factor['Resource']) ? $factor['Resource'] : 1;
		$Hash[]	= isset($factor['Energy']) ? $factor['Energy'] : 1;
		$Hash[] = $factor['ResourceStorage'] ?? 0;
		$Hash[]	= $this->PLANET[$resource[22]];
		$Hash[]	= $this->PLANET[$resource[23]];
		$Hash[]	= $this->PLANET[$resource[24]];
		$Hash[]	= $this->USER[$resource[131]];
		$Hash[]	= $this->USER[$resource[132]];
		$Hash[]	= $this->USER[$resource[133]];
		$Hash[]	= $this->PLANET[$resource[239]];
		// Running out of a resource changes what the fusion plant can burn.
		foreach($reslist['resstype'][1] as $ID) {
			$Hash[]	= $this->PLANET[$resource[$ID]] <= 0 ? 1 : 0;
		}
		return md5(implode("::", $Hash));
	}
	
	public function CalcResource($USER = NULL, $PLANET = NULL, $SAVE = false, $TIME = NULL, $HASH = true)
	{			
		$this->isGlobalMode	= !isset($USER, $PLANET) ? true : false;
		$this->USER			= $this->isGlobalMode ? $GLOBALS['USER'] : $USER;
		$this->PLANET		= $this->isGlobalMode ? $GLOBALS['PLANET'] : $PLANET;
		$this->TIME			= is_null($TIME) ? TIMESTAMP : $TIME;
		$this->config		= Config::get($this->USER['universe']);
		if (empty($this->USER['factor'])) {
			$this->USER['factor'] = BuildFunctions::getBonusList($this->USER);
		}
		self::rememberLoadedDarkmatter($this->USER);
		self::rememberLoadedResearch($this->USER);

		if($this->USER['urlaubs_modus'] == 1)
		{
			$this->UpdateResource($this->TIME, $HASH);
			return $this->ReturnVars();
		}
			
		if($this->Build)
		{
			$this->ShipyardQueue();
			if($this->Tech == true && $this->USER['b_tech'] != 0 && $this->USER['b_tech'] < $this->TIME)
				$this->ResearchQueue();
			if($this->PLANET['b_building'] != 0)
				$this->BuildingQueue();
		}
		
		$this->UpdateResource($this->TIME, $HASH);
			
		if($SAVE === true)
			list($this->USER, $this->PLANET) = $this->SavePlanetToDB($this->USER, $this->PLANET);

		return $this->ReturnVars();
	}

	/**
	 * The research of a user row as the request read it. SavePlanetToDB writes the research only over this state
	 * and ShowResearchPage acts only on it, so a second session of the same account cannot bring back an order
	 * cancelled meanwhile or finish the same order twice. Keeps a value already set.
	 */
	public static function rememberLoadedResearch(array &$USER)
	{
		if (!isset($USER['research_loaded']) && array_key_exists('b_tech_queue', $USER)) {
			$USER['research_loaded'] = self::researchOf($USER);
		}
	}

	/** The research columns of a user row, compared as stored. */
	public static function researchOf(array $row): array
	{
		$state = array();
		foreach (array('b_tech', 'b_tech_id', 'b_tech_planet', 'b_tech_queue') as $column) {
			$state[$column] = (string) ($row[$column] ?? '');
		}
		return $state;
	}

	/**
	 * Remembers the dark matter of a user row as it was read from the database.
	 * SavePlanetToDB writes only the difference from this value, so two requests
	 * of the same account running at the same time cannot overwrite each other's
	 * spending or gains. Keeps a value already set (by common.php or an earlier call).
	 */
	public static function rememberLoadedDarkmatter(array &$USER)
	{
		if (!isset($USER['darkmatter_loaded']) && isset($USER['darkmatter'])) {
			$USER['darkmatter_loaded'] = $USER['darkmatter'];
		}
	}
	
	public function UpdateResource($TIME, $HASH = false)
	{
		$this->ProductionTime  			= ($TIME - $this->PLANET['last_update']);
		
		if($this->ProductionTime > 0)
		{
			$this->PLANET['last_update']	= $TIME;
			// Lair depots change only through fights, even while the module is off.
			if(!empty($this->PLANET['lair_tier'])) {
				$this->PLANET['metal_perhour']		= $this->PLANET['crystal_perhour']	= $this->PLANET['deuterium_perhour'] = 0;
				$this->PLANET['energy']				= $this->PLANET['energy_used']		= 0;
				return;
			}
			if($HASH === false) {
				$this->ReBuildCache();
			} else {
				$this->HASH		= $this->CreateHash();
				if($this->PLANET['eco_hash'] !== $this->HASH) {
					$this->PLANET['eco_hash'] = $this->HASH;
					$this->ReBuildCache();
				}
			}
			$this->ExecCalc();
		}
	}
	
	private function ExecCalc()
	{
//		if($this->PLANET['planet_type'] == 3)
//			return;
			
		$MaxMetalStorage		= $this->PLANET['metal_max']     * $this->config->max_overflow;
		$MaxCristalStorage		= $this->PLANET['crystal_max']   * $this->config->max_overflow;
		$MaxDeuteriumStorage	= $this->PLANET['deuterium_max'] * $this->config->max_overflow;
		
		$MetalTheoretical		= $this->ProductionTime * (($this->basicIncome(901) * $this->config->resource_multiplier) + $this->PLANET['metal_perhour']) / 3600;
		
		if($MetalTheoretical < 0)
		{
			$this->PLANET['metal']      = max($this->PLANET['metal'] + $MetalTheoretical, 0);
		} 
		elseif ($this->PLANET['metal'] <= $MaxMetalStorage)
		{
			$this->PLANET['metal']      = min($this->PLANET['metal'] + $MetalTheoretical, $MaxMetalStorage);
		}
				
		$CristalTheoretical	= $this->ProductionTime * (($this->basicIncome(902) * $this->config->resource_multiplier) + $this->PLANET['crystal_perhour']) / 3600;
		if ($CristalTheoretical < 0)
		{
			$this->PLANET['crystal']      = max($this->PLANET['crystal'] + $CristalTheoretical, 0);
		} 
		elseif ($this->PLANET['crystal'] <= $MaxCristalStorage ) 
		{
			$this->PLANET['crystal']      = min($this->PLANET['crystal'] + $CristalTheoretical, $MaxCristalStorage);
		}
		
		$DeuteriumTheoretical	= $this->ProductionTime * (($this->basicIncome(903) * $this->config->resource_multiplier) + $this->PLANET['deuterium_perhour']) / 3600;
		if ($DeuteriumTheoretical < 0)
		{
			$this->PLANET['deuterium']    = max($this->PLANET['deuterium'] + $DeuteriumTheoretical, 0);
		} 
		elseif($this->PLANET['deuterium'] <= $MaxDeuteriumStorage) 
		{
			$this->PLANET['deuterium']    = min($this->PLANET['deuterium'] + $DeuteriumTheoretical, $MaxDeuteriumStorage);
		}
		
		$this->PLANET['metal']		= max($this->PLANET['metal'], 0);
		$this->PLANET['crystal']	= max($this->PLANET['crystal'], 0);
		$this->PLANET['deuterium']	= max($this->PLANET['deuterium'], 0);
	}
	
	/**
	 * Basic income of a resource on the planet being updated: none on a moon. Read from the config
	 * without changing it, so a moon updated first does not cut the income of the planets after it.
	 */
	private function basicIncome($resourceID)
	{
		return self::basicIncomeOf($this->PLANET, $this->config, $resourceID);
	}

	/** Basic income of a resource on a planet, before the speed of the universe: none on moons. */
	public static function basicIncomeOf(array $planet, $config, $resourceID)
	{
		global $resource;

		if (($planet['planet_type'] ?? 1) == 3) {
			return 0;
		}

		return $config->{$resource[$resourceID].'_basic_income'};
	}

	public static function getProd($Calculation)
	{
		return 'return '.$Calculation.';';
	}
	
	public static function getNetworkLevel($USER, $PLANET)
	{
		global $resource;
		$researchLevelList	= array($PLANET[$resource[31]]);
		if($USER[$resource[123]] > 0)
		{
			$sql = 'SELECT '.$resource[31].' FROM %%PLANETS%% WHERE id != :planetId AND id_owner = :userId AND destruyed = 0 ORDER BY '.$resource[31].' DESC LIMIT :limit;';
			$researchResult = Database::get()->select($sql, array(
				':limit'	=> (int) $USER[$resource[123]],
				':planetId'	=> $PLANET['id'],
				':userId'	=> $USER['id']
			));
			foreach($researchResult as $researchRow)
			{
				$researchLevelList[]	= $researchRow[$resource[31]];
			}
		}
		
		return $researchLevelList;
	}
	
	/**
	 * @param array $starved resources the planet has run out of and burns faster than it makes;
	 *                       buildings that burn them (the fusion plant) stay idle
	 */
	public function ReBuildCache($starved = array())
	{
		global $ProdGrid, $resource, $reslist;
		
		$temp	= array(
			901	=> array(
				'max'	=> 0,
				'plus'	=> 0,
				'minus'	=> 0,
			),
			902	=> array(
				'max'	=> 0,
				'plus'	=> 0,
				'minus'	=> 0,
			),
			903	=> array(
				'max'	=> 0,
				'plus'	=> 0,
				'minus'	=> 0,
			),
			911	=> array(
				'plus'	=> 0,
				'minus'	=> 0,
			)
		);
		
		$BuildTemp		= $this->PLANET['temp_max'];
		$BuildEnergy	= $this->USER[$resource[self::ENERGY_TECH]];
		
		foreach($reslist['storage'] as $ProdID)
		{
			foreach($reslist['resstype'][1] as $ID) 
			{
				if(!isset($ProdGrid[$ProdID]['storage'][$ID]))
					continue;
					
				$BuildLevel 		= $this->PLANET[$resource[$ProdID]];
				$temp[$ID]['max']	+= round(eval(self::getProd($ProdGrid[$ProdID]['storage'][$ID])));
			}
		}
		
		$ressIDs	= array_merge(array(), $reslist['resstype'][1], $reslist['resstype'][2]);
		
		foreach($reslist['prod'] as $ProdID)
		{	
			$BuildLevelFactor	= $this->PLANET[$resource[$ProdID].'_porcent'];
			$BuildLevel 		= $this->PLANET[$resource[$ProdID]];
			
			foreach($starved as $ID)
			{
				if(isset($ProdGrid[$ProdID]['production'][$ID]) && eval(self::getProd($ProdGrid[$ProdID]['production'][$ID])) < 0)
				{
					continue 2;
				}
			}
			
			foreach($ressIDs as $ID) 
			{
				if(!isset($ProdGrid[$ProdID]['production'][$ID]))
					continue;
				
				$Production	= eval(self::getProd($ProdGrid[$ProdID]['production'][$ID]));
				
				if($Production > 0) {					
					$temp[$ID]['plus']	+= $Production;
				} else {
					$temp[$ID]['minus']	+= $Production;
				}
			}
		}
		$this->PLANET['metal_max']			= $temp[901]['max'] * $this->config->storage_multiplier * (1 + $this->USER['factor']['ResourceStorage']);
		$this->PLANET['crystal_max']		= $temp[902]['max'] * $this->config->storage_multiplier * (1 + $this->USER['factor']['ResourceStorage']);
		$this->PLANET['deuterium_max']		= $temp[903]['max'] * $this->config->storage_multiplier * (1 + $this->USER['factor']['ResourceStorage']);
		$this->PLANET['energy']				= round($temp[911]['plus'] * $this->config->energySpeed * (1 + $this->USER['factor']['Energy']));
		$this->PLANET['energy_used']		= $temp[911]['minus'] * $this->config->energySpeed;
		if($this->PLANET['energy_used'] == 0) {
			$this->PLANET['metal_perhour']		= 0;
			$this->PLANET['crystal_perhour']	= 0;
			$this->PLANET['deuterium_perhour']	= 0;
		} else {
			$prodLevel	= min(1, $this->PLANET['energy'] / abs($this->PLANET['energy_used']));
			$positionBonus = array_combine(array_keys(self::RESOURCE_TECHS), self::getPositionBonus($this->PLANET['planet']));

			// The position bonus raises what the planet makes, not what it burns (the fusion plant's deuterium).
			// The simulator counts it the same way from these constants (SimulatorTools::productionModel).
			foreach (self::RESOURCE_TECHS as $ID => $techID)
			{
				$this->PLANET[$resource[$ID].'_perhour']	= ($temp[$ID]['plus'] * (1 + $this->USER['factor']['Resource'] + self::GILBERT_BONUS * $this->PLANET[$resource[239]] + self::RESOURCE_TECH_BONUS * $this->USER[$resource[$techID]]) * $prodLevel * (1 + $positionBonus[$ID]) + $temp[$ID]['minus']) * $this->config->resource_multiplier;
			}
		}
		
		if(empty($starved))
		{
			foreach($reslist['resstype'][1] as $ID)
			{
				$income	= $this->PLANET[$resource[$ID].'_perhour'] + $this->basicIncome($ID) * $this->config->resource_multiplier;
				if($this->PLANET[$resource[$ID]] <= 0 && $temp[$ID]['minus'] < 0 && $income < 0)
				{
					$starved[]	= $ID;
				}
			}
			
			if(!empty($starved))
			{
				$this->ReBuildCache($starved);
			}
		}
	}
	
	/** Production bonus of a planet position, as [metal, crystal, deuterium] (POSITION_BONUS). */
	public static function getPositionBonus($position)
	{
		return isset(self::POSITION_BONUS[$position]) ? self::POSITION_BONUS[$position] : array(0, 0, 0);
	}

	private function ShipyardQueue()
	{
		global $resource;
		$BuildQueue 	= unserialize($this->PLANET['b_hangar_id']);
		if (!$BuildQueue) {
			$this->PLANET['b_hangar'] = 0;
			$this->PLANET['b_hangar_id'] = '';
			return false;
		}
		$this->PLANET['b_hangar'] 	+= ($this->TIME - $this->PLANET['last_update']);
		$BuildArray					= array();
		foreach($BuildQueue as $Item)
		{
			$AcumTime			= BuildFunctions::getBuildingTime($this->USER, $this->PLANET, $Item[0]);
			$BuildArray[] 		= array($Item[0], $Item[1], $AcumTime);
		}
		$NewQueue	= array();
		$Done		= false;
		foreach($BuildArray as $Item)
		{
			$Element   = $Item[0];
			$Count     = $Item[1];
			if($Done == false) {
				$BuildTime = $Item[2];
				$Element   = (int)$Element;
				if($BuildTime == 0) {			
					if(!isset($this->Builded[$Element]))
						$this->Builded[$Element] = 0;
						
					$this->Builded[$Element]			+= $Count;
					$this->PLANET[$resource[$Element]]	+= $Count;
					continue;					
				}
				
				$Build			= max(min(floor($this->PLANET['b_hangar'] / $BuildTime), $Count), 0);
				if($Build == 0) {
					$NewQueue[]	= array($Element, $Count);
					$Done		= true;
					continue;
				}
				
				if(!isset($this->Builded[$Element]))
					$this->Builded[$Element] = 0;
				
				$this->Builded[$Element]			+= $Build;
				$this->PLANET['b_hangar']			-= $Build * $BuildTime;
				$this->PLANET[$resource[$Element]]	+= $Build;
				$Count								-= $Build;
				
				if ($Count == 0)
					continue;
				else
					$Done	= true;
			}	
			$NewQueue[]	= array($Element, $Count);
		}
		$this->PLANET['b_hangar_id']	= !empty($NewQueue) ? serialize($NewQueue) : '';
		return true;
	}
	
	private function BuildingQueue() 
	{
		while($this->CheckPlanetBuildingQueue())
			$this->SetNextQueueElementOnTop();
	}
	
	private function CheckPlanetBuildingQueue()
	{
		global $resource, $reslist;
		
		if (empty($this->PLANET['b_building_id']) || $this->PLANET['b_building'] > $this->TIME)
			return false;
		
		$CurrentQueue	= unserialize($this->PLANET['b_building_id']);
		$Element      	= $CurrentQueue[0][0];
		$BuildEndTime 	= $CurrentQueue[0][3];
		$BuildMode    	= $CurrentQueue[0][4];
		
		if(!isset($this->Builded[$Element]))
			$this->Builded[$Element] = 0;
		
		if ($BuildMode == 'build')
		{
			$this->PLANET['field_current']		+= 1;
			$this->PLANET[$resource[$Element]]	+= 1;
			$this->Builded[$Element]			+= 1;
		}
		else
		{
			$this->PLANET['field_current'] 		-= 1;
			$this->PLANET[$resource[$Element]] 	-= 1;
			$this->Builded[$Element]			-= 1;
		}
	
		array_shift($CurrentQueue);
		$OnHash	= in_array($Element, $reslist['prod']);
		$this->UpdateResource($BuildEndTime, !$OnHash);			
			
		if (count($CurrentQueue) == 0) {
			$this->PLANET['b_building']    	= 0;
			$this->PLANET['b_building_id'] 	= '';
			return false;
		} else {
			$this->PLANET['b_building_id'] 	= serialize($CurrentQueue);
			return true;
		}
	}	
	public function SetNextQueueElementOnTop()
	{
		global $resource, $pricelist, $LNG;
		if (empty($this->PLANET['b_building_id'])) {
			$this->PLANET['b_building']    = 0;
			$this->PLANET['b_building_id'] = '';
			return false;
		}
		$CurrentQueue 	= array_values(unserialize($this->PLANET['b_building_id']));
		$Loop       	= true;
		$BuildEndTime	= 0;
		$NewQueue		= '';
		while ($Loop === true)
		{
			$ListIDArray		= $CurrentQueue[0];
			$Element			= $ListIDArray[0];
			$BuildMode			= $ListIDArray[4];
			$ForDestroy			= ($BuildMode == 'destroy') ? true : false;
			// The stored level is only an estimate made when the order was queued: an order removed or
			// failed before it leaves it stale. Charge the real next step from the planet, stored like
			// AddBuildingToQueue does (current level + 1, also for a demolish), so a cancel refunds this price.
			$CurrentLevel		= (int) $this->PLANET[$resource[$Element]];
			$Level				= $CurrentLevel + 1;
			$HaveNoMoreLevel	= $ForDestroy && $CurrentLevel <= 0;
			$HaveMaxLevel		= !$ForDestroy && isset($pricelist[$Element]['max']) && $Level > $pricelist[$Element]['max'];
			$costResources		= BuildFunctions::getElementPrice($this->USER, $this->PLANET, $Element, $ForDestroy, $Level);
			$BuildTime			= BuildFunctions::getBuildingTime($this->USER, $this->PLANET, $Element, $costResources);
			$HaveResources		= !$HaveNoMoreLevel && !$HaveMaxLevel && BuildFunctions::isElementBuyable($this->USER, $this->PLANET, $Element, $costResources);
			$BuildEndTime		= $this->PLANET['b_building'] + $BuildTime;
			$CurrentQueue[0]	= array($Element, $Level, $BuildTime, $BuildEndTime, $BuildMode);

			if($HaveResources === true) {
				if(isset($costResources[901])) { $this->PLANET[$resource[901]]	-= $costResources[901]; }
				if(isset($costResources[902])) { $this->PLANET[$resource[902]]	-= $costResources[902]; }
				if(isset($costResources[903])) { $this->PLANET[$resource[903]]	-= $costResources[903]; }
				if(isset($costResources[921])) { $this->USER[$resource[921]]	-= $costResources[921]; }
				$NewQueue               	= serialize($CurrentQueue);
				$Loop                  		= false;
			} else {
				// Later orders of the same building were counted on top of this one: they go with it.
				$CurrentQueue	= BuildFunctions::removeLaterQueueOrders($CurrentQueue, $Element);

				if (count($CurrentQueue) == 0) {
					$BuildEndTime  = 0;
					$NewQueue      = '';
					$Loop          = false;
				} else {
					$CurrentQueue	= BuildFunctions::rescheduleBuildingQueue($this->USER, $this->PLANET, $CurrentQueue, $BuildEndTime - $BuildTime);
				}
			}
		}
			
		$this->PLANET['b_building']    = $BuildEndTime;
		$this->PLANET['b_building_id'] = $NewQueue;
		return true;
	}
		
	/**
	 * False when another session changed the research after this request read the account. The stored state,
	 * locked until the end of the request, is then shown; the save at the end keeps it (it writes the research
	 * only over the state read), and no order is added, removed or refunded.
	 */
	public static function researchAsRead(array &$USER): bool
	{
		$stored = Database::get()->selectSingle('SELECT b_tech, b_tech_id, b_tech_planet, b_tech_queue FROM %%USERS%% WHERE id = :userId FOR UPDATE;',
			array(':userId' => $USER['id']));
		if (empty($stored)) {
			return false;
		}
		$loaded = $USER['research_loaded'] ?? self::researchOf($USER);
		if (self::researchOf($stored) === $loaded) {
			return true;
		}
		$USER = array_merge($USER, $stored);
		return false;
	}

	private function ResearchQueue()
	{
		// Lock payment planets before the account, as in SavePlanetToDB.
		$db = Database::get();
		if ($db->getTransactionDepth() > 0) {
			$orders = unserialize($this->USER['b_tech_queue'], ['allowed_classes' => false]);
			$planets = array_unique(array_column(array_slice($orders ?: [], 1), 4));
			sort($planets, SORT_NUMERIC);
			foreach ($planets as $id) {
				if ($id != $this->PLANET['id']) {
					$db->lockPlanet($id);
				}
			}
			if (!self::researchAsRead($this->USER)) {
				return;
			}
		}
		while($this->CheckUserTechQueue())
			$this->SetNextQueueTechOnTop();
	}
	
	private function CheckUserTechQueue()
	{
		global $resource;
		
		if (empty($this->USER['b_tech_id']) || $this->USER['b_tech'] > $this->TIME)
			return false;
		
		if(!isset($this->Builded[$this->USER['b_tech_id']]))
			$this->Builded[$this->USER['b_tech_id']]	= 0;
			
		$this->Builded[$this->USER['b_tech_id']]			+= 1;
		$this->USER[$resource[$this->USER['b_tech_id']]]	+= 1;
	
		$CurrentQueue	= unserialize($this->USER['b_tech_queue']);
		array_shift($CurrentQueue);		
			
		$this->USER['b_tech_id']		= 0;
		if (count($CurrentQueue) == 0) {
			$this->USER['b_tech'] 			= 0;
			$this->USER['b_tech_id']		= 0;
			$this->USER['b_tech_planet']	= 0;
			$this->USER['b_tech_queue']		= '';
			return false;
		} else {
			$this->USER['b_tech_queue'] 	= serialize(array_values($CurrentQueue));
			return true;
		}
	}	
	
	public function SetNextQueueTechOnTop()
	{
		global $resource, $pricelist, $LNG;
		if (empty($this->USER['b_tech_queue'])) {
			$this->USER['b_tech'] 			= 0;
			$this->USER['b_tech_id']		= 0;
			$this->USER['b_tech_planet']	= 0;
			$this->USER['b_tech_queue']		= '';
			return false;
		}
		$CurrentQueue 	= unserialize($this->USER['b_tech_queue']);
		$Loop       	= true;
		while ($Loop == true)
		{
			$ListIDArray        = $CurrentQueue[0];
			$isAnotherPlanet	= $ListIDArray[4] != $this->PLANET['id'];
			if($isAnotherPlanet)
			{
				$sql	= 'SELECT * FROM %%PLANETS%% WHERE id = :planetId AND destruyed = 0 FOR UPDATE;';
				$PLANET	= Database::get()->selectSingle($sql, array(
					':planetId'	=> $ListIDArray[4],
				));

				// The planet was abandoned or deleted: drop its order and later orders of the same research, like a cancel
				if(empty($PLANET))
				{
					$NewQueue	= array();
					foreach($CurrentQueue as $entry) {
						if($entry[0] != $ListIDArray[0]) {
							$NewQueue[]	= $entry;
						}
					}
					$CurrentQueue	= $NewQueue;

					if(empty($CurrentQueue)) {
						$this->USER['b_tech'] 			= 0;
						$this->USER['b_tech_id']		= 0;
						$this->USER['b_tech_planet']	= 0;
						$this->USER['b_tech_queue']		= '';
						return false;
					}
					continue;
				}

				$RPLANET 		= new ResourceUpdate(true, false);
				list(, $PLANET)	= $RPLANET->CalcResource($this->USER, $PLANET, false, $this->USER['b_tech']);
			}
			else
			{
				$PLANET	= $this->PLANET;
			}
			$PLANET[$resource[31].'_inter']	= self::getNetworkLevel($this->USER, $PLANET);
			
			$Element            = $ListIDArray[0];
			// The stored level can be stale (an order removed or failed before it): research the real next level.
			$Level              = (int) $this->USER[$resource[$Element]] + 1;
			$HaveMaxLevel		= isset($pricelist[$Element]['max']) && $Level > $pricelist[$Element]['max'];
			$costResources		= BuildFunctions::getElementPrice($this->USER, $PLANET, $Element, false, $Level);
			$BuildTime			= BuildFunctions::getBuildingTime($this->USER, $PLANET, $Element, $costResources);
			$HaveResources		= !$HaveMaxLevel && BuildFunctions::isElementBuyable($this->USER, $PLANET, $Element, $costResources);
			$BuildEndTime       = $this->USER['b_tech'] + $BuildTime;
			$CurrentQueue[0]	= array($Element, $Level, $BuildTime, $BuildEndTime, $PLANET['id']);
			
			if($HaveResources == true) {
				if(isset($costResources[901])) { $PLANET[$resource[901]]		-= $costResources[901]; }
				if(isset($costResources[902])) { $PLANET[$resource[902]]		-= $costResources[902]; }
				if(isset($costResources[903])) { $PLANET[$resource[903]]		-= $costResources[903]; }
				if(isset($costResources[921])) { $this->USER[$resource[921]]	-= $costResources[921]; }
				$this->USER['b_tech_id']		= $Element;
				$this->USER['b_tech']      		= $BuildEndTime;
				$this->USER['b_tech_planet']	= $PLANET['id'];
				$this->USER['b_tech_queue'] 	= serialize($CurrentQueue);
				$Loop                  			= false;
			} else {
				// Later orders of the same research were counted on top of this one: they go with it.
				$CurrentQueue	= BuildFunctions::removeLaterQueueOrders($CurrentQueue, $Element);
					
				if (count($CurrentQueue) == 0) {
					$this->USER['b_tech'] 			= 0;
					$this->USER['b_tech_id']		= 0;
					$this->USER['b_tech_planet']	= 0;
					$this->USER['b_tech_queue']		= '';
					
					$Loop                  			= false;
				} else {
					$BaseTime						= $BuildEndTime - $BuildTime;
					$NewQueue						= array();
					foreach($CurrentQueue as $ListIDArray)
					{
						$ListIDArray[2]				= BuildFunctions::getBuildingTime($this->USER, $PLANET, $ListIDArray[0], null, false, $ListIDArray[1]);
						$BaseTime					+= $ListIDArray[2];
						$ListIDArray[3]				= $BaseTime;
						$NewQueue[]					= $ListIDArray;
					}
					$CurrentQueue					= $NewQueue;
				}
			}
				
			if($isAnotherPlanet)
			{
				// Takes back the user row: its dark matter is now saved.
				list($this->USER) = $RPLANET->SavePlanetToDB($this->USER, $PLANET);
				$RPLANET		= NULL;
				unset($RPLANET);
			}
			else
			{
				$this->PLANET	= $PLANET;
			}
		}
		return true;
	}
	
	public function SavePlanetToDB($USER = NULL, $PLANET = NULL)
	{
		global $resource, $reslist;
		
		if(is_null($USER))
			global $USER;
			
		if(is_null($PLANET))
			global $PLANET;
		$planetQueries	= array();
		$userQueries	= array();
		$planetParams	= array(
			':planetId'				=> $PLANET['id'],
			':metal'				=> $PLANET['metal'],
			':crystal'				=> $PLANET['crystal'],
			':deuterium'			=> $PLANET['deuterium'],
			':ecoHash'				=> $PLANET['eco_hash'],
			':lastUpdateTime'		=> $PLANET['last_update'],
			':b_building'			=> $PLANET['b_building'],
			':b_building_id' 		=> $PLANET['b_building_id'],
			':field_current' 		=> $PLANET['field_current'],
			':b_hangar_id'			=> $PLANET['b_hangar_id'],
			':metal_perhour'		=> $PLANET['metal_perhour'],
			':crystal_perhour'		=> $PLANET['crystal_perhour'],
			':deuterium_perhour'	=> $PLANET['deuterium_perhour'],
			':metal_max'			=> $PLANET['metal_max'],
			':crystal_max'			=> $PLANET['crystal_max'],
			':deuterium_max'		=> $PLANET['deuterium_max'],
			':energy_used'			=> $PLANET['energy_used'],
			':energy'				=> $PLANET['energy'],
			':b_hangar'				=> $PLANET['b_hangar'],
		);
		// Dark matter is written as the change made by this request, never as an
		// absolute value: a second session of the same account may have spent or
		// received dark matter since this row was read. The column has no decimals,
		// so both values are rounded as the absolute write was. A row whose loaded
		// value is unknown keeps its dark matter.
		$darkmatterDelta = isset($USER['darkmatter_loaded'])
			? round((float) $USER['darkmatter']) - round((float) $USER['darkmatter_loaded'])
			: 0;
		$userParams	= array(
			':userId'				=> $USER['id'],
			':darkmatterDelta'		=> floatToString($darkmatterDelta),
		);
		$researchParams	= array(
			':userId'				=> $USER['id'],
			':b_tech'				=> $USER['b_tech'],
			':b_tech_id'			=> $USER['b_tech_id'],
			':b_tech_planet'		=> $USER['b_tech_planet'],
			':b_tech_queue'			=> $USER['b_tech_queue'],
		);
		if (!empty($this->Builded))
		{
			foreach($this->Builded as $Element => $Count)
			{
				$Element	= (int) $Element;
				
				if(empty($resource[$Element]) || empty($Count)) {
					continue;
				}
				
				if(in_array($Element, $reslist['one']))
				{
					$planetQueries[]						= ', p.'.$resource[$Element].' = :'.$resource[$Element];
					$planetParams[':'.$resource[$Element]]	= '1';
				}
				elseif(isset($PLANET[$resource[$Element]]))
				{
					$planetQueries[]						= ', p.'.$resource[$Element].' = p.'.$resource[$Element].' + :'.$resource[$Element];
					$planetParams[':'.$resource[$Element]]	= floatToString($Count);
				}
				elseif(isset($USER[$resource[$Element]]))
				{
					$userQueries[]								= ', u.'.$resource[$Element].' = u.'.$resource[$Element].' + :'.$resource[$Element];
					$researchParams[':'.$resource[$Element]]	= floatToString($Count);
				}
			}
		}

		// Two single-table updates: the former UPDATE planets, users built an on-disk temporary table on every page.
		$planetSql = 'UPDATE %%PLANETS%% as p SET
		p.metal				= :metal,
		p.crystal			= :crystal,
		p.deuterium			= :deuterium,
		p.eco_hash			= :ecoHash,
		p.last_update		= :lastUpdateTime,
		p.b_building		= :b_building,
		p.b_building_id 	= :b_building_id,
		p.field_current 	= :field_current,
		p.b_hangar_id		= :b_hangar_id,
		p.metal_perhour		= :metal_perhour,
		p.crystal_perhour	= :crystal_perhour,
		p.deuterium_perhour	= :deuterium_perhour,
		p.metal_max			= :metal_max,
		p.crystal_max		= :crystal_max,
		p.deuterium_max		= :deuterium_max,
		p.energy_used		= :energy_used,
		p.energy			= :energy,
		p.b_hangar			= :b_hangar
		'.implode("\n", $planetQueries).'
		WHERE p.id = :planetId;';

		// A spend is applied only if the balance in the database still covers it.
		$darkmatterGuard = '';
		if ($darkmatterDelta < 0) {
			$darkmatterGuard = ' AND u.darkmatter >= :darkmatterNeeded';
			$userParams[':darkmatterNeeded'] = floatToString(-$darkmatterDelta);
		}

		$userSql = 'UPDATE %%USERS%% as u SET
		u.darkmatter		= u.darkmatter + :darkmatterDelta
		WHERE u.id = :userId'.$darkmatterGuard.';';

		// The research is written only when this request changed it (an order added, cancelled or finished), and
		// only over the state it read: another session that changed it meanwhile wins, and this change is dropped.
		$researchSql = null;
		if (!empty($userQueries) || !isset($USER['research_loaded']) || self::researchOf($USER) !== $USER['research_loaded']) {
			$researchSql = 'UPDATE %%USERS%% as u SET
			u.b_tech			= :b_tech,
			u.b_tech_id			= :b_tech_id,
			u.b_tech_planet		= :b_tech_planet,
			u.b_tech_queue		= :b_tech_queue
			'.implode("\n", $userQueries).'
			WHERE u.id = :userId';
			if (isset($USER['research_loaded'])) {
				foreach ($USER['research_loaded'] as $column => $value) {
					$field = $column === 'b_tech_queue' ? "COALESCE(u.b_tech_queue, '')" : 'u.'.$column;
					$researchSql .= ' AND '.$field.' = :loaded_'.$column;
					$researchParams[':loaded_'.$column] = $value;
				}
			}
			$researchSql .= ';';
		}

		$db = Database::get();
		// Both rows change together, as with the former two-table update: a savepoint
		// inside the request transaction, a transaction of its own otherwise. If the
		// users UPDATE fails (lock wait timeout, strict mode), the planets UPDATE is
		// undone too before the error goes up, so the request can never commit one
		// row without the other.
		$nested = $db->getTransactionDepth() > 0;
		$db->beginTransaction();
		try {
			if ($nested) {
				$db->lockPlanet($PLANET['id']);
			}
			$db->update($planetSql, $planetParams);
			$db->update($userSql, $userParams);
			// A spend always changes the row, so no row changed means the guard refused it.
			if ($darkmatterDelta < 0 && $db->rowCount() === 0) {
				throw new DarkMatterShortfallException(sprintf(
					'Dark matter spend of %s refused for user %d: the balance changed in another session.',
					floatToString(-$darkmatterDelta), $USER['id']
				));
			}
			if ($researchSql !== null) {
				$db->update($researchSql, $researchParams);
				if ($db->rowCount() > 0) {
					$USER['research_loaded'] = self::researchOf($USER);
				}
			}
			$db->commit();
		} catch (\Throwable $error) {
			$db->rollBack();
			throw $error;
		}

		// This change is saved: a later save of the same row writes only what comes after it.
		$USER['darkmatter_loaded'] = $USER['darkmatter'];
		$this->Builded	= array();
		return array($USER, $PLANET);
	}
}

/** A dark matter spend that the balance in the database no longer covers (spent meanwhile by another session). */
class DarkMatterShortfallException extends RuntimeException
{
}