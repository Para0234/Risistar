<?php

namespace Risistar\Tests\Unit;

use ClassAbilities;
use ExpeditionRules;
use FleetFunctions;
use MissionCaseSpy;

/**
 * Class ability effects coded outside the vars bonus columns (ClassAbilities) and the places that use them.
 */
class ClassAbilitiesTest extends UnitTestCase
{
    /** @var array<string, mixed> */
    private array $savedGlobals = array();

    public static function setUpBeforeClass(): void
    {
        if (!defined('MIN_FLEET_TIME')) {
            define('MIN_FLEET_TIME', 5);
        }
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/ClassAbilities.class.php';
        require_once self::rootPath() . 'includes/classes/ArrayUtil.class.php';
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.FleetFunctions.php';
        require_once self::rootPath() . 'includes/classes/ExpeditionRules.class.php';
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseSpy.class.php';
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
    }

    protected function setUp(): void
    {
        foreach (array('resource', 'pricelist', 'reslist', 'USER') as $name) {
            $this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
        }
        $GLOBALS['pricelist'] = array();
        $GLOBALS['reslist'] = array('bonus' => array(), 'dmfunc' => array());
        $GLOBALS['resource'] = ClassAbilities::COLUMNS + array(33 => 'terraformer', 41 => 'mondbasis', 124 => 'expedition_tech');
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGlobals as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    private static function with(int $ability, int $level, array $user = array()): array
    {
        return $user + array(ClassAbilities::COLUMNS[$ability] => $level);
    }

    public function testLevelsStayWithinTheAbilityLevels(): void
    {
        $this->assertSame(0, ClassAbilities::level(array(), ClassAbilities::ARCHITECT));
        $this->assertSame(3, ClassAbilities::level(self::with(ClassAbilities::ARCHITECT, 3), ClassAbilities::ARCHITECT));
        $this->assertSame(ClassAbilities::MAX_LEVEL, ClassAbilities::level(self::with(ClassAbilities::ARCHITECT, 99), ClassAbilities::ARCHITECT));
        $this->assertSame(0, ClassAbilities::level(self::with(ClassAbilities::ARCHITECT, -1), ClassAbilities::ARCHITECT));
        $this->assertTrue(ClassAbilities::isAbility(658));
        $this->assertTrue(ClassAbilities::isAbility(666));
        $this->assertFalse(ClassAbilities::isAbility(667), 'the Corsair class is not an ability');
        $this->assertFalse(ClassAbilities::isAbility(656));
    }

    public function testStepsGrowOnlyAtTheirLevels(): void
    {
        $previous = 0;
        for ($level = 0; $level <= ClassAbilities::MAX_LEVEL; $level++) {
            $steps = ClassAbilities::steps($level);
            $this->assertSame(in_array($level, ClassAbilities::STEP_LEVELS, true) ? $previous + 1 : $previous, $steps, "level $level");
            $previous = $steps;
        }
        $this->assertSame(count(ClassAbilities::STEP_LEVELS), ClassAbilities::steps(ClassAbilities::MAX_LEVEL));

        $factor = ClassAbilities::addStepBonuses(array('Planets' => 1, 'Expedition' => 0),
            self::with(ClassAbilities::ARCHITECT, ClassAbilities::MAX_LEVEL, self::with(ClassAbilities::EXPLORER, 3)));
        $this->assertSame(1 + ClassAbilities::steps(ClassAbilities::MAX_LEVEL), $factor['Planets']);
        $this->assertSame(ClassAbilities::steps(3), $factor['Expedition']);
    }

    public function testExpeditionSlotsAddTheExplorateurSteps(): void
    {
        $tech = array('expedition_tech' => 9);
        $base = FleetFunctions::getExpeditionLimit($tech);
        $this->assertSame((float) floor(sqrt(9)), (float) $base);
        for ($level = 0; $level <= ClassAbilities::MAX_LEVEL; $level++) {
            $user = self::with(ClassAbilities::EXPLORER, $level, $tech);
            $this->assertEquals($base + ClassAbilities::steps($level), FleetFunctions::getExpeditionLimit($user), "level $level");
            // The page factor is used when the player row carries it.
            $user['factor'] = ClassAbilities::addStepBonuses(array('Expedition' => 0), $user);
            $this->assertEquals($base + ClassAbilities::steps($level), FleetFunctions::getExpeditionLimit($user), "level $level");
        }
        // No Astrophysics, no expedition, whatever the Explorateur.
        $this->assertEquals(0, FleetFunctions::getExpeditionLimit(self::with(ClassAbilities::EXPLORER, ClassAbilities::MAX_LEVEL, array('expedition_tech' => 0))));
    }

    public function testRavitailleurBurnsLessDeuterium(): void
    {
        $GLOBALS['pricelist'] = array(203 => array('capacity' => 25000, 'speed' => 7500, 'consumption' => 50, 'tech' => 1));
        $player = array('combustion_tech' => 6, 'impulse_motor_tech' => 0, 'hyperspace_motor_tech' => 0, 'factor' => array('FlyTime' => 0));
        $fuel = function (int $level) use ($player) {
            return FleetFunctions::GetFleetConsumption(array(203 => 40), 3600, 20000, self::with(ClassAbilities::SUPPLIER, $level, $player), 1);
        };
        $none = $fuel(0);
        $this->assertGreaterThan(0, $none);
        for ($level = 1; $level <= ClassAbilities::MAX_LEVEL; $level++) {
            $percent = 100 - ClassAbilities::SUPPLIER_FUEL_PERCENT * $level;
            $this->assertSame($percent, ClassAbilities::fuelPercent(self::with(ClassAbilities::SUPPLIER, $level)));
            $this->assertEquals(ceil($none * $percent / 100), $fuel($level), "level $level");
            $this->assertLessThan($fuel($level - 1), $fuel($level));
        }

    }

    public function testMarchandLowersTheMerchantFeeAndDarkMatterCost(): void
    {
        $fee = 20;
        $cost = 100;
        $this->assertSame($fee, ClassAbilities::traderFee($fee, array()), 'unchanged without the ability');
        $this->assertSame($cost, ClassAbilities::traderDarkMatterCost($cost, array()));
        $previousFee = $fee;
        $previousCost = $cost;
        for ($level = 1; $level <= ClassAbilities::MAX_LEVEL; $level++) {
            $user = self::with(ClassAbilities::TRADER, $level);
            $percent = 100 - ClassAbilities::TRADER_DISCOUNT_PERCENT * $level;
            $this->assertEqualsWithDelta($fee * $percent / 100, ClassAbilities::traderFee($fee, $user), 1e-9, "level $level");
            $this->assertSame((int) ceil($cost * $percent / 100), ClassAbilities::traderDarkMatterCost($cost, $user), "level $level");
            $this->assertLessThan($previousFee, ClassAbilities::traderFee($fee, $user));
            $this->assertLessThan($previousCost, ClassAbilities::traderDarkMatterCost($cost, $user));
            $previousFee = ClassAbilities::traderFee($fee, $user);
            $previousCost = ClassAbilities::traderDarkMatterCost($cost, $user);
        }
    }

    public function testArchitecteFieldsOnPlanetsAndScientifiqueFouFieldsOnMoons(): void
    {
        $planet = array('planet_type' => 1, 'field_max' => 163, 'terraformer' => 0, 'mondbasis' => 0);
        $moon = array('planet_type' => 3, 'field_max' => 1, 'terraformer' => 0, 'mondbasis' => 4);

        $GLOBALS['USER'] = array();
        $planetBase = CalculateMaxPlanetFields($planet);
        $moonBase = CalculateMaxPlanetFields($moon);
        $this->assertSame(163, $planetBase);
        $this->assertSame(1 + 4 * FIELDS_BY_MOONBASIS_LEVEL, $moonBase);

        for ($level = 1; $level <= ClassAbilities::MAX_LEVEL; $level++) {
            $GLOBALS['USER'] = self::with(ClassAbilities::ARCHITECT, $level);
            $this->assertSame($planetBase + ClassAbilities::ARCHITECT_FIELDS * $level, CalculateMaxPlanetFields($planet), "Architecte $level");
            $this->assertSame($moonBase, CalculateMaxPlanetFields($moon), 'the Architecte adds nothing to moons');

            $GLOBALS['USER'] = self::with(ClassAbilities::MAD_SCIENTIST, $level);
            $this->assertSame($moonBase + ClassAbilities::MOON_BASE_FIELDS * $level * $moon['mondbasis'], CalculateMaxPlanetFields($moon), "Savant Fou $level");
            $this->assertSame($planetBase, CalculateMaxPlanetFields($planet), 'planets have no moon base');
        }
    }

    public function testSavantFouAppliesMoonBuildingExclusions(): void
    {
        $reslist = array(
            'build' => array(1, 2, 3, 4, 6, 12, 14, 15, 21, 22, 31, 33, 41, 42, 43, 135),
            'allow' => array(1 => array(1, 2, 3, 4, 6, 12, 14, 15, 21, 22, 31, 33, 135), 3 => array(14, 21, 22, 41, 42, 43)),
        );
        $this->assertSame($reslist['allow'][3], ClassAbilities::allowedBuildings(array(), $reslist, 3));

        $user = self::with(ClassAbilities::MAD_SCIENTIST, 1);
        $moon = ClassAbilities::allowedBuildings($user, $reslist, 3);
        $extras = array_diff($reslist['allow'][1], ClassAbilities::NOT_ON_MOONS);
        $this->assertEqualsCanonicalizing(array_unique(array_merge($reslist['allow'][3], $extras)), $moon);
        $sorted = $moon;
        sort($sorted);
        $this->assertSame($sorted, $moon);

        // Planets keep their own list.
        $this->assertSame($reslist['allow'][1], ClassAbilities::allowedBuildings($user, $reslist, 1));
    }

    public function testSpyLevelsAddToTheEspionageTechnology(): void
    {
        $this->assertSame(1, MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 0), array()));
        $this->assertSame(8, MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 8), array('SpyPower' => 0)));
        $this->assertSame(13, MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 8), array('SpyPower' => 5.0)));

        // A target hiding behind five more levels at equal technology: a full wave sees only its fleet; one more
        // technology level and the wave sees nothing.
        $sender = MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 8), array('SpyPower' => 0));
        $target = MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 8), array('SpyPower' => 5));
        $this->assertSame(array('fleet' => true, 'defense' => false, 'build' => false, 'tech' => false),
            MissionCaseSpy::getSpyVisibility(MissionCaseSpy::MAX_PROBES, $sender, $target));
        $target = MissionCaseSpy::effectiveSpyLevel(array('spy_tech' => 9), array('SpyPower' => 5));
        $this->assertSame(array('fleet' => false, 'defense' => false, 'build' => false, 'tech' => false),
            MissionCaseSpy::getSpyVisibility(MissionCaseSpy::MAX_PROBES, $sender, $target));
    }

    public function testExplorateurFindsMoreShips(): void
    {
        $this->assertSame(1.0, (float) ExpeditionRules::shipFindMultiplier(0));
        $this->assertSame(1.0, (float) ExpeditionRules::shipFindMultiplier(-0.2), 'never fewer ships');
        $this->assertEqualsWithDelta(1.05, ExpeditionRules::shipFindMultiplier(0.05), 1e-12);
    }
}
