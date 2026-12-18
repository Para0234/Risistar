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

class ShowResourcesPage extends AbstractGamePage
{
	public static $requireModule = MODULE_RESSOURCE_LIST;

	function __construct() 
	{
		parent::__construct();
	}
	
	function send()
	{
		global $resource, $USER, $PLANET;
		if ($USER['urlaubs_modus'] == 0)
		{
			$updateSQL	= array();
			if(!isset($_POST['prod']))
				$_POST['prod'] = array();


			$param	= array(':planetId' => $PLANET['id']);
			
			foreach($_POST['prod'] as $resourceId => $Value)
			{
				$FieldName = $resource[$resourceId].'_porcent';
				if (!isset($PLANET[$FieldName]) || !in_array($Value, range(0, ResourceUpdate::FULL_PRODUCTION)))
					continue;
				
				$updateSQL[]	= $FieldName." = :".$FieldName;
				$param[':'.$FieldName]		= (int) $Value;
				$PLANET[$FieldName]			= $Value;
			}

			if(!empty($updateSQL))
			{
				$sql	= 'UPDATE %%PLANETS%% SET '.implode(', ', $updateSQL).' WHERE id = :planetId;';

				Database::get()->update($sql, $param);

				$this->ecoObj->setData($USER, $PLANET);
				$this->ecoObj->ReBuildCache();
				list($USER, $PLANET)	= $this->ecoObj->getData();
				$PLANET['eco_hash'] = $this->ecoObj->CreateHash();
			}
		}

		$this->save();
		$this->redirectTo('game.php?page=resources');
	}
	/**
	 * Hourly production added by the planet's orbital position bonus, on what the mines make
	 * (not on what the fusion plant burns). Moons (planet_type != 1) have no position bonus.
	 *
	 * @param array<int, array{plus: int|float, minus: int|float}> $temp
	 * @param array<int, int|float> $bonusProduction
	 * @return array{production: array<int, float>, rates: array<int, int>}
	 */
	public static function computePositionBonus(array $temp, array $bonusProduction, int $position, int $planetType = 1): array
	{
		if ($planetType !== 1) {
			return array(
				'production' => array(901 => 0.0, 902 => 0.0, 903 => 0.0, 911 => 0.0),
				'rates' => array(901 => 0, 902 => 0, 903 => 0),
			);
		}

		list($bonusMet, $bonusCry, $bonusDeut) = ResourceUpdate::getPositionBonus($position);

		return array(
			'production' => array(
				901 => ($temp[901]['plus'] + $bonusProduction[901]) * $bonusMet,
				902 => ($temp[902]['plus'] + $bonusProduction[902]) * $bonusCry,
				903 => ($temp[903]['plus'] + $bonusProduction[903]) * $bonusDeut,
				911 => 0.0,
			),
			'rates' => array(
				901 => (int) round($bonusMet * 100),
				902 => (int) round($bonusCry * 100),
				903 => (int) round($bonusDeut * 100),
			),
		);
	}

	/**
	 * Build a compact human-readable label like "Pos. 8 (+40% Métal)".
	 *
	 * @param array<int, int> $rates
	 * @param array<int, string> $techLabels
	 */
	public static function formatPositionBonusDetail(int $position, array $rates, array $techLabels): string
	{
		$parts = array();
		foreach (array(901, 902, 903) as $resId) {
			$pct = (int) ($rates[$resId] ?? 0);
			if ($pct > 0) {
				$name = $techLabels[$resId] ?? (string) $resId;
				$parts[] = '+' . $pct . '% ' . $name;
			}
		}
		if (empty($parts)) {
			return 'Pos. ' . $position;
		}
		return 'Pos. ' . $position . ' (' . implode(', ', $parts) . ')';
	}

	/**
	 * Format a percentage cleanly (+25 %, +25,5 %, 0 %).
	 */
	private static function formatBonusPercent(float $pct): string
	{
		$rounded = round($pct, 1);
		if (abs($rounded) < 0.05) {
			return '0 %';
		}
		$sign = $rounded > 0 ? '+' : '';
		$isInt = abs($rounded - round($rounded)) < 0.05;
		$num = $isInt ? (string) (int) round($rounded) : str_replace('.', ',', number_format($rounded, 1, '.', ''));
		return $sign . $num . ' %';
	}

