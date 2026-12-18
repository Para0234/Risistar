<?php

namespace Risistar\Tests\Integration;

use FleetFunctions;
use MissionCaseStay;

/**
 * Integration tests for the distance used when a fleet is sent.
 */
class FleetOriginDistanceTest extends FleetDispatchTestCase
{
    /** @dataProvider corsairLevels */
    public function testDistanceIsCalculatedFromTheCurrentPlanet(int $corsair): void
    {
        $distance = FleetFunctions::GetTargetDistance(
            [$GLOBALS['PLANET']['galaxy'], $GLOBALS['PLANET']['system'], $GLOBALS['PLANET']['planet']],
            [$this->target['galaxy'], $this->target['system'], $this->target['planet']]
        );
        // The session still has the distance from another planet
        $this->assertNotEquals(5, $distance);
        $speed = FleetFunctions::GetGameSpeedFactor();
        $duration = FleetFunctions::GetMissionDuration(10, FleetFunctions::GetFleetMaxSpeed([202 => 1], $GLOBALS['USER']), $distance, $speed, $GLOBALS['USER']);
        $fuel = FleetFunctions::GetFleetConsumption([202 => 1], $duration, $distance, $GLOBALS['USER'], $speed);
        $GLOBALS['USER']['class_corsair'] = $corsair;
        $before = $GLOBALS['PLANET']['deuterium'];

        $this->sendFleet();

        $this->assertEqualsWithDelta(TIMESTAMP + $duration, $this->latestFleet()['fleet_start_time'], 1);
        $this->assertEquals($before - ($corsair ? ceil($fuel * 55 / 100) : $fuel), $GLOBALS['PLANET']['deuterium']);
    }

    /** @dataProvider corsairLevels */
    public function testStationingRefundUsesTheOwnersCurrentClass(int $corsair): void
    {
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseStay.class.php';

        $owner = $GLOBALS['USER']['id'];
        $destination = $this->target['id'];
        // Two small cargos travelling one galaxy.
        $arrival = TIMESTAMP + 2125;
        FleetFunctions::sendFleet([202 => 2], 4, $owner, $GLOBALS['PLANET']['id'], 1, 1, 1, 1,
            $owner, $destination, 2, 1, 1, 1, [901 => 0, 902 => 0, 903 => 0], $arrival, $arrival, $arrival + 2125);
        self::$db->update('UPDATE %%USERS%% SET class_corsair = :class WHERE id = :id;',
            [':class' => $corsair, ':id' => $owner]);

        (new MissionCaseStay($this->latestFleet()))->TargetEvent();

        // Half the fuel of the trip comes back, at the price the owner pays now (-45 % for a Corsair).
        $plain = self::$db->selectSingle('SELECT * FROM %%USERS%% WHERE id = :id;', [':id' => $owner]);
        $plain['class_corsair'] = 0;
        $plain['factor'] = getFactors($plain, 'basic', $arrival);
        $fuel = FleetFunctions::GetFleetConsumption([202 => 2], 2125, FleetFunctions::GetTargetDistance([1, 1, 1], [2, 1, 1]),
            $plain, FleetFunctions::GetGameSpeedFactor());
        $this->assertGreaterThan(1, $fuel);
        $deuterium = self::$db->selectSingle('SELECT deuterium FROM %%PLANETS%% WHERE id = :id;',
            [':id' => $destination], 'deuterium');
        $this->assertEquals(($corsair ? ceil($fuel * 55 / 100) : $fuel) / 2, $deuterium - $this->target['deuterium']);
    }

    public static function corsairLevels(): array
    {
        return [[0], [1]];
    }
}
