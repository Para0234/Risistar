<?php

namespace Risistar\Tests\Unit;

use ReflectionProperty;

/**
 * The records page lists what the Technology page shows to a player who owns nothing, in its order.
 */
class RecordsPageListTest extends UnitTestCase
{
    private $instances;
    private $universe;

    public static function setUpBeforeClass(): void
    {
        // The real constants, not a copy defined here: a constant defined by a test file before
        // includes/constants.php makes that file stop half way for every later test.
        self::bootConstants();
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
        require_once self::rootPath() . 'includes/classes/Universe.class.php';
        require_once self::rootPath() . 'includes/classes/Config.class.php';
        require_once self::rootPath() . 'includes/classes/Corsairs.class.php';
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowRecordsPage.class.php';
    }

    protected function setUp(): void
    {
        // Corsairs module on, without a database.
        $instances = new ReflectionProperty(\Config::class, 'instances');
        $this->instances = $instances->getValue();
        $universe = new ReflectionProperty(\Universe::class, 'currentUniverse');
        $this->universe = $universe->getValue();
        $universe->setValue(null, 1);
        $instances->setValue(null, [1 => new \Config(['moduls' => implode(';', array_fill(0, MODULE_AMOUNT, 1))])]);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(\Config::class, 'instances'))->setValue(null, $this->instances);
        (new ReflectionProperty(\Universe::class, 'currentUniverse'))->setValue(null, $this->universe);
    }

    public function testSwitchedOffElementsAndTheirTreesAreNotListed(): void
    {
        $resource = [
            137 => 'potato_crown',
            141 => 'carried_operations',
            202 => 'small_ship_cargo',
            204 => 'light_hunter',
            226 => 'kamikaze_sonde',
            232 => 'Daedalus',
            238 => 'QuatSansDisse',
            256 => 'logistics_drone',
            266 => 'experiment_carrier',
            275 => 'viauldout_shipment',
            280 => 'corsair_corvette',
            651 => 'admin',
            654 => 'class_miner',
            656 => 'class_merchant',
            667 => 'class_corsair',
        ];
        $requirements = [
            137 => [654 => 1],
            141 => [651 => 1],
            204 => [21 => 1],
            226 => [651 => 1],
            232 => [656 => 1],
            238 => [651 => 1],
            266 => [141 => 2],
            275 => [656 => 1],
            280 => [667 => 1],
            654 => [651 => 1],
            656 => [651 => 1],
        ];

        $fleet = \ShowRecordsPage::listedElements([202, 204, 226, 232, 238, 256, 266, 275, 280], $requirements, $resource, [275], [256]);
        $this->assertSame([202, 204, 280], $fleet);

        $research = \ShowRecordsPage::listedElements([137, 141], $requirements, $resource);
        $this->assertSame([], $research);
    }
}
