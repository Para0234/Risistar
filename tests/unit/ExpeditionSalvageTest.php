<?php

namespace Risistar\Tests\Unit;

use ExpeditionRules;

require_once __DIR__.'/../../includes/classes/ExpeditionRules.class.php';

/**
 * Salvage after an expedition fight: a share of the battle debris (a quarter here, its draw at the middle of its
 * range), limited only by the survivors' free cargo. Cargo carried by destroyed ships is lost first.
 */
class ExpeditionSalvageTest extends UnitTestCase
{
    private $prices = [
        202 => ['capacity' => 5000, 'cost' => [901 => 2000, 902 => 2000, 903 => 0]],
        204 => ['capacity' => 50, 'cost' => [901 => 3000, 902 => 1000, 903 => 0]],
        229 => ['capacity' => 0, 'cost' => [901 => 0, 902 => 1000, 903 => 500]],
        275 => ['capacity' => 20000, 'cost' => [901 => 4000000, 902 => 1500000, 903 => 1000000]],
    ];

    private $classes = [202 => 1, 204 => 1, 229 => 1000, 275 => 1001];

    /** What the survivors bring back from $debris while carrying $cargo. */
    private function afterFight(array $survivors, array $debris, array $cargo = [901 => 0, 902 => 0, 903 => 0], $storageFactor = 0): array
    {
        $capacity = ExpeditionRules::cargoCapacity($survivors, $this->prices, $this->classes, $storageFactor);
        $cargo = ExpeditionRules::fitCargo($cargo, $capacity);
        $salvage = ExpeditionRules::salvage($capacity - array_sum($cargo), $debris, ['debris_share_pct' => 25],
            static function (int $min, int $max): int { return intdiv($min + $max, 2); });
        return [$cargo, $salvage];
    }

    public function testFreeCargoLimitsTheLoadInDebrisProportions(): void
    {
        // 5,500 hold minus 500 already carried takes half of the 7,500 / 2,500 offer.
        [, $salvage] = $this->afterFight([202 => 1, 204 => 10], [901 => 30000, 902 => 10000], [901 => 500, 902 => 0, 903 => 0]);
        self::assertEquals([901 => 3750, 902 => 1250, 903 => 0], $salvage);

        // The whole offer fits when the hold is large enough.
        self::assertEquals([901 => 250, 902 => 100, 903 => 0], $this->afterFight([202 => 9], [901 => 1001, 902 => 400])[1]);
    }

    public function testCargoBonusRaisesTheFreeCargo(): void
    {
        // A full 5,500 hold has no room left, but +100 % cargo frees another 5,500.
        $full = [901 => 5500, 902 => 0, 903 => 0];
        $debris = [901 => 30000, 902 => 10000];
        self::assertEquals([901 => 0, 902 => 0, 903 => 0], $this->afterFight([202 => 1, 204 => 10], $debris, $full)[1]);
        self::assertEquals([901 => 4125, 902 => 1375, 903 => 0], $this->afterFight([202 => 1, 204 => 10], $debris, $full, 1)[1]);
    }

    public function testCargoOfDestroyedShipsIsLostBeforeSalvage(): void
    {
        // 10 Petits Transporteurs left 40,000 on board; one survivor keeps 5,000, in proportion, and has no room left.
        [$cargo, $salvage] = $this->afterFight([202 => 1], [901 => 10000, 902 => 0], [901 => 20000, 902 => 12000, 903 => 8000]);
        self::assertEquals([901 => 2500, 902 => 1500, 903 => 1000], $cargo);
        self::assertEquals([901 => 0, 902 => 0, 903 => 0], $salvage);
    }

    public function testNoSurvivingHoldCannotLoadDebris(): void
    {
        [$cargo, $salvage] = $this->afterFight([], [901 => 100000, 902 => 100000], [901 => 100, 902 => 0, 903 => 0]);
        self::assertEquals([901 => 0, 902 => 0, 903 => 0], $cargo);
        self::assertEquals([901 => 0, 902 => 0, 903 => 0], $salvage);
    }

    public function testCriticalRetreatPreservesTheWipeGuaranteeWithoutDuplicatingCargos(): void
    {
        $vars = SqlDataReplay::installState(file_get_contents(self::rootPath() . 'install/install.sql'))['vars'];
        $prices = [];
        foreach ([202, 203, 204] as $id) {
            $prices[$id] = ['capacity' => $vars[$id]['capacity'], 'cost' => [
                901 => $vars[$id]['cost901'], 902 => $vars[$id]['cost902'], 903 => $vars[$id]['cost903'],
            ]];
        }
        foreach ([[202 => 200], [203 => 200], [202 => 200, 203 => 200, 204 => 100]] as $engaged) {
            $limit = ExpeditionRules::fleetPoints($engaged, $prices) * ExpeditionRules::ESCAPE_SHARE;
            $wipe = ExpeditionRules::escapeFleet($engaged, [], $prices);
            self::assertNotEmpty($wipe);
            self::assertLessThanOrEqual($limit, ExpeditionRules::fleetPoints($wipe, $prices));
            self::assertNull(ExpeditionRules::escapeFleet($engaged, $engaged, $prices));
            $survivors = array_fill_keys(array_keys($engaged), 1);
            $retreat = ExpeditionRules::escapeFleet($engaged, $survivors, $prices);
            self::assertSame($wipe, array_intersect_key($retreat, [202 => true, 203 => true]));
            self::assertGreaterThanOrEqual(ExpeditionRules::cargoCapacity($wipe, $prices, []),
                ExpeditionRules::cargoCapacity($retreat, $prices, []));
            foreach ($retreat as $id => $count) {
                self::assertLessThanOrEqual($engaged[$id], $count);
            }
        }
        self::assertSame(1, $retreat[204]);
        self::assertSame([], ExpeditionRules::escapeFleet([204 => 200], [], $prices));
    }

    public function testEscapingCargosUseTheConfiguredShareWithoutARandomIncrease(): void
    {
        $debris = [901 => 10001, 902 => 5023];
        $share = \ExpeditionConfig::defaults()['debris_share_pct'] / 100;
        $never = static function () { self::fail('No random draw during evacuation'); };
        $load = ExpeditionRules::salvage(array_sum($debris), $debris, null, $never, true);
        foreach ($debris as $id => $amount) {
            self::assertEquals(floor($share * $amount), $load[$id]);
        }
        self::assertLessThanOrEqual(100, array_sum(ExpeditionRules::salvage(100, $debris, null, $never, true)));
    }
}
