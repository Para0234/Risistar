<?php

namespace Risistar\Tests\Unit;

use FleetFunctions;

class FleetFunctionsTest extends UnitTestCase
{
    const ID_SMALL_CARGO = 202;
    const ID_LARGE_CARGO = 203;
    const ID_CRUISER = 204;

    public static function setUpBeforeClass(): void
    {
        if (!defined('MIN_FLEET_TIME')) {
            define('MIN_FLEET_TIME', 5);
        }

        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.FleetFunctions.php';

        $GLOBALS['pricelist'] = [
            self::ID_SMALL_CARGO => ['capacity' => 5000, 'speed' => 5000, 'speed2' => 10000, 'consumption' => 10, 'consumption2' => 20, 'tech' => 4],
            self::ID_LARGE_CARGO => ['capacity' => 25000, 'speed' => 7500, 'speed2' => 7500, 'consumption' => 50, 'consumption2' => 50, 'tech' => 1],
            self::ID_CRUISER => ['capacity' => 800, 'speed' => 15000, 'consumption' => 300, 'tech' => 2],
            211 => ['capacity' => 500, 'speed' => 4000, 'speed2' => 5000, 'consumption' => 1000, 'consumption2' => 1000, 'tech' => 5],
        ];
        $GLOBALS['resource'] = [
            108 => 'computer_tech',
            124 => 'expedition_tech',
        ];
    }

    public function testGetShipSpeedSmallCargoEngineUpgrade()
    {
        $playerCombustionOnly = [
            'combustion_tech' => 10,
            'impulse_motor_tech' => 4,
            'hyperspace_motor_tech' => 0,
        ];
        $speedPtCombustion = FleetFunctions::GetFleetMaxSpeed(self::ID_SMALL_CARGO, $playerCombustionOnly);
        $this->assertEquals(10000, $speedPtCombustion);

        $playerImpulse = [
            'combustion_tech' => 10,
            'impulse_motor_tech' => 5,
            'hyperspace_motor_tech' => 0,
        ];
        $speedPtImpulse = FleetFunctions::GetFleetMaxSpeed(self::ID_SMALL_CARGO, $playerImpulse);
        $speedGtImpulse = FleetFunctions::GetFleetMaxSpeed(self::ID_LARGE_CARGO, $playerImpulse);

        $this->assertEquals(20000, $speedPtImpulse);
        $this->assertEquals(15000, $speedGtImpulse);
        $this->assertGreaterThan($speedGtImpulse, $speedPtImpulse);
    }

    public function testGetShipSpeedBomberEngineUpgrade()
    {
        $playerImpulseOnly = [
            'combustion_tech' => 0,
            'impulse_motor_tech' => 6,
            'hyperspace_motor_tech' => 7,
        ];
        $speedBomberImpulse = FleetFunctions::GetFleetMaxSpeed(211, $playerImpulseOnly);
        $this->assertEquals(8800, $speedBomberImpulse);

        $playerHyperspace = [
            'combustion_tech' => 0,
            'impulse_motor_tech' => 6,
            'hyperspace_motor_tech' => 8,
        ];
        $speedBomberHyperspace = FleetFunctions::GetFleetMaxSpeed(211, $playerHyperspace);
        $this->assertEquals(17000, $speedBomberHyperspace);
    }

    public function testGetShipSpeedFallbackWhenSpeed2IsNull()
    {
        $GLOBALS['pricelist'][299] = ['capacity' => 500, 'speed' => 6000, 'speed2' => null, 'consumption' => 1000, 'consumption2' => 1000, 'tech' => 5];

        $player = [
            'combustion_tech' => 0,
            'impulse_motor_tech' => 6,
            'hyperspace_motor_tech' => 8,
        ];

        $speed = FleetFunctions::GetFleetMaxSpeed(299, $player);
        $this->assertEquals(20400, $speed);
    }

    /**
     * Runs $callback and fails on any PHP notice, warning or deprecation
     * (e.g. PHP 8.4 "Implicit conversion from float to int loses precision").
     */
    private function withoutPhpWarnings(callable $callback)
    {
        $errors = [];
        set_error_handler(function ($errno, $errstr) use (&$errors) {
            $errors[] = $errno . ': ' . $errstr;
            return true;
        });
        try {
            $result = $callback();
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $errors, 'PHP raised warnings: ' . implode(' | ', $errors));
        return $result;
    }

