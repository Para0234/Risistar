<?php

namespace Risistar\Tests\Unit;

use ResourceUpdate;

/**
 * The fusion plant (12) burns deuterium while the planet has some, with the formulas of install.sql.
 */
class FusionFuelTest extends UnitTestCase
{
    /** @var array<string, array<string, ?string>> */
    private static array $vars = [];

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
        self::$vars = SqlDataReplay::installState((string) file_get_contents(self::rootPath() . 'install/install.sql'))['vars'];
    }

    public function testFusionBurnsDeuteriumWhileThePlanetHasSome(): void
    {
        $withFusion = $this->rebuild(['deuterium' => 1000]);
        $withoutFusion = $this->rebuild(['deuterium' => 1000, 'fusion_plant_porcent' => 0]);

        $this->assertGreaterThan($withoutFusion['energy'], $withFusion['energy']);
        $this->assertLessThan($withoutFusion['deuterium_perhour'], $withFusion['deuterium_perhour']);
        $this->assertEqualsWithDelta(
            $withoutFusion['deuterium_perhour'] - $this->burn(10),
            $withFusion['deuterium_perhour'],
            0.001
        );
    }

    public function testFusionStaysIdleWithoutDeuteriumToBurn(): void
    {
        $planet = $this->rebuild(['deuterium' => 0]);
        $withoutFusion = $this->rebuild(['deuterium' => 0, 'fusion_plant_porcent' => 0]);

        $this->assertEqualsWithDelta($withoutFusion['energy'], $planet['energy'], 0.001);
        $this->assertEqualsWithDelta($withoutFusion['deuterium_perhour'], $planet['deuterium_perhour'], 0.001);
    }

    public function testFusionRunsOnAnEmptyStockWhenTheSynthesizerKeepsUp(): void
    {
        $planet = $this->rebuild(['deuterium' => 0, 'deuterium_sintetizer' => 25]);
        $withStock = $this->rebuild(['deuterium' => 1000, 'deuterium_sintetizer' => 25]);

        $this->assertGreaterThan(0, $planet['deuterium_perhour']);
        $this->assertEqualsWithDelta($withStock['energy'], $planet['energy'], 0.001);
        $this->assertEqualsWithDelta($withStock['deuterium_perhour'], $planet['deuterium_perhour'], 0.001);
    }

    public function testTheBurnDoesNotDependOnTheEnergyTechnology(): void
    {
        $basic = $this->rebuild(['deuterium' => 1000]);
        $advanced = $this->rebuild(['deuterium' => 1000], ['energy_tech' => 12]);

        $this->assertGreaterThan($basic['energy'], $advanced['energy']);
        $this->assertEqualsWithDelta($basic['deuterium_perhour'], $advanced['deuterium_perhour'], 0.001);
    }

    public function testThePositionBonusDoesNotRaiseTheBurn(): void
    {
        $synthesizerOnly = $this->rebuild(['deuterium' => 1000, 'fusion_plant_porcent' => 0, 'planet' => 15]);
        $planet = $this->rebuild(['deuterium' => 1000, 'planet' => 15]);
        $deuteriumBonus = ResourceUpdate::getPositionBonus(15)[2];

        $this->assertGreaterThan(0, $deuteriumBonus);
        $this->assertEqualsWithDelta($synthesizerOnly['deuterium_perhour'] - $this->burn(10), $planet['deuterium_perhour'], 0.001);
    }

    public function testRunningOutOfDeuteriumRebuildsTheCache(): void
    {
        $updater = $this->updater();
        $updater->setData($this->user(), $this->planet(['deuterium' => 1000]));
        $withStock = $updater->CreateHash();

        $updater->setData($this->user(), $this->planet(['deuterium' => 0]));
        $this->assertNotSame($withStock, $updater->CreateHash());

        $updater->setData($this->user(), $this->planet(['deuterium' => 500]));
        $this->assertSame($withStock, $updater->CreateHash());
    }

    /** Deuterium an hour the fusion plant burns at 100 %, from the install.sql formula (multiplier 1). */
    private function burn(int $level): float
    {
        $BuildLevel = $level;
        $BuildLevelFactor = 10;
        $BuildEnergy = 0;
        $BuildTemp = 50;

        return -eval(ResourceUpdate::getProd(self::$vars['12']['production903']));
    }

    /**
     * Solar plant 30, fusion plant 10 and a deuterium synthesizer 10, multiplier 1, no basic income.
     *
     * @param array<string, int> $overrides
     * @param array<string, int> $userOverrides
     * @return array<string, mixed>
     */
    private function rebuild(array $overrides, array $userOverrides = []): array
    {
        $updater = $this->updater();
        $updater->setData($this->user($userOverrides), $this->planet($overrides));
        $updater->ReBuildCache();
        list(, $planet) = $updater->getData();

        return $planet;
    }

    private function updater(): ResourceUpdate
    {
        $GLOBALS['resource'] = [
            3 => 'deuterium_sintetizer',
            4 => 'solar_plant',
            12 => 'fusion_plant',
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
            'storage' => [],
            'prod' => [3, 4, 12],
            'resstype' => [
                1 => [901, 902, 903],
                2 => [911],
            ],
        ];
        $GLOBALS['ProdGrid'] = [];
        foreach ([3, 4, 12] as $element) {
            foreach ([901, 902, 903, 911] as $resourceID) {
                $formula = self::$vars[(string) $element]['production' . $resourceID] ?? null;
                if ($formula !== null) {
                    $GLOBALS['ProdGrid'][$element]['production'][$resourceID] = $formula;
                }
            }
        }

        $updater = new ResourceUpdate(false, false);
        $config = (object) [
            'metal_basic_income' => 0,
            'crystal_basic_income' => 0,
            'deuterium_basic_income' => 0,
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
    private function user(array $overrides = []): array
    {
        return array_merge([
            'factor' => ['Resource' => 0, 'Energy' => 0, 'ResourceStorage' => 0],
            'energy_tech' => 0,
            'metal_proc_tech' => 0,
            'crystal_proc_tech' => 0,
            'deuterium_proc_tech' => 0,
        ], $overrides);
    }

    /**
     * @param array<string, int> $overrides
     * @return array<string, mixed>
     */
    private function planet(array $overrides): array
    {
        return array_merge([
            'planet' => 0,
            'planet_type' => 1,
            'temp_max' => 50,
            'metal' => 1000,
            'crystal' => 1000,
            'deuterium' => 1000,
            'gilbert' => 0,
            'metal_store' => 0,
            'crystal_store' => 0,
            'deuterium_store' => 0,
            'deuterium_sintetizer' => 10,
            'deuterium_sintetizer_porcent' => 10,
            'solar_plant' => 30,
            'solar_plant_porcent' => 10,
            'fusion_plant' => 10,
            'fusion_plant_porcent' => 10,
        ], $overrides);
    }
}
