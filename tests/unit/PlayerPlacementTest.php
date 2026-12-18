<?php

namespace Risistar\Tests\Unit;

use Config;
use PlayerPlacement;

class PlayerPlacementTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath() . 'includes/classes/Config.class.php';
        require_once self::rootPath() . 'includes/classes/PlayerPlacement.class.php';
    }

    private static function rules(int $systems, int $positions = 15, int $galaxies = 1, array $options = []): array
    {
        return PlayerPlacement::rules(new Config($options + [
            'max_system' => $systems, 'max_planets' => $positions, 'max_galaxy' => $galaxies,
            // The install defaults.
            'spawn_center' => 150, 'spawn_width' => 50, 'spawn_grow' => 10, 'spawn_fill' => 30, 'spawn_reserved' => 5,
            'spawn_neighbours' => 1, 'spawn_one_per_system' => 1,
        ]));
    }

    public function testUniformDrawCanPickANeighbour()
    {
        $rules = self::rules(300, options: ['spawn_neighbours' => 0]);
        $random = function ($min, $max) {
            $this->assertSame([1, 89], [$min, $max]);
            return $max;
        };
        $this->assertSame([1, 199, 6], PlayerPlacement::draw(self::humans(200, 200), $rules, [], $random));
    }

    public function testSharedSystemsStillRequireAFreeHomePosition()
    {
        $rules = self::rules(300, options: ['spawn_one_per_system' => 0]);
        $rows = self::humans(199, 200);
        $rows[1]['planet'] = 6;
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($rows, $rules, [], 'max'));
    }

    public function testConfiguredZoneBounds()
    {
        $rules = self::rules(300, options: ['spawn_center' => 80, 'spawn_width' => 12, 'spawn_grow' => 4]);
        $this->assertSame([68, 92], PlayerPlacement::bounds($rules, 0));
        $this->assertSame([64, 96], PlayerPlacement::bounds($rules, 1));
    }

    public function testZeroReserveLeavesEverySystemAvailable()
    {
        $this->assertSame([], PlayerPlacement::reservedSystems(self::rules(300, options: ['spawn_reserved' => 0])));
    }

    public function testConfiguredFillTriggersGrowthAtTheThreshold()
    {
        $rules = self::rules(300, options: ['spawn_fill' => 10]);
        $this->assertSame([1, 200, 6], PlayerPlacement::draw(self::humans(100, 107), $rules, [], 'max'));
        $this->assertSame([1, 210, 6], PlayerPlacement::draw(self::humans(100, 108), $rules, [], 'max'));
    }

    public function testFullFixedZoneMovesToNextGalaxy()
    {
        $rules = self::rules(9, galaxies: 2, options: ['spawn_width' => 0, 'spawn_grow' => 0]);
        $this->assertSame([2, 5, 6], PlayerPlacement::draw(self::humans(5, 5), $rules, [], 'max'));
    }

    private static function humans(int $from, int $to, int $galaxy = 1): array
    {
        $rows = [];
        for ($s = $from; $s <= $to; $s++) {
            $rows[] = ['galaxy' => $galaxy, 'system' => $s, 'planet' => 1, 'id_owner' => 1];
        }
        return $rows;
    }

    public function testHomesTakePositionSixInTheZoneAroundSystem150()
    {
        $this->assertSame([1, 200, 6], PlayerPlacement::draw([], self::rules(300), [], 'max'));
        $this->assertSame([1, 100, 6], PlayerPlacement::draw([], self::rules(300, 16), [], 'min'));
        $this->assertSame([1, 200, 3], PlayerPlacement::draw([], self::rules(300, 3), [], 'max'));
    }

    public function testSystems145To155OfGalaxyOneTakeNoNewHome()
    {
        $this->assertSame([1 => [145, 155]], PlayerPlacement::reservedSystems(self::rules(300)));
        // 100-144 and 156-200: 90 free systems, none near a player.
        $random = function ($min, $max) {
            $this->assertSame(1, $min);
            $this->assertSame(90 * 1000, $max);
            return 45 * 1000;
        };
        $this->assertSame([1, 144, 6], PlayerPlacement::draw([], self::rules(300), [], $random));
        $after = fn ($min, $max) => 45 * 1000 + 1;
        $this->assertSame([1, 156, 6], PlayerPlacement::draw([], self::rules(300), [], $after));
    }

    public function testSmallGalaxiesKeepNoReserve()
    {
        $this->assertSame([], PlayerPlacement::reservedSystems(self::rules(99)));
        $this->assertSame([1, 2, 6], PlayerPlacement::draw([], self::rules(3), [], fn ($min, $max) => 1001));
    }

    public function testZoneGrowsTenSystemsEachSideOnceThirtyPercentAreSettled()
    {
        // 26 of the 90 open systems are settled: the zone keeps 100-200.
        $this->assertSame([1, 200, 6], PlayerPlacement::draw(self::humans(100, 125), self::rules(300), [], 'max'));
        // 27 of 90 reach 30 %: the zone grows to 90-210.
        $expansions = [];
        $this->assertSame([1, 210, 6], PlayerPlacement::draw(self::humans(100, 126), self::rules(300), [], 'max', $expansions));
        $this->assertSame([1 => 1], $expansions);
        $this->assertSame([1, 90, 6], PlayerPlacement::draw(self::humans(100, 126), self::rules(300, 16), [], 'min'));
    }

    public function testNewPlayersAvoidNeighbours()
    {
        $rows = [['galaxy' => 1, 'system' => 200, 'planet' => 3, 'id_owner' => 1]];
        // 199 is next to the player (10), 198 two systems away (100), the 87 others are free of neighbours (1000).
        $random = function ($min, $max) {
            $this->assertSame(10 + 100 + 87 * 1000, $max);
            return $max;
        };
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($rows, self::rules(300), [], $random));
        $this->assertSame([1, 198, 6], PlayerPlacement::draw($rows, self::rules(300), [], fn ($min, $max) => $max - 10));
    }

    public function testAnotherPlayersPlanetClosesTheSystem()
    {
        $rows = [['galaxy' => 1, 'system' => 200, 'planet' => 3, 'id_owner' => 1]];
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($rows, self::rules(300), [], 'max'));
    }

    public function testAbandonedPlanetOnlyHoldsItsOwnPosition()
    {
        $rows = [['galaxy' => 1, 'system' => 200, 'planet' => 3, 'id_owner' => 1, 'destruyed' => 1]];
        $this->assertSame([1, 200, 6], PlayerPlacement::draw($rows, self::rules(300), [], 'max'));
        $rows[] = ['galaxy' => 1, 'system' => 200, 'planet' => 6, 'id_owner' => 1, 'destruyed' => 1];
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($rows, self::rules(300), [], 'max'));
    }

    public function testZoneGrowsWhenNoSystemHasItsHomePositionFree()
    {
        $rows = [];
        for ($s = 100; $s <= 200; $s++) {
            $rows[] = ['galaxy' => 1, 'system' => $s, 'planet' => 6, 'id_owner' => 1, 'destruyed' => 1];
        }
        $expansions = [];
        $this->assertSame([1, 210, 6], PlayerPlacement::draw($rows, self::rules(300), [], 'max', $expansions));
        $this->assertSame([1 => 1], $expansions);
    }

    public function testBoundsMoveGrowthPastOneEdgeToTheOther()
    {
        foreach ([0 => [100, 200], 1 => [90, 210], 5 => [50, 250], 9 => [10, 290], 10 => [1, 300]] as $count => $expected) {
            $this->assertSame($expected, PlayerPlacement::bounds(self::rules(300), $count));
        }
        $this->assertSame([25, 125], PlayerPlacement::bounds(self::rules(150), 0));
        $this->assertSame([1, 50], PlayerPlacement::bounds(self::rules(50), 0));
        $this->assertSame([100, 200], PlayerPlacement::bounds(self::rules(400), 0));
    }

    public function testCorsairSystemsAreLeftOutOfTheOccupancyCount()
    {
        $planets = self::humans(100, 125);
        $planets[] = ['galaxy' => 1, 'system' => 126, 'planet' => 1, 'id_owner' => 2, 'is_corsair' => 1];
        $planets[] = ['galaxy' => 1, 'system' => 200, 'planet' => 3, 'id_owner' => 2, 'is_corsair' => 1];
        // 26 of 88 eligible systems stay under the threshold.
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($planets, self::rules(300), [], 'max'));
        // 27 of 88 reach it.
        $planets[] = ['galaxy' => 1, 'system' => 127, 'planet' => 1, 'id_owner' => 1];
        $this->assertSame([1, 210, 6], PlayerPlacement::draw($planets, self::rules(300), [], 'max'));
    }

    public function testCorsairClassSystemsAreLeftOutLikeNpcSystems()
    {
        $planets = self::humans(100, 125);
        $planets[] = ['galaxy' => 1, 'system' => 126, 'planet' => 1, 'id_owner' => 2, 'class_corsair' => 1];
        $planets[] = ['galaxy' => 1, 'system' => 200, 'planet' => 3, 'id_owner' => 3, 'class_corsair' => 1];
        $this->assertSame([1, 199, 6], PlayerPlacement::draw($planets, self::rules(300), [], 'max'));
        $planets[] = ['galaxy' => 1, 'system' => 127, 'planet' => 1, 'id_owner' => 1];
        $this->assertSame([1, 210, 6], PlayerPlacement::draw($planets, self::rules(300), [], 'max'));
    }

    public function testReservedHomePositionsAndCorsairSystemsAreSkippedBeforeGalaxyFallback()
    {
        $rows = [['galaxy' => 1, 'system' => 2, 'planet' => 2, 'id_owner' => 91, 'is_corsair' => 1]];
        $rows[] = ['galaxy' => 1, 'system' => 3, 'planet' => 2, 'id_owner' => 91, 'is_corsair' => 1];
        $draw = fn ($reserved) => PlayerPlacement::draw($rows, self::rules(3, 2, 2),
            [1 => [1 => $reserved]], 'min');
        $this->assertSame([1, 1, 2], $draw([1]));
        $this->assertSame([2, 1, 2], $draw([2]));
    }

    public function testTheReserveOnlyAppliesToGalaxyOne()
    {
        // Galaxy 1 is full: galaxy 2 opens with 145-155 drawable.
        $rows = [];
        for ($s = 1; $s <= 300; $s++) {
            $rows[] = ['galaxy' => 1, 'system' => $s, 'planet' => 6, 'id_owner' => 1, 'destruyed' => 1];
        }
        $this->assertSame([2, 150, 6], PlayerPlacement::draw($rows, self::rules(300, 15, 2), [], fn ($min, $max) => 50 * 1000 + 1));
    }
}