    public function testCheckUserSpeedAccepts5PercentAndEvery10PercentStep()
    {
        $this->withoutPhpWarnings(function () {
            foreach ([10, 10.0, 1, 1.0, 0.5, '0.5', '7', '10'] as $speed) {
                $this->assertTrue(FleetFunctions::CheckUserSpeed($speed), 'speed ' . var_export($speed, true));
            }
            for ($step = 1; $step <= 10; $step++) {
                $this->assertTrue(FleetFunctions::CheckUserSpeed($step), 'speed ' . $step);
            }
        });
    }

    public function testCheckUserSpeedRejectsInvalidValues()
    {
        $this->withoutPhpWarnings(function () {
            foreach ([0, 0.0, 0.25, 1.5, 5.5, 9.5, '9.5', 9.7, 10.5, 11, -1, -0.5, 0.49, 10.01, NAN, INF, -INF, '', 'abc', '9.5abc', null, true, false, [], [10]] as $speed) {
                $this->assertFalse(FleetFunctions::CheckUserSpeed($speed), 'speed ' . var_export($speed, true));
            }
        });
    }

    public function testNormalizeUserSpeed()
    {
        $this->assertSame(7.0, FleetFunctions::normalizeUserSpeed('7'));
        $this->assertSame(0.5, FleetFunctions::normalizeUserSpeed(0.5000000001));
        $this->assertSame(10.0, FleetFunctions::normalizeUserSpeed(10));
    }

    public function testFlightTimeBonusesRespectTheConfiguredFloor()
    {
        $player = ['combustion_tech' => 0, 'impulse_motor_tech' => 6, 'hyperspace_motor_tech' => 8, 'factor' => ['FlyTime' => 0]];
        $fleet = [self::ID_LARGE_CARGO => 10];
        $maxSpeed = FleetFunctions::GetFleetMaxSpeed($fleet, $player);
        $distance = FleetFunctions::GetTargetDistance([1, 1, 1], [1, 200, 1]);
        $time = static function (float $bonus) use ($player, $maxSpeed, $distance) {
            $player['factor']['FlyTime'] = $bonus;
            return FleetFunctions::GetMissionDuration(10, $maxSpeed, $distance, 1, $player);
        };

        $floor = \BuildFunctions::MIN_TIME_MULTIPLIER;
        $this->assertEqualsWithDelta($time(0) * $floor, $time($floor - 1), 1e-6);
        $this->assertEqualsWithDelta($time($floor - 1), $time(-1.4), 1e-6);
        // the fuel of a capped flight is the fuel of the same flight without bonus
        $capped = $player;
        $capped['factor']['FlyTime'] = -1.4;
        $this->assertSame(
            FleetFunctions::GetFleetConsumption($fleet, $time(0), $distance, $player, 1),
            FleetFunctions::GetFleetConsumption($fleet, $time(-1.4), $distance, $capped, 1)
        );
    }

    public function testMissionDurationAndConsumptionAtFractionalSpeeds()
    {
        $player = [
            'combustion_tech' => 0,
            'impulse_motor_tech' => 6,
            'hyperspace_motor_tech' => 8,
            'factor' => ['FlyTime' => 0],
        ];
        $fleet = [self::ID_LARGE_CARGO => 10];
        $maxSpeed = FleetFunctions::GetFleetMaxSpeed($fleet, $player);
        $distance = FleetFunctions::GetTargetDistance([1, 1, 1], [1, 20, 1]);
        $gameSpeed = 1;

        $this->withoutPhpWarnings(function () use ($player, $fleet, $maxSpeed, $distance, $gameSpeed) {
            $duration = [];
            $consumption = [];
            foreach ([0.5, 1.0, 1.5, 9.5, 10.0] as $speed) {
                $duration[(string) $speed] = FleetFunctions::GetMissionDuration($speed, $maxSpeed, $distance, $gameSpeed, $player);
                $consumption[(string) $speed] = FleetFunctions::GetFleetConsumption($fleet, $duration[(string) $speed], $distance, $player, $gameSpeed);
                $this->assertTrue(is_finite($duration[(string) $speed]) && $duration[(string) $speed] > 0);
                $this->assertTrue(is_finite($consumption[(string) $speed]) && $consumption[(string) $speed] > 0);
            }

            // Slower is longer and cheaper, step by step.
            $this->assertGreaterThan($duration['1'], $duration['0.5']);
            $this->assertGreaterThan($duration['1.5'], $duration['1']);
            $this->assertGreaterThan($duration['10'], $duration['9.5']);
            $this->assertLessThan($consumption['1'], $consumption['0.5']);
            $this->assertLessThan($consumption['9.5'], $consumption['1.5']);
            $this->assertLessThan($consumption['10'], $consumption['9.5']);

            // Duration is (3500 / (s * 0.1)) * sqrt(...) + 10: halving the speed doubles the travel part.
            $this->assertEqualsWithDelta(2 * ($duration['1'] - 10) + 10, $duration['0.5'], 1e-6);
            $this->assertEqualsWithDelta(2 * $duration['1'], $duration['0.5'], 10);
        });
    }

