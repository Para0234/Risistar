<?php

namespace Risistar\Tests\Unit;

use ExpeditionLog;
use ExpeditionRules;

require_once __DIR__.'/../../includes/classes/ExpeditionRules.class.php';
require_once __DIR__.'/../../includes/classes/ExpeditionLog.class.php';

/** The moment each hour of an expedition is played, and the figures kept for the Expéditions page. */
class ExpeditionLogTest extends UnitTestCase
{
    private const PRICES = [
        202 => ['cost' => [901 => 2000, 902 => 2000, 903 => 0]],
        204 => ['cost' => [901 => 3000, 902 => 1000, 903 => 0]],
    ];

    public function testEachHourIsPlayedInsideItsOwnHourAwayFromItsEdges(): void
    {
        $start = 1000000;
        foreach ([1, 3, 6] as $hours) {
            foreach ([1, 77, 123456] as $fleetId) {
                $previous = $start;
                for ($hour = 1; $hour <= $hours; $hour++) {
                    $time = ExpeditionRules::hourEventTime($start, $start + $hours * 3600, $hours, $hour, $fleetId);
                    $this->assertGreaterThanOrEqual($start + ($hour - 1) * 3600 + 60, $time);
                    $this->assertLessThanOrEqual($start + $hour * 3600 - 60, $time);
                    $this->assertGreaterThan($previous, $time);
                    $previous = $time;
                }
            }
        }

        // The moment is the same on every tick and differs between fleets.
        $times = [];
        foreach (range(1, 20) as $fleetId) {
            $first = ExpeditionRules::hourEventTime(0, 7200, 2, 2, $fleetId);
            $this->assertSame($first, ExpeditionRules::hourEventTime(0, 7200, 2, 2, $fleetId));
            $times[] = $first;
        }
        $this->assertGreaterThan(10, count(array_unique($times)));
    }

    public function testTripFiguresCountShipsFoundAndLostAndTheHold(): void
    {
        $figures = ExpeditionLog::tripFigures(
            [202 => 10, 204 => 5],
            [202 => 12, 204 => 2],
            [901 => 100, 902 => 0, 903 => 0],
            [901 => 600, 902 => 50, 903 => 10],
            self::PRICES
        );

        $this->assertSame(2, $figures['ships_found']);
        $this->assertSame(3, $figures['ships_lost']);
        $this->assertSame([202 => 2], $figures['found']);
        $this->assertEquals([901 => 35000, 902 => 25000, 903 => 0], $figures['sent']);
        $this->assertEquals([901 => 9000, 902 => 3000, 903 => 0], $figures['lost']);
        // +2 small cargos, -3 light fighters, +500 metal, +50 crystal, +10 deuterium.
        $this->assertEquals([901 => 4000 - 9000 + 500, 902 => 4000 - 3000 + 50, 903 => 10], $figures['net']);
    }

    public function testShipsLostThenFoundAgainAreCountedOnBothSides(): void
    {
        // 10 small cargos sent, 6 lost on the way, 4 found at the goal: the fleet comes home 2 short.
        $figures = ExpeditionLog::tripFigures([202 => 10], [202 => 8], [], [], self::PRICES, [202 => 6]);

        $this->assertSame(6, $figures['ships_lost']);
        $this->assertSame(4, $figures['ships_found']);
        $this->assertSame([202 => 4], $figures['found']);
        $this->assertEquals([901 => 12000, 902 => 12000, 903 => 0], $figures['lost']);
        $this->assertEquals([901 => -4000, 902 => -4000, 903 => 0], $figures['net']);
    }

    public function testALostFleetLosesEverythingItTook(): void
    {
        $figures = ExpeditionLog::tripFigures([202 => 10], [], [901 => 500], [], self::PRICES);

        $this->assertSame(10, $figures['ships_lost']);
        $this->assertEquals([901 => -20500, 902 => -20000, 903 => 0], $figures['net']);
        $this->assertEquals(-20500 - 40000, ExpeditionLog::metalEquivalent($figures['net']));
        $this->assertEquals(-40.5, ExpeditionLog::points($figures['net'], 1000));
    }
}
