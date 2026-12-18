<?php

namespace Risistar\Tests\Unit;

/**
 * Lair garrison editor: only flyable ships are offered. The Solar Satellite (212)
 * and the five orbital stations (227-231) are left out unless a doctrine already
 * holds some of them.
 */
class LairsVisibleShipsTest extends UnitTestCase
{
    private const ORBITAL = [212, 227, 228, 229, 230, 231];

    private $savedReslist;
    private $savedUser;
    private $savedDatabase;

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
        $GLOBALS['USER'] = ['authlevel' => AUTH_ADM];
        require_once self::rootPath() . 'includes/classes/Lairs.class.php';
        require_once self::rootPath() . 'includes/pages/adm/ShowLairsPage.php';
        require_once self::rootPath() . 'includes/classes/Database.class.php';
    }

    protected function setUp(): void
    {
        $this->savedReslist = $GLOBALS['reslist'] ?? null;
        $this->savedUser = $GLOBALS['USER'] ?? null;
        $GLOBALS['USER'] = ['authlevel' => AUTH_ADM];
        $GLOBALS['reslist'] = ['fleet' => [202, 203, 204, 212, 227, 228, 229, 230, 231, 207]];
        // The techtree filter reads the drone and container ship classes from the database: none here.
        $instance = new \ReflectionProperty(\Database::class, 'instance');
        $this->savedDatabase = $instance->getValue();
        $db = $this->getMockBuilder(\Database::class)->disableOriginalConstructor()->onlyMethods(['select'])->getMock();
        $db->method('select')->willReturn([]);
        $instance->setValue(null, $db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['reslist'] = $this->savedReslist;
        $GLOBALS['USER'] = $this->savedUser;
        (new \ReflectionProperty(\Database::class, 'instance'))->setValue(null, $this->savedDatabase);
    }

    public function testOrbitalUnitsAreNotOfferedInAnEmptyGarrison(): void
    {
        $ships = lairsVisibleShips(['doctrines' => []]);

        foreach (self::ORBITAL as $id) {
            $this->assertNotContains($id, $ships, "orbital unit $id must not be offered");
        }
        foreach ([202, 203, 204, 207] as $id) {
            $this->assertContains($id, $ships, "flyable ship $id must stay offered");
        }

        // A satellite already in a garrison stays editable; a zero quantity does not keep a station visible.
        $ships = lairsVisibleShips(['doctrines' => [
            ['garrison' => [204 => 40, 212 => 5]],
            ['garrison' => [228 => 0]],
        ]]);
        $this->assertContains(212, $ships);
        $this->assertNotContains(228, $ships);
        $this->assertNotContains(227, $ships);
        $this->assertContains(204, $ships);
    }
}
