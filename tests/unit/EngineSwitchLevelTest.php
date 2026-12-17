<?php

namespace Risistar\Tests\Unit;

use FleetFunctions;

class EngineSwitchLevelTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath() . 'includes/classes/class.FleetFunctions.php';
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
    }

    /**
     * Below its switch level an upgrade-drive ship flies like a ship of its first engine with its
     * base speed; from the switch level on, like a ship of its second engine with its upgraded speed.
     */
    public function testUpgradeDrivesChangeEngineAtTheirSwitchLevel(): void
    {
        $this->assertLessThan(FleetFunctions::EngineSwitchLevel(5), FleetFunctions::EngineSwitchLevel(6));
        global $pricelist;
        $saved = $pricelist ?? null;
        $pricelist = [
            1 => ['tech' => 1, 'speed' => 10000],
            2 => ['tech' => 2, 'speed' => 10000],
            3 => ['tech' => 3, 'speed' => 10000],
            21 => ['tech' => 2, 'speed' => 13000],
            31 => ['tech' => 3, 'speed' => 13000],
            4 => ['tech' => 4, 'speed' => 10000, 'speed2' => 13000],
            5 => ['tech' => 5, 'speed' => 10000, 'speed2' => 13000],
            6 => ['tech' => 6, 'speed' => 10000, 'speed2' => 13000],
        ];
        // drive => [field of the switch tech, first engine ship, second engine ship with speed2]
        $drives = [
            4 => ['impulse_motor_tech', 1, 21],
            5 => ['hyperspace_motor_tech', 2, 31],
            6 => ['hyperspace_motor_tech', 2, 31],
        ];
        try {
            foreach ($drives as $drive => [$field, $before, $after]) {
                $switch = FleetFunctions::EngineSwitchLevel($drive);
                foreach ([$switch - 1 => $before, $switch => $after, $switch + 3 => $after] as $level => $twin) {
                    $player = ['combustion_tech' => 7, 'impulse_motor_tech' => 6, 'hyperspace_motor_tech' => 6];
                    $player[$field] = $level;
                    $this->assertEqualsWithDelta(
                        FleetFunctions::GetFleetMaxSpeed($twin, $player),
                        FleetFunctions::GetFleetMaxSpeed($drive, $player),
                        0.001,
                        "drive $drive at level $level"
                    );
                }
            }
        } finally {
            $pricelist = $saved;
        }
    }
}
