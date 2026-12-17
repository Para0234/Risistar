<?php

namespace Risistar\Tests\Unit;

use ResourceUpdate;

class ResourceUpdateTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
    }

    public function testCreateHashIgnoresUnrelatedShipCounts(): void
    {
        $updater = $this->hashUpdater();

        $planet = $this->hashPlanet(['small_ship_cargo' => 5]);
        $updater->setData($this->hashUser(), $planet);
        $hashBefore = $updater->CreateHash();

        $planet['small_ship_cargo'] = 0;
        $updater->setData($this->hashUser(), $planet);
        $hashAfter = $updater->CreateHash();

        $this->assertSame($hashBefore, $hashAfter);
    }

    private function hashUpdater(): ResourceUpdate
    {
        $GLOBALS['reslist'] = [
            'prod' => [1],
            'resstype' => [
                1 => [901],
                2 => [911],
            ],
        ];
        $GLOBALS['resource'] = [
            1 => 'metal_mine',
            22 => 'metal_store',
            23 => 'crystal_store',
            24 => 'deuterium_store',
            131 => 'metal_proc_tech',
            132 => 'crystal_proc_tech',
            133 => 'deuterium_proc_tech',
            239 => 'gilbert',
            901 => 'metal',
            911 => 'energy',
        ];

        $updater = new ResourceUpdate(false, false);
        $config = (object) [
            'metal_basic_income' => 20,
            'energy_basic_income' => 0,
            'resource_multiplier' => 1,
            'storage_multiplier' => 1,
            'energySpeed' => 1,
        ];

        $configProperty = new \ReflectionProperty(ResourceUpdate::class, 'config');
        $configProperty->setAccessible(true);
        $configProperty->setValue($updater, $config);

        return $updater;
    }

    /**
     * @param array<string, int> $overrides
     * @return array<string, mixed>
     */
    private function hashPlanet(array $overrides = []): array
    {
        return array_merge([
            'metal' => 1000,
            'metal_mine' => 10,
            'metal_mine_porcent' => 10,
            'metal_store' => 5,
            'crystal_store' => 5,
            'deuterium_store' => 5,
            'gilbert' => 0,
            'small_ship_cargo' => 0,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function hashUser(): array
    {
        return [
            'factor' => ['Resource' => 0, 'Energy' => 0],
            'metal_proc_tech' => 0,
            'crystal_proc_tech' => 0,
            'deuterium_proc_tech' => 0,
        ];
    }
}
