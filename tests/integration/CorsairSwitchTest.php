<?php

namespace Risistar\Tests\Integration;

use BuildFunctions;
use Config;
use Corsairs;
use Database_BC;
use FleetFunctions;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use Session;
use ShowShipyardPage;
use ShowTechtreePage;
use Universe;

class CorsairSwitchTest extends GamePageTestCase
{
    private ?string $modules = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/pages/game/ShowShipyardPage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowTechtreePage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = Config::get(1)->moduls;
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
    }

    protected function tearDown(): void
    {
        Config::get(1)->moduls = $this->modules;
        parent::tearDown();
    }

    private function setCorsairs(bool $enabled): void
    {
        $modules = array_pad(explode(';', $this->modules), MODULE_AMOUNT, 1);
        $modules[MODULE_CORSAIRS] = (int) $enabled;
        Config::get(1)->moduls = implode(';', $modules);
    }

    public function testSwitchIgnoresTheStaffBypass(): void
    {
        $GLOBALS['USER']['authlevel'] = AUTH_ADM;
        $this->setCorsairs(false);
        $this->assertTrue(isModuleAvailable(MODULE_CORSAIRS));
        $this->assertFalse(Corsairs::enabled());
        $this->setCorsairs(true);
        $this->assertTrue(Corsairs::enabled(1));
    }

    public function testMissingFlagCountsAsOn(): void
    {
        Config::get(1)->moduls = implode(';', array_fill(0, MODULE_CORSAIRS, 1));
        $this->assertTrue(Corsairs::enabled());
    }

    public function testStaffCannotGrantCorsairWhileOff(): void
    {
        global $USER, $LNG;
        $USER['authlevel'] = AUTH_ADM;
        require_once self::rootPath() . 'includes/pages/adm/ShowAccountEditorPage.php';
        require_once self::rootPath() . 'includes/classes/class.Log.php';
        $LNG->includeData(['ADMIN']);
        $id = (int) $USER['id'];
        $database = $GLOBALS['DATABASE'] ?? null;
        $db = $GLOBALS['DATABASE'] = new Database_BC();
        $session = new ReflectionProperty(Session::class, 'obj');
        $previousSession = $session->getValue();
        $universe = new ReflectionProperty(Universe::class, 'emulatedUniverse');
        $previousUniverse = $universe->getValue();
        $officer = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $officer->userId = 1;
        $session->setValue(null, $officer);
        $universe->setValue(null, $USER['universe']);
        $db->begin_transaction();
        try {
            $classes = "SELECT class_corsair FROM ".USERS." WHERE id = ".$id;
            $this->setCorsairs(false);
            $_REQUEST = ['class_corsair' => 1];
            $this->assertSame($LNG['ad_corsairs_disabled'], editAccountOfficers($id, true));
            $this->assertEquals(0, $db->getFirstCell($classes));

            $db->query("UPDATE ".USERS." SET class_corsair = 1 WHERE id = ".$id);
            $this->assertSame($LNG['ad_delete_offi_success'], editAccountOfficers($id, false));
            $this->assertEquals(0, $db->getFirstCell($classes));

            $this->setCorsairs(true);
            $this->assertSame($LNG['ad_add_offi_success'], editAccountOfficers($id, true));
            $this->assertEquals(1, $db->getFirstCell($classes));
        } finally {
            $db->rollback();
            $session->setValue(null, $previousSession);
            $universe->setValue(null, $previousUniverse);
            $GLOBALS['DATABASE'] = $database;
        }
    }

    public function testCorvetteIsHiddenAndCannotBeBuiltWhileOff(): void
    {
        global $USER, $PLANET, $resource;
        $USER['class_corsair'] = 1;
        $PLANET[$resource[21]] = 5;
        $USER[$resource[117]] = 4;
        $USER[$resource[120]] = 6;
        foreach (['metal', 'crystal', 'deuterium'] as $field) {
            $PLANET[$field] = 1e9;
        }
        $PLANET['b_hangar_id'] = '';

        $this->setCorsairs(false);
        $this->assertFalse(BuildFunctions::isTechnologieAccessible($USER, $PLANET, 280));
        $this->build([280 => 1]);
        $this->assertSame('', $PLANET['b_hangar_id']);
        $tree = $this->techTree();
        $this->assertArrayNotHasKey(280, $tree);
        $this->assertArrayNotHasKey(667, $tree);
        $this->assertArrayHasKey(204, $tree);

        $this->setCorsairs(true);
        $this->assertTrue(BuildFunctions::isTechnologieAccessible($USER, $PLANET, 280));
        $this->build([280 => 1]);
        $this->assertEquals([[280, 1]], unserialize($PLANET['b_hangar_id']));
        $tree = $this->techTree();
        $this->assertArrayHasKey(280, $tree);
        $this->assertArrayHasKey(667, $tree);
    }

    public function testFuelBonusNeedsTheSwitch(): void
    {
        $user = ['class_corsair' => 1, 'universe' => 1, 'factor' => ['FlyTime' => 0]] + $GLOBALS['USER'];
        $plain = ['class_corsair' => 0] + $user;
        $fuel = fn ($player) => FleetFunctions::GetFleetConsumption([204 => 100], 3600, 5000, $player, 1);

        $this->setCorsairs(false);
        $this->assertFalse(FleetFunctions::hasCorsairFuelBonus($user));
        $this->assertSame($fuel($plain), $fuel($user));

        $this->setCorsairs(true);
        $this->assertTrue(FleetFunctions::hasCorsairFuelBonus($user));
        $this->assertEquals(ceil($fuel($plain) * 55 / 100), $fuel($user));
        // The two reductions add up: Ravitailleur 5 and Corsair burn 5 % of the deuterium.
        $supplier = [$GLOBALS['resource'][\ClassAbilities::SUPPLIER] ?? \ClassAbilities::COLUMNS[\ClassAbilities::SUPPLIER] => 5];
        $this->assertEquals(ceil($fuel($plain) * 5 / 100), $fuel($supplier + $user));
    }

    private function build(array $ships): void
    {
        $page = (new ReflectionClass(ShowShipyardPage::class))->newInstanceWithoutConstructor();
        (new ReflectionMethod(ShowShipyardPage::class, 'BuildAuftr'))->invoke($page, $ships);
    }

    private function techTree(): array
    {
        $this->assigned = [];
        $this->callPage($this->page(ShowTechtreePage::class), 'show');
        return $this->assigned['TechTreeList'];
    }
}