	/**
	 * Hover tooltips for the Bonus (Officiers/Bonus-MN) row on the Resources page.
	 * Uses data already in memory ($USER['factor'], Gilbert 239, production techs 131-133).
	 *
	 * @param array<string, mixed> $user
	 * @param array<string, mixed> $planet
	 * @param array<int, int|float> $bonusProduction
	 * @param array<int, string> $resource
	 * @param array<int, string> $techLabels
	 * @return array<int, string>
	 */
	public static function computeBonusTooltips(array $user, array $planet, array $bonusProduction, array $resource, array $techLabels): array
	{
		$fmtQty = static function ($n): string {
			return function_exists('pretty_number') ? pretty_number($n) : number_format((float) $n, 0, ',', '.');
		};

		$resFactorPct = (float) ($user['factor']['Resource'] ?? 0) * 100.0;
		$energyFactorPct = (float) ($user['factor']['Energy'] ?? 0) * 100.0;
		$gilbertKey = $resource[239] ?? '';
		$gilbertPct = $gilbertKey !== '' ? (float) ($planet[$gilbertKey] ?? 0) * 100 * ResourceUpdate::GILBERT_BONUS : 0.0;
		$gilbertLabel = (string) ($techLabels[239] ?? 'Gilbert');

		$techMap = array(
			901 => array(131, (string) ($techLabels[901] ?? 'Métal')),
			902 => array(132, (string) ($techLabels[902] ?? 'Cristal')),
			903 => array(133, (string) ($techLabels[903] ?? 'Deutérium')),
		);

		$tooltips = array();
		foreach ($techMap as $resId => $meta) {
			list($techId, $resName) = $meta;
			$techKey = $resource[$techId] ?? '';
			$techPct = $techKey !== '' ? (float) ($user[$techKey] ?? 0) * 100 * ResourceUpdate::RESOURCE_TECH_BONUS : 0.0;
			$totalPct = $resFactorPct + $gilbertPct + $techPct;

			$parts = array();
			if (abs($resFactorPct) >= 0.05) {
				$parts[] = 'Classe et officiers ' . self::formatBonusPercent($resFactorPct);
			}
			if ($gilbertPct > 0) {
				$parts[] = $gilbertLabel . ' ' . self::formatBonusPercent($gilbertPct);
			}
			if ($techPct > 0) {
				$parts[] = 'Tech ' . $resName . ' ' . self::formatBonusPercent($techPct);
			}

			$qty = $fmtQty($bonusProduction[$resId] ?? 0);
			if (count($parts) === 0) {
				$tooltips[$resId] = '0 % — ' . $qty;
			} elseif (count($parts) === 1 && abs($resFactorPct) >= 0.05) {
				$tooltips[$resId] = self::formatBonusPercent($totalPct) . ' (Classe et officiers) — ' . $qty;
			} else {
				$tooltips[$resId] = self::formatBonusPercent($totalPct) . ' (' . implode(', ', $parts) . ') — ' . $qty;
			}
		}

		$energyQty = $fmtQty($bonusProduction[911] ?? 0);
		if (abs($energyFactorPct) < 0.05) {
			$tooltips[911] = '0 % — ' . $energyQty;
		} else {
			$tooltips[911] = self::formatBonusPercent($energyFactorPct) . ' (Classe et officiers) — ' . $energyQty;
		}

		return $tooltips;
	}

