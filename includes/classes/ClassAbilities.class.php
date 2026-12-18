<?php

/**
 * Class abilities (658 to 666): three groups of three, one ability per group (vars_lock), 5 levels each,
 * paid 100, 200, 300, 400 then 500 dark matter.
 *
 *   Fleet:   Fracasseur 658, Ravitailleur 659, Fantôme 660
 *   Support: Électricien 661, Explorateur 662, Marchand 663
 *   Empire:  Couronne de Patates 664, Architecte 665, Scientifique Fou 666
 *
 * The users columns keep their S19 names (class_ability_engineer is the Ravitailleur, and so on).
 * Effects that grow by the same amount each level are vars bonus columns, summed by getFactors(). This
 * class holds the other effects: the steps (+1 at levels 3 and 5), fuel, Merchant, fields, moon buildings.
 */
class ClassAbilities
{
	const SUPPLIER		= 659;
	const GHOST			= 660;
	const ELECTRICIAN	= 661;
	const EXPLORER		= 662;
	const TRADER		= 663;
	const ARCHITECT		= 665;
	const MAD_SCIENTIST	= 666;

	const FIRST_ID	= 658;
	const LAST_ID	= 666;
	const MAX_LEVEL	= 5;

	/** users columns, used when the vars cache ($resource) is not loaded. */
	const COLUMNS = array(
		658 => 'class_ability_bruiser',
		659 => 'class_ability_engineer',
		660 => 'class_ability_lucky',
		661 => 'class_ability_electrician',
		662 => 'class_ability_researcher',
		663 => 'class_ability_experimentor',
		664 => 'class_ability_potato_crown',
		665 => 'class_ability_negociator',
		666 => 'class_ability_lunar',
	);

	/** Levels at which a step bonus gains one: Architecte planets, Explorateur expedition slots. */
	const STEP_LEVELS = array(3, 5);

	/** Ravitailleur: deuterium burnt by flights, % less per level. */
	const SUPPLIER_FUEL_PERCENT = 10;

	/** Marchand: Merchant fee and dark matter cost, % less per level. */
	const TRADER_DISCOUNT_PERCENT = 15;

	/** Architecte: fields per planet (not moons) and per level. */
	const ARCHITECT_FIELDS = 15;

	/** Savant Fou: fields per Base Lunaire level and per ability level. */
	const MOON_BASE_FIELDS = 2;

	/** Planet buildings Savant Fou never opens on moons: Terraformeur, Boîte aux Lettres (home only). */
	const NOT_ON_MOONS = array(33, 135);

	public static function isAbility($elementId): bool
	{
		return (int) $elementId >= self::FIRST_ID && (int) $elementId <= self::LAST_ID;
	}

	/** Level of an ability, between 0 and MAX_LEVEL. */
	public static function level($USER, int $elementId): int
	{
		$column = $GLOBALS['resource'][$elementId] ?? (self::COLUMNS[$elementId] ?? '');
		if ($column === '' || !is_array($USER)) {
			return 0;
		}

		return max(0, min(self::MAX_LEVEL, (int) ($USER[$column] ?? 0)));
	}

	/** Steps reached at $level: 1 from level 3, 2 at level 5. */
	public static function steps(int $level): int
	{
		$steps = 0;
		foreach (self::STEP_LEVELS as $stepLevel) {
			if ($level >= $stepLevel) {
				$steps++;
			}
		}

		return $steps;
	}

	/**
	 * Adds the step bonuses to a getFactors() result: Architecte planets (Planets) and Explorateur
	 * expedition slots (Expedition). Both grow at levels 3 and 5 only, which the linear vars columns cannot say.
	 */
	public static function addStepBonuses(array $factor, $USER): array
	{
		$factor['Planets']		= ($factor['Planets'] ?? 0) + self::steps(self::level($USER, self::ARCHITECT));
		$factor['Expedition']	= ($factor['Expedition'] ?? 0) + self::steps(self::level($USER, self::EXPLORER));

		return $factor;
	}

	/** Share of the deuterium a flight burns, in %: 100 without Ravitailleur, 50 at level 5. */
	public static function fuelPercent($USER): int
	{
		return 100 - self::SUPPLIER_FUEL_PERCENT * self::level($USER, self::SUPPLIER);
	}


	/** Marchand discount on the Merchant, in %: 15 per level, 75 at level 5. */
	public static function traderDiscountPercent($USER): int
	{
		return self::TRADER_DISCOUNT_PERCENT * self::level($USER, self::TRADER);
	}

	/** Merchant fee (%) once the Marchand discount is taken off: 20 % becomes 5 % at level 5. */
	public static function traderFee($baseFee, $USER)
	{
		$discount = self::traderDiscountPercent($USER);

		return $discount === 0 ? $baseFee : $baseFee * (100 - $discount) / 100;
	}

	/** Dark matter paid per Merchant trade once the Marchand discount is taken off, rounded up: 100 becomes 25. */
	public static function traderDarkMatterCost($baseCost, $USER): int
	{
		return (int) ceil($baseCost * (100 - self::traderDiscountPercent($USER)) / 100);
	}

	/**
	 * Fields the abilities add to a planet or moon: Architecte +15 per level on planets, Savant Fou
	 * +2 per level for each Base Lunaire level (planets have none).
	 */
	public static function extraFields($USER, array $planet, int $moonBaseLevel): int
	{
		$fields = self::MOON_BASE_FIELDS * self::level($USER, self::MAD_SCIENTIST) * $moonBaseLevel;
		if ((int) ($planet['planet_type'] ?? 1) === 1) {
			$fields += self::ARCHITECT_FIELDS * self::level($USER, self::ARCHITECT);
		}

		return $fields;
	}

	/**
	 * Buildings the player may build on a planet type: the usual list, plus every planet building
	 * except Terraformeur and Boîte aux Lettres on moons from Savant Fou level 1.
	 *
	 * @return list<int>
	 */
	public static function allowedBuildings($USER, array $reslist, int $planetType): array
	{
		$allowed = $reslist['allow'][$planetType] ?? array();
		if ($planetType === 3 && self::level($USER, self::MAD_SCIENTIST) >= 1) {
			foreach ($reslist['allow'][1] ?? array() as $elementId) {
				if (!in_array((int) $elementId, self::NOT_ON_MOONS, true) && !in_array($elementId, $allowed)) {
					$allowed[] = $elementId;
				}
			}
			// Same order as on planets: mines first.
			sort($allowed, SORT_NUMERIC);
		}

		return $allowed;
	}
}
