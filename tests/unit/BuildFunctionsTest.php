<?php

namespace Risistar\Tests\Unit;

use BuildFunctions;

class BuildFunctionsTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/Universe.class.php';
        require_once self::rootPath() . 'includes/classes/Config.class.php';

        $GLOBALS['resource'] = [
            901 => 'metal',
            902 => 'crystal',
            903 => 'deuterium',
            921 => 'darkmatter',
            231 => 'space_shipyard',
            239 => 'gilbert',
        ];
        $GLOBALS['reslist']['one'] = [231];
    }

    public function testTimeBonusesRespectTheConfiguredFloor(): void
    {
        $this->assertEqualsWithDelta(1.0, BuildFunctions::timeMultiplier(0), 1e-9);
        $floor = BuildFunctions::MIN_TIME_MULTIPLIER;
        $this->assertEqualsWithDelta($floor, BuildFunctions::timeMultiplier($floor - 1), 1e-9);
        $this->assertEqualsWithDelta($floor, BuildFunctions::timeMultiplier(-1.4), 1e-9);
        $this->assertEqualsWithDelta(1.2, BuildFunctions::timeMultiplier(0.2), 1e-9);
    }

    public function testStackedTimeBonusesRespectTheConfiguredFloor(): void
    {
        $savedInstances = (new \ReflectionProperty(\Config::class, 'instances'))->getValue();
        $savedReslist = $GLOBALS['reslist'] ?? null;
        $savedResource = $GLOBALS['resource'];
        try {
            (new \ReflectionProperty(\Config::class, 'instances'))->setValue(null, [1 => new \Config([
                'uni' => 1, 'game_speed' => 2500, 'factor_university' => 8, 'min_build_time' => 1,
            ])]);
            $GLOBALS['reslist'] = ['build' => [1], 'fleet' => [], 'defense' => [401], 'tech' => [106], 'one' => []];
            $GLOBALS['resource'] += [1 => 'metal_mine', 6 => 'university', 14 => 'robot_factory', 15 => 'nano_factory',
                21 => 'hangar', 31 => 'laboratory', 106 => 'spy_tech', 401 => 'misil_launcher'];
            $planet = ['metal_mine' => 0, 'university' => 0, 'robot_factory' => 0, 'nano_factory' => 0, 'hangar' => 0,
                'laboratory' => 0, 'laboratory_inter' => 0];
            $price = [901 => 1000000, 902 => 0];

            foreach (['BuildTime' => 1, 'DefensiveTime' => 401, 'ResearchTime' => 106] as $bonus => $element) {
                $normal = BuildFunctions::getBuildingTime($this->timeUser([]), $planet, $element, $price);
                $stacked = BuildFunctions::getBuildingTime($this->timeUser([$bonus => -1.2]), $planet, $element, $price);
                $this->assertGreaterThan(0, $stacked, $bonus);
                $this->assertEqualsWithDelta($normal * BuildFunctions::MIN_TIME_MULTIPLIER, $stacked, 1, $bonus);
            }
        } finally {
            (new \ReflectionProperty(\Config::class, 'instances'))->setValue(null, $savedInstances);
            $GLOBALS['reslist'] = $savedReslist;
            $GLOBALS['resource'] = $savedResource;
        }
    }

    private function timeUser(array $factors): array
    {
        return [
            'universe' => 1,
            'factor' => $factors + ['BuildTime' => 0, 'ShipTime' => 0, 'DefensiveTime' => 0, 'ResearchTime' => 0],
            'class_ability_engineer' => 0,
            'class_ability_negociator' => 0,
            'class_ability_researcher' => 0,
        ];
    }

    public function testGetRestPriceCalculatesMissingResources()
    {
        $dummyUser = ['darkmatter' => 0];
        $dummyPlanet = [
            'metal' => 500,
            'crystal' => 200,
            'deuterium' => 0,
        ];
        $elementPrice = [
            901 => 1000,
            902 => 100,
            903 => 50,
        ];

        $restPrice = BuildFunctions::getRestPrice($dummyUser, $dummyPlanet, 1, $elementPrice);

        $this->assertEquals(500, $restPrice[901]);
        $this->assertEquals(0, $restPrice[902]);
        $this->assertEquals(50, $restPrice[903]);
    }

    public function testBuildQueueKeepsTheTargetLevel(): void
    {
        $this->assertSame(11, BuildFunctions::displayedBuildingQueueLevel(11, 'build'));
        $this->assertSame(11, BuildFunctions::buildingLevelAfterQueueEntry(11, 'build'));
        // A demolition shows the level being demolished and leaves one level less.
        $this->assertSame(10, BuildFunctions::displayedBuildingQueueLevel(11, 'destroy'));
        $this->assertSame(9, BuildFunctions::buildingLevelAfterQueueEntry(11, 'destroy'));
    }

    public function testUniqueUnitOnThePlanetGetsNoOrder(): void
    {
        $this->assertSame(0, $this->maxElements($this->planet(['space_shipyard' => 1]), 231));
    }

    private function planet(array $fields): array
    {
        return $fields + ['metal' => 1000000, 'gilbert' => 0, 'space_shipyard' => 0, 'b_hangar' => 0, 'b_hangar_id' => ''];
    }

    private function maxElements(array $planet, int $element): int
    {
        return (int) BuildFunctions::getMaxConstructibleElements(['darkmatter' => 0], $planet, $element, [901 => 1]);
    }
}