    public function testFloatDefaultKeepsHalfStepSpeedFromRequest()
    {
        require_once self::rootPath() . 'includes/classes/HTTP.class.php';
        $backup = $_REQUEST;
        try {
            $_REQUEST['speed'] = '9.5';
            $this->assertSame(9.5, \HTTP::_GP('speed', 0.0));
            $_REQUEST['speed'] = '0.5';
            $this->assertSame(0.5, \HTTP::_GP('speed', 0.0));
            $_REQUEST['speed'] = '10';
            $this->assertSame(10.0, \HTTP::_GP('speed', 0.0));
            // The old int default truncated 9.5 to 9.
            $_REQUEST['speed'] = '9.5';
            $this->assertSame(9, \HTTP::_GP('speed', 0));
        } finally {
            $_REQUEST = $backup;
        }
    }

    public function testGetTargetDistance()
    {
        $this->assertEquals(5, FleetFunctions::GetTargetDistance([1, 1, 1], [1, 1, 1]));
        $this->assertEquals(1020, FleetFunctions::GetTargetDistance([1, 1, 1], [1, 1, 5]));
        $this->assertEquals(2890, FleetFunctions::GetTargetDistance([1, 1, 1], [1, 3, 1]));
        $this->assertEquals(20000, FleetFunctions::GetTargetDistance([1, 1, 1], [2, 1, 1]));
    }

    public function testGetFleetRoom()
    {
        $fleet = [
            self::ID_SMALL_CARGO => 10,
            self::ID_LARGE_CARGO => 2,
        ];

        $this->assertEquals(100000, FleetFunctions::GetFleetRoom($fleet));
        // Every hold counts the cargo bonus the same way: quick send, fleet steps, recycling and plunder.
        $this->assertEquals(120000, FleetFunctions::GetFleetRoom($fleet, ['ShipStorage' => 0.2]));
        // Whole units: the fleet page fills the hold it shows, the server must not find it a fraction too small.
        $this->assertSame(28750.0, FleetFunctions::GetFleetRoom([self::ID_LARGE_CARGO => 1], ['ShipStorage' => 0.15]));
        $GLOBALS['pricelist'][210] = ['capacity' => 10];
        $this->assertSame(40.0, FleetFunctions::GetFleetRoom([210 => 4], ['ShipStorage' => 0.02]));
    }

    public function testSpeedChoicesAreTheSpeedsTheServerAccepts()
    {
        $choices = FleetFunctions::speedChoices();
        $this->assertSame([0.5, 1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0, 10.0], $choices);
        foreach ($choices as $speed) {
            $this->assertTrue(FleetFunctions::CheckUserSpeed($speed));
            $this->assertSame($speed, FleetFunctions::normalizeUserSpeed($speed));
        }
    }

    public function testHoldPartnerNeedsTheSameAllianceOrAnAcceptedFriend()
    {
        $this->assertTrue(FleetFunctions::isHoldPartner(7, 7, false));
        $this->assertTrue(FleetFunctions::isHoldPartner(0, 0, true));
        // Two players without an alliance are not partners.
        $this->assertFalse(FleetFunctions::isHoldPartner(0, 0, false));
        $this->assertFalse(FleetFunctions::isHoldPartner(7, 8, false));
    }

    public function testMissileRangeStaysInTheGalaxy()
    {
        $from = ['galaxy' => 1, 'system' => 50];
        $this->assertTrue(FleetFunctions::inMissileRange($from, ['galaxy' => 1, 'system' => 54], 1));
        $this->assertFalse(FleetFunctions::inMissileRange($from, ['galaxy' => 1, 'system' => 55], 1));
        $this->assertTrue(FleetFunctions::inMissileRange($from, ['galaxy' => 1, 'system' => 50], 0));
        $this->assertFalse(FleetFunctions::inMissileRange($from, ['galaxy' => 2, 'system' => 50], 4));
    }

    public function testGetMissileRange()
    {
        $this->assertEquals(4, FleetFunctions::GetMissileRange(1));
        $this->assertEquals(19, FleetFunctions::GetMissileRange(4));
        $this->assertEquals(0, FleetFunctions::GetMissileRange(0));
    }
}
