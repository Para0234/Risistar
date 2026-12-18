<?php

namespace Risistar\Tests\Unit;

use statbuilder;

/**
 * Building and research points count every level the player paid for: the sum of the prices
 * BuildFunctions::getElementPrice asks for levels 1 to L.
 */
class StatPointsTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.statbuilder.php';
    }

    public function testRecordsIgnoreIneligibleOwnersBeforeChoosingTheMaximum(): void
    {
        $stats = (new \ReflectionClass(statbuilder::class))->newInstanceWithoutConstructor();
        $record = new \ReflectionMethod(statbuilder::class, 'setRecords');
        $player = ['universe' => 1, 'authlevel' => AUTH_USR];
        foreach ([['authlevel' => AUTH_ADM], ['is_corsair' => 1], ['class_corsair' => 1], ['bana' => 1]] as $flag) {
            $record->invoke($stats, $flag + $player + ['id' => 1], 202, 900);
            $record->invoke($stats, $flag + $player + ['id_owner' => 1, 'id' => 11], 1, 80);
        }
        $this->assertEmpty($stats->recordData);
        $record->invoke($stats, $player + ['id' => 2], 202, 100);
        $record->invoke($stats, $player + ['id' => 3, 'class_corsair' => 1], 202, 100);
        $this->assertSame([2 => true], $stats->recordData[1][202]['holders']);
        $this->assertSame(100, $stats->recordData[1][202]['level']);
    }

    public function testRecordsKeepAllDistinctTiesPerUniverse(): void
    {
        $stats = (new \ReflectionClass(statbuilder::class))->newInstanceWithoutConstructor();
        $record = new \ReflectionMethod(statbuilder::class, 'setRecords');
        $planet = ['universe' => 1, 'authlevel' => AUTH_USR];
        foreach ([1 => 8, 2 => 10, 3 => 10, 4 => 10, 5 => 10, 6 => 9] as $owner => $level) {
            $record->invoke($stats, $planet + ['id_owner' => $owner, 'id' => $owner + 10], 1, $level);
        }
        $record->invoke($stats, $planet + ['id_owner' => 2, 'id' => 27], 1, '10');
        $record->invoke($stats, ['universe' => 2, 'id_owner' => 7] + $planet, 1, 14);
        $this->assertSame([2, 3, 4, 5], array_keys($stats->recordData[1][1]['holders']));
        $this->assertSame(10, $stats->recordData[1][1]['level']);
        $this->assertSame([7 => true], $stats->recordData[2][1]['holders']);
    }

    public function testNoLevelIsWorthNothing(): void
    {
        $this->assertSame(0, statbuilder::investedResources(1000, 1.5, 0));
        $this->assertSame(0, statbuilder::investedResources(1000, 1.5, -2));
    }

    public function testEveryLevelIsCountedOnce(): void
    {
        foreach ([1.5, 1.75, 1.9, 2.0] as $factor) {
            foreach ([2, 7, 20] as $level) {
                $sum = 0.0;
                for ($paid = 0; $paid < $level; $paid++) {
                    $sum += 1000 * pow($factor, $paid);
                }
                $this->assertEqualsWithDelta($sum, statbuilder::investedResources(1000, $factor, $level), $sum * 1e-12, "factor $factor, level $level");
            }
        }
        // Level 1 costs the base price; a flat price (factor 1 or 0) counts the same price for each level.
        $this->assertEqualsWithDelta(1000, statbuilder::investedResources(1000, 1.5, 1), 1e-6);
        $this->assertEqualsWithDelta(1000, statbuilder::investedResources(1000, 2, 1), 1e-6);
        $this->assertEqualsWithDelta(5000, statbuilder::investedResources(1000, 1, 5), 1e-6);
        $this->assertEqualsWithDelta(5000, statbuilder::investedResources(1000, 0, 5), 1e-6);
        // Values read from the database arrive as strings.
        $this->assertEqualsWithDelta(3000, statbuilder::investedResources(1000, '2.00', '2'), 1e-6);
    }
}
