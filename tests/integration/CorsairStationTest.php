<?php

namespace Risistar\Tests\Integration;

use Config;
use Lairs;
use MissionCaseStay;
use PlayerUtil;
use ReflectionProperty;
use RuntimeException;
use ShowFleetStep3Page;
use stdClass;
use template;

/**
 * Integration tests for stationing fleets on another player's planet.
 */
class CorsairStationTest extends FleetDispatchTestCase
{
    private ?string $modules = null;
    private array $buyer = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseStay.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = Config::get(1)->moduls;
        $this->setCorsairs(true);
        $buyer = $this->players(2)[1];
        self::$db->update('UPDATE %%USERS%% SET urlaubs_modus = 0 WHERE id = :id;', [':id' => $buyer['id']]);
        $this->buyer = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $buyer['id_planet']]);
        self::$db->update('UPDATE %%PLANETS%% SET corsair_corvette = 10 WHERE id = :id;', [':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['PLANET']['corsair_corvette'] = 10;
        $GLOBALS['USER']['impulse_motor_tech'] = 10;
        $this->setClass(0, 0);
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

    private function setClass(int $corsair, int $merchant): void
    {
        self::$db->update('UPDATE %%USERS%% SET class_corsair = :corsair, class_merchant = :merchant WHERE id = :id;',
            [':corsair' => $corsair, ':merchant' => $merchant, ':id' => $GLOBALS['USER']['id']]);
        $GLOBALS['USER']['class_corsair'] = $corsair;
        $GLOBALS['USER']['class_merchant'] = $merchant;
    }

    private function fleets(): int
    {
        return (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%FLEETS%% WHERE fleet_owner = :owner;',
            [':owner' => $GLOBALS['USER']['id']], 'n');
    }

    private function station(array $ships, ?array $target = null): bool
    {
        $target = $target ?? $this->buyer;
        $before = $this->fleets();
        $GLOBALS['_REQUEST'] = ['token' => 'station-token', 'mission' => 4, 'metal' => 100];
        $GLOBALS['_SESSION']['fleet']['station-token'] = [
            'time' => TIMESTAMP, 'fleet' => $ships, 'fleetRoom' => 5000, 'distance' => 5,
            'targetGalaxy' => $target['galaxy'], 'targetSystem' => $target['system'],
            'targetPlanet' => $target['planet'], 'targetType' => 1, 'fleetGroup' => 0, 'fleetSpeed' => 10,
        ];
        $page = $this->getMockBuilder(ShowFleetStep3Page::class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'redirectTo', 'printMessage', 'save'])->getMock();
        $page->method('display')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('redirectTo')->willThrowException(new RuntimeException('page-stopped'));
        $this->message = null;
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
        (new ReflectionProperty(ShowFleetStep3Page::class, 'ecoObj'))->setValue($page, new stdClass());
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['gotoside'])->getMock();
        (new ReflectionProperty(ShowFleetStep3Page::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
        $sent = $this->fleets() > $before;
        if (!$sent) {
            $this->assertSame($GLOBALS['LNG']['fl_invalid_mission'], $this->message);
        }
        return $sent;
    }

    private function planet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    public function testCorsairSellsCorvettesToAnotherPlayer(): void
    {
        $this->setClass(1, 0);

        $this->assertTrue($this->station([280 => 3]));

        $fleet = $this->latestFleet();
        $this->assertSame(4, (int) $fleet['fleet_mission']);
        $this->assertSame((int) $this->buyer['id_owner'], (int) $fleet['fleet_target_owner']);
        $this->assertEquals(7, $this->planet($GLOBALS['PLANET']['id'])['corsair_corvette']);

        (new MissionCaseStay($fleet))->TargetEvent();

        $buyer = $this->planet($this->buyer['id']);
        $this->assertSame((int) $this->buyer['id_owner'], (int) $buyer['id_owner']);
        $this->assertEquals($this->buyer['corsair_corvette'] + 3, $buyer['corsair_corvette']);
        $this->assertEquals($this->buyer['metal'] + 100, $buyer['metal']);
        $this->assertEmpty(self::$db->selectSingle('SELECT fleet_id FROM %%FLEETS%% WHERE fleet_id = :id;',
            [':id' => $fleet['fleet_id']]));
        // The buyer and the Corsair each get their own line under Stationnement.
        foreach ([(int) $this->buyer['id_owner'], (int) $GLOBALS['USER']['id']] as $owner) {
            $this->assertSame([['kind' => \MessageKind::STAY]], self::$db->select(
                'SELECT message_kind AS kind FROM %%MESSAGES%% WHERE message_owner = :owner AND message_type = 5;', [':owner' => $owner]));
        }
    }

    public function testCorsairCannotHandOverOtherShips(): void
    {
        $this->setClass(1, 0);

        $this->assertFalse($this->station([280 => 1, 202 => 1]));
        $this->assertFalse($this->station([202 => 1]));
        // Their own planets still take any fleet.
        $this->assertTrue($this->station([202 => 1], $this->target));
    }

    public function testCorsairSaleNeedsTheCorsairsModule(): void
    {
        $this->setClass(1, 0);
        $this->setCorsairs(false);

        $this->assertFalse($this->station([280 => 1]));
    }

    public function testOtherClassesCannotStationOnAnotherPlayer(): void
    {
        $this->assertFalse($this->station([280 => 1]));
        $this->assertFalse($this->station([202 => 1]));
    }

    public function testMerchantStationsAnyFleetOnAnotherPlayer(): void
    {
        $this->setClass(0, 1);

        $this->assertTrue($this->station([202 => 1]));
        $this->assertTrue($this->station([280 => 1, 202 => 1]));
    }

    public function testCorsairCannotSellCorvettesToALair(): void
    {
        $this->setClass(1, 0);
        $template = array_values(Lairs::templates(1))[0];
        $home = $GLOBALS['PLANET'];
        $lair = [];
        for ($position = 1; $position <= Lairs::POSITIONS && empty($lair); $position++) {
            if (PlayerUtil::isPositionFree(1, $home['galaxy'], $home['system'], $position)) {
                $id = PlayerUtil::createPlanet($home['galaxy'], $home['system'], $position, 1, $template['owner_id'], 'Lair');
                self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier WHERE id = :id;',
                    [':tier' => $template['tier'], ':id' => $id]);
                $lair = $this->planet($id);
            }
        }
        $this->assertNotEmpty($lair, 'No free position next to the home planet.');

        $this->assertFalse($this->station([280 => 1], $lair));
    }

    public function testExistingCorvettesStillFlyWhileTheModuleIsOff(): void
    {
        $this->setCorsairs(false);
        $GLOBALS['_SESSION']['fleet']['dispatch-token']['fleet'] = [280 => 1];
        $this->sendFleet();

        $this->assertSame('280,1', $this->latestFleet()['fleet_array']);
        $this->assertEquals(9, $this->planet($GLOBALS['PLANET']['id'])['corsair_corvette']);
    }
}
