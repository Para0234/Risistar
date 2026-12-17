<?php

namespace Risistar\Tests\Unit;

use Lairs;

class LairPlacementTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/Lairs.class.php';
    }

    private static function systems(array $plan): array
    {
        return array_map(fn ($lair) => $lair[1] . ':' . $lair[2], $plan);
    }

    public function testLairsNeverShareASystemOrUseOnchbotSystems(): void
    {
        $planets = [];
        foreach (range(1, 40) as $system) {
            $planets[] = ['galaxy' => 1, 'system' => $system, 'planet' => 4, 'class_corsair' => 1];
        }
        $planets[] = ['galaxy' => 1, 'system' => 41, 'planet' => 9, 'lair_tier' => 2];
        $planets[] = ['galaxy' => 1, 'system' => 42, 'planet' => 3];
        $plan = Lairs::plan($planets, [1 => 20, 2 => 20], 1, 60, 15);

        // Sixty systems minus forty Onchbot systems and one lair leave nineteen.
        $this->assertCount(19, $plan);
        $systems = self::systems($plan);
        $this->assertSame($systems, array_unique($systems));
        foreach ($plan as [, $galaxy, $system, $position]) {
            $this->assertGreaterThan(40, $system);
            $this->assertNotEquals(41, $system);
            $this->assertFalse($system === 42 && $position === 3);
        }
    }

    public function testLairsSpreadOverEveryGalaxyWithoutAGrid(): void
    {
        $plan = Lairs::plan([], [1 => 30], 3, 100, 15);
        foreach ([1, 2, 3] as $galaxy) {
            $this->assertCount(10, array_filter($plan, fn ($lair) => $lair[1] === $galaxy));
        }
        $indexes = array_map(fn ($lair) => ($lair[1] - 1) * 100 + $lair[2] - 1, $plan);
        sort($indexes);
        foreach ($indexes as $stratum => $index) {
            $this->assertSame($stratum, intdiv($index * 30, 300));
        }

        // Fixed draws pick the same spot in every stratum, so jitter must come from the random source.
        $first = Lairs::plan([], [1 => 30], 3, 100, 15, fn ($min, $max) => $min);
        $offsets = array_map(fn ($lair) => (($lair[1] - 1) * 100 + $lair[2] - 1) % 10, $first);
        $this->assertSame([0], array_values(array_unique($offsets)));
        $gaps = [];
        for ($i = 1; $i < count($indexes); $i++) {
            $gaps[] = $indexes[$i] - $indexes[$i - 1];
        }
        $this->assertGreaterThan(1, count(array_unique($gaps)));
    }

    public function testNewLairsFillTheEmptiestStrata(): void
    {
        $existing = [];
        foreach ([1, 2, 3] as $system) {
            $existing[] = ['galaxy' => 1, 'system' => $system, 'planet' => 2, 'lair_tier' => 1];
        }
        $plan = Lairs::plan($existing, [1 => 3], 1, 60, 15);
        foreach ($plan as [, , $system]) {
            $this->assertGreaterThan(10, $system);
        }
        $strata = array_map(fn ($lair) => intdiv(($lair[2] - 1) * 6, 60), $plan);
        $this->assertSame($strata, array_unique($strata));
    }

    public function testShortPlanetCountsLimitThePositions(): void
    {
        $plan = Lairs::plan([], [1 => 6], 1, 10, 8);
        foreach ($plan as [, , , $position]) {
            $this->assertLessThanOrEqual(8, $position);
        }
    }

    public function testSurplusKeepsBusyLairsAndThinsTheCommonestLeaning(): void
    {
        $lairs = [
            ['id' => 1, 'planet' => 1, 'busy' => 0], ['id' => 2, 'planet' => 2, 'busy' => 0],
            ['id' => 3, 'planet' => 3, 'busy' => 1], ['id' => 4, 'planet' => 7, 'busy' => 0],
            ['id' => 5, 'planet' => 12, 'busy' => 1],
        ];
        $this->assertEqualsCanonicalizing([1, 2], array_column(Lairs::surplus($lairs, 2), 'id'));
        $this->assertEqualsCanonicalizing([1, 2, 4], array_column(Lairs::surplus($lairs, 5), 'id'));
        $this->assertSame([], Lairs::surplus($lairs, 0));
    }
}