	function show()
	{
		global $LNG, $ProdGrid, $resource, $reslist, $USER, $PLANET;

		$config	= Config::get();

		if($USER['urlaubs_modus'] == 1 || $PLANET['planet_type'] != 1)
		{
			$basicIncome[901]	= 0;
			$basicIncome[902]	= 0;
			$basicIncome[903]	= 0;
			$basicIncome[911]	= 0;
		}
		else
		{		
			$basicIncome[901]	= $config->{$resource[901].'_basic_income'};
			$basicIncome[902]	= $config->{$resource[902].'_basic_income'};
			$basicIncome[903]	= $config->{$resource[903].'_basic_income'};
			$basicIncome[911]	= $config->{$resource[911].'_basic_income'};
		}
		
		$temp	= array(
			901	=> array(
				'plus'	=> 0,
				'minus'	=> 0,
			),
			902	=> array(
				'plus'	=> 0,
				'minus'	=> 0,
			),
			903	=> array(
				'plus'	=> 0,
				'minus'	=> 0,
			),
			911	=> array(
				'plus'	=> 0,
				'minus'	=> 0,
			)
		);
		
		$ressIDs		= array_merge(array(), $reslist['resstype'][1], $reslist['resstype'][2]);

		$productionList	= array();

		if($PLANET['energy_used'] != 0) {
			$prodLevel	= min(1, $PLANET['energy'] / abs($PLANET['energy_used']));
		} else {
			$prodLevel	= 0;
		}

		/* Data for eval */
		$BuildEnergy		= $USER[$resource[ResourceUpdate::ENERGY_TECH]];
		$BuildTemp          = $PLANET['temp_max'];

		foreach($reslist['prod'] as $ProdID)
		{
			if(isset($PLANET[$resource[$ProdID]]) && $PLANET[$resource[$ProdID]] == 0)
				continue;

			if(isset($USER[$resource[$ProdID]]) && $USER[$resource[$ProdID]] == 0)
				continue;

			$productionList[$ProdID]	= array(
				'production'	=> array(901 => 0, 902 => 0, 903 => 0, 911 => 0),
				'elementLevel'	=> $PLANET[$resource[$ProdID]],
				'prodLevel'		=> $PLANET[$resource[$ProdID].'_porcent'],
			);

			/* Data for eval */
			$BuildLevel			= $PLANET[$resource[$ProdID]];
			$BuildLevelFactor	= $PLANET[$resource[$ProdID].'_porcent'];

			foreach($ressIDs as $ID) 
			{
				if(!isset($ProdGrid[$ProdID]['production'][$ID]))
					continue;

				$Production	= eval(ResourceUpdate::getProd($ProdGrid[$ProdID]['production'][$ID]));

				if(in_array($ID, $reslist['resstype'][2]))
				{
					$Production	*= $config->energySpeed;
				}
				else
				{
					// As ResourceUpdate: an energy shortage slows what mines make, not what the fusion plant burns.
					$Production	*= ($Production > 0 ? $prodLevel : 1) * $config->resource_multiplier;
				}
				
				$productionList[$ProdID]['production'][$ID]	= $Production;
				
				if($Production > 0) {
					$temp[$ID]['plus']	+= $Production;
				} else {
					$temp[$ID]['minus']	+= $Production;
				}
			}
		}
				
		$storage	= array(
			901 => $PLANET[$resource[901].'_max'],
			902 => $PLANET[$resource[902].'_max'],
			903 => $PLANET[$resource[903].'_max'],
		);
		
		$basicProduction	= array(
			901 => $basicIncome[901] * $config->resource_multiplier,
			902 => $basicIncome[902] * $config->resource_multiplier,
			903	=> $basicIncome[903] * $config->resource_multiplier,
			911	=> $basicIncome[911] * $config->energySpeed,
		);
		
		$totalProduction	= array(
			901 => $PLANET[$resource[901].'_perhour'] + $basicProduction[901],
			902 => $PLANET[$resource[902].'_perhour'] + $basicProduction[902],
			903	=> $PLANET[$resource[903].'_perhour'] + $basicProduction[903],
			911	=> $PLANET[$resource[911]] + $basicProduction[911] + $PLANET[$resource[911].'_used'],
		);
		
		$bonusProduction	= array(
			911	=> $temp[911]['plus'] * $USER['factor']['Energy'],
		);
		foreach (ResourceUpdate::RESOURCE_TECHS as $resId => $techId) {
			$bonusProduction[$resId] = $temp[$resId]['plus'] * ($USER['factor']['Resource'] + ResourceUpdate::GILBERT_BONUS * $PLANET[$resource[239]] + ResourceUpdate::RESOURCE_TECH_BONUS * $USER[$resource[$techId]]);
		}
		ksort($bonusProduction);

		$bonusTooltips		= self::computeBonusTooltips(
			$USER,
			$PLANET,
			$bonusProduction,
			$resource,
			(array) ($LNG['tech'] ?? array())
		);

		$positionBonusData		= self::computePositionBonus(
			$temp,
			$bonusProduction,
			(int) $PLANET['planet'],
			(int) $PLANET['planet_type']
		);
		$positionBonusProduction	= $positionBonusData['production'];
		$positionBonusDetail		= self::formatPositionBonusDetail(
			(int) $PLANET['planet'],
			$positionBonusData['rates'],
			$LNG['tech']
		);
		
		$dailyProduction	= array(
			901 => $totalProduction[901] * 24,
			902 => $totalProduction[902] * 24,
			903	=> $totalProduction[903] * 24,
			911	=> $totalProduction[911],
		);
		
		$weeklyProduction	= array(
			901 => $totalProduction[901] * 168,
			902 => $totalProduction[902] * 168,
			903	=> $totalProduction[903] * 168,
			911	=> $totalProduction[911],
		);
			
		$prodSelector	= array();
		
		foreach(range(ResourceUpdate::FULL_PRODUCTION, 0) as $percent) {
			$prodSelector[$percent]	= ($percent * 100 / ResourceUpdate::FULL_PRODUCTION).'%';
		}
		
		$this->assign(array(
			'header'			=> sprintf($LNG['rs_production_on_planet'], $PLANET['name']),
			'prodSelector'		=> $prodSelector,
			'productionList'	=> $productionList,
			'basicProduction'	=> $basicProduction,
			'totalProduction'	=> $totalProduction,
			'bonusProduction'		=> $bonusProduction,
			'bonusTooltips'			=> $bonusTooltips,
			'positionBonusProduction'	=> $positionBonusProduction,
			'positionBonusDetail'		=> $positionBonusDetail,
			'planetType'			=> (int) $PLANET['planet_type'],
			'dailyProduction'		=> $dailyProduction,
			'weeklyProduction'	=> $weeklyProduction,
			'storage'			=> $storage,
		));
		
		$this->display('page.resources.default.tpl');
	}
}
