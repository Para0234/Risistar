<?php

namespace Risistar\Tests\Integration;

use BuildFunctions;
use ReflectionMethod;
use ReflectionProperty;
use ResourceUpdate;
use ShowBuildingsPage;

/**
 * Building queue on a real planet of the test database, with the real prices.
 */
class BuildingQueueRefundTest extends GamePageTestCase
{
    private const MINE = 1;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
        require_once self::rootPath() . 'includes/pages/game/ShowBuildingsPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        // IntegrationTestCase::setUpBeforeClass() loads vars.php inside a function, so its resource entries are not global.
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['USER']['factor'] = getFactors($GLOBALS['USER']);
        $GLOBALS['USER']['hof'] = 0;
        $GLOBALS['PLANET']['metal_mine'] = 10;
        $GLOBALS['PLANET']['robot_factory'] = 2;
        $GLOBALS['PLANET']['metal'] = 1e9;
        $GLOBALS['PLANET']['crystal'] = 1e9;
        $GLOBALS['PLANET']['deuterium'] = 1e9;
        $GLOBALS['PLANET']['b_building'] = 0;
        $GLOBALS['PLANET']['b_building_id'] = '';
        $GLOBALS['PLANET']['b_hangar_id'] = '';
    }

    public function testUnpayableDemolitionIsRefusedWithoutChangingTheQueue(): void
    {
        $GLOBALS['PLANET']['metal'] = 0;
        $crystal = $GLOBALS['PLANET']['crystal'];

        $this->assertFalse($this->call($this->buildingsPage(), 'AddBuildingToQueue', self::MINE, false));
        $this->assertSame('', $GLOBALS['PLANET']['b_building_id']);
        $this->assertSame($crystal, $GLOBALS['PLANET']['crystal']);
    }

    private function buildingsPage(): ShowBuildingsPage
    {
        $page = $this->page(ShowBuildingsPage::class);
        (new ReflectionProperty(ShowBuildingsPage::class, 'ecoObj'))->setValue($page, new ResourceUpdate());

        return $page;
    }

    private function call($page, string $method, ...$args)
    {
        return (new ReflectionMethod(ShowBuildingsPage::class, $method))->invoke($page, ...$args);
    }
}
