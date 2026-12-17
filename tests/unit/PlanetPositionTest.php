<?php

namespace Risistar\Tests\Unit;

use ResourceUpdate;

class PlanetPositionTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
    }

    /**
     * Metal mine 30, crystal mine 25 and deuterium synthesizer 25 at full energy,
     * with a resource multiplier of 10 and no other bonus.
     */
    public function testPositionBonusScalesMineProduction(): void
    {
        $base = $this->hourlyProduction(0);
        for ($position = 1; $position <= 15; $position++) {
            $bonus = ResourceUpdate::getPositionBonus($position);
            $production = $this->hourlyProduction($position);
            foreach ([0, 1, 2] as $resource) {
                $this->assertEqualsWithDelta($base[$resource] * (1 + $bonus[$resource]), $production[$resource], 1, "position $position, resource $resource");
            }
        }
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function hourlyProduction(int $position): array
    {
        $GLOBALS['resource'] = [
            1 => 'metal_mine',
            2 => 'crystal_mine',
            3 => 'deuterium_sintetizer',
            4 => 'solar_plant',
            113 => 'energy_tech',
            131 => 'metal_proc_tech',
            132 => 'crystal_proc_tech',
            133 => 'deuterium_proc_tech',
            239 => 'gilbert',
            901 => 'metal',
            902 => 'crystal',
            903 => 'deuterium',
            911 => 'energy',
        ];
        $GLOBALS['reslist'] = [
            'storage' => [],
            'prod' => [1, 2, 3, 4],
            'resstype' => [
                1 => [901, 902, 903],
                2 => [911],
            ],
        ];
        $GLOBALS['ProdGrid'] = [
            1 => ['production' => [
                901 => '(30 * $BuildLevel * pow((1.1), $BuildLevel)) * (0.1 * $BuildLevelFactor)',
                911 => '-(10 * $BuildLevel * pow((1.1), $BuildLevel)) * (0.1 * $BuildLevelFactor)',
            ]],
            2 => ['production' => [
                902 => '(20 * $BuildLevel * pow((1.1), $BuildLevel)) * (0.1 * $BuildLevelFactor)',
                911 => '-(10 * $BuildLevel * pow((1.1), $BuildLevel)) * (0.1 * $BuildLevelFactor)',
            ]],
            3 => ['production' => [
                903 => '(10 * $BuildLevel * pow((1.1), $BuildLevel) * (0.1 * $BuildLevelFactor))',
                911 => '- (20 * ($BuildLevel) * pow((1.1), ($BuildLevel))) * (0.1 * $BuildLevelFactor)',
            ]],
            4 => ['production' => [
                911 => '(20 * $BuildLevel * pow((1.1), $BuildLevel)) * (0.1 * $BuildLevelFactor)',
            ]],
        ];

        $updater = new ResourceUpdate(false, false);
        $config = (object) [
            'metal_basic_income' => 0,
            'crystal_basic_income' => 0,
            'deuterium_basic_income' => 0,
            'energy_basic_income' => 0,
            'resource_multiplier' => 10,
            'storage_multiplier' => 1,
            'energySpeed' => 1,
        ];
        $configProperty = new \ReflectionProperty(ResourceUpdate::class, 'config');
        $configProperty->setAccessible(true);
        $configProperty->setValue($updater, $config);

        $user = [
            'factor' => ['Resource' => 0, 'Energy' => 0, 'ResourceStorage' => 0],
            'energy_tech' => 0,
            'metal_proc_tech' => 0,
            'crystal_proc_tech' => 0,
            'deuterium_proc_tech' => 0,
        ];
        $planet = [
            'planet' => $position,
            'planet_type' => 1,
            'temp_max' => 50,
            'metal' => 1000,
            'crystal' => 1000,
            'deuterium' => 1000,
            'gilbert' => 0,
            'metal_mine' => 30,
            'metal_mine_porcent' => 10,
            'crystal_mine' => 25,
            'crystal_mine_porcent' => 10,
            'deuterium_sintetizer' => 25,
            'deuterium_sintetizer_porcent' => 10,
            'solar_plant' => 40,
            'solar_plant_porcent' => 10,
        ];

        $updater->setData($user, $planet);
        $updater->ReBuildCache();
        list(, $planet) = $updater->getData();

        return [$planet['metal_perhour'], $planet['crystal_perhour'], $planet['deuterium_perhour']];
    }
}
