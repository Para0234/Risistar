<?php

namespace Risistar\Tests\Unit;

use ResourceUpdate;

/**
 * A moon has no basic income, and updating one leaves the universe config as it was for the
 * planets updated after it in the same request.
 */
class MoonBasicIncomeTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
    }

    public function testAMoonUpdatedFirstLeavesThePlanetItsBasicIncome(): void
    {
        $config = (object) [
            'metal_basic_income' => 20,
            'crystal_basic_income' => 10,
            'deuterium_basic_income' => 5,
            'energy_basic_income' => 0,
            'resource_multiplier' => 1,
            'storage_multiplier' => 1,
            'energySpeed' => 1,
            'max_overflow' => 1,
        ];
        $updater = $this->updater($config);

        $moon = $this->update($updater, 3);
        $planet = $this->update($updater, 1);

        $this->assertSame([20, 10, 5], [$config->metal_basic_income, $config->crystal_basic_income, $config->deuterium_basic_income]);
        $this->assertEqualsWithDelta([0, 0, 0], [$moon['metal'], $moon['crystal'], $moon['deuterium']], 1e-9);
        $this->assertEqualsWithDelta([20, 10, 5], [$planet['metal'], $planet['crystal'], $planet['deuterium']], 1e-9);
    }

    /** @return array<string, mixed> the planet after one hour, from empty stocks */
    private function update(ResourceUpdate $updater, int $planetType): array
    {
        $updater->setData([
            'factor' => ['Resource' => 0, 'Energy' => 0, 'ResourceStorage' => 0],
            'energy_tech' => 0,
            'metal_proc_tech' => 0,
            'crystal_proc_tech' => 0,
            'deuterium_proc_tech' => 0,
        ], [
            'planet' => 8,
            'planet_type' => $planetType,
            'temp_max' => 20,
            'last_update' => TIMESTAMP - 3600,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'metal_max' => 100000,
            'crystal_max' => 100000,
            'deuterium_max' => 100000,
            'gilbert' => 0,
            'metal_store' => 0,
            'crystal_store' => 0,
            'deuterium_store' => 0,
        ]);
        $updater->UpdateResource(TIMESTAMP, false);

        return $updater->getData()[1];
    }

    private function updater(object $config): ResourceUpdate
    {
        $GLOBALS['resource'] = [
            22 => 'metal_store',
            23 => 'crystal_store',
            24 => 'deuterium_store',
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
            'storage' => [22, 23, 24],
            'prod' => [],
            'resstype' => [
                1 => [901, 902, 903],
                2 => [911],
            ],
        ];
        $GLOBALS['ProdGrid'] = [
            22 => ['storage' => [901 => '100000']],
            23 => ['storage' => [902 => '100000']],
            24 => ['storage' => [903 => '100000']],
        ];

        $updater = new ResourceUpdate(false, false);
        $configProperty = new \ReflectionProperty(ResourceUpdate::class, 'config');
        $configProperty->setAccessible(true);
        $configProperty->setValue($updater, $config);

        return $updater;
    }
}
