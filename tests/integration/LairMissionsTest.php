<?php

namespace Risistar\Tests\Integration;

use Config;
use Lairs;
use PlayerUtil;
use ReflectionProperty;
use RuntimeException;
use ShowFleetAjaxPage;
use ShowFleetMissilePage;
use ShowFleetStep3Page;
use stdClass;
use template;

class LairMissionsTest extends FleetDispatchTestCase
{
    private ?string $modules = null;
    private array $lair = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowFleetAjaxPage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowFleetMissilePage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Fixed draws: these tests check exact garrisons and depots.
        self::$db->update('UPDATE %%LAIR_TEMPLATES%% SET size_min = 1, size_max = 1, depot_min = 1, depot_max = 1, mix_spread = 0;');
        $this->modules = Config::get(1)->moduls;
        $this->setCorsairs(true);
        $template = array_values(Lairs::templates(1))[0];
        $home = $GLOBALS['PLANET'];
        for ($position = 1; $position <= Lairs::POSITIONS && empty($this->lair); $position++) {
            if (PlayerUtil::isPositionFree(1, $home['galaxy'], $home['system'], $position)) {
                $id = PlayerUtil::createPlanet($home['galaxy'], $home['system'], $position, 1, $template['owner_id'], 'Lair');
                self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier, der_metal = 1000 WHERE id = :id;',
                    [':tier' => $template['tier'], ':id' => $id]);
                $this->lair = self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
                Lairs::reset($this->lair);
            }
        }
        $this->assertNotEmpty($this->lair, 'No free position next to the home planet.');
        $ships = ['spy_sonde' => 10, 'recycler' => 10, 'interplanetary_misil' => 10, 'silo' => 4];
        self::$db->update('UPDATE %%PLANETS%% SET spy_sonde = 10, recycler = 10, interplanetary_misil = 10, silo = 4 WHERE id = :id;',
            [':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['PLANET'] = $ships + $GLOBALS['PLANET'];
        $GLOBALS['USER']['spio_anz'] = 1;
        $GLOBALS['USER']['impulse_motor_tech'] = 10;
        $GLOBALS['USER']['total_points'] = 0;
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

    private function capture($page): void
    {
        $this->message = null;
        $page->method('printMessage')->willReturnCallback(function ($message) {
            $this->message = $message;
            throw new RuntimeException('page-stopped');
        });
    }

    private function fleets(): int
    {
        return (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%FLEETS%% WHERE fleet_owner = :owner;',
            [':owner' => $GLOBALS['USER']['id']], 'n');
    }

    private function step3(int $mission, array $ships, int $type = 1): bool
    {
        $before = $this->fleets();
        $GLOBALS['_REQUEST'] = ['token' => 'lair-token', 'mission' => $mission, 'metal' => 1, 'staytime' => 1];
        $GLOBALS['_SESSION']['fleet']['lair-token'] = [
            'time' => TIMESTAMP, 'fleet' => $ships, 'fleetRoom' => 5000, 'distance' => 5,
            'targetGalaxy' => $this->lair['galaxy'], 'targetSystem' => $this->lair['system'],
            'targetPlanet' => $this->lair['planet'], 'targetType' => $type, 'fleetGroup' => 0, 'fleetSpeed' => 10,
        ];
        $page = $this->getMockBuilder(ShowFleetStep3Page::class)->disableOriginalConstructor()
            ->onlyMethods(['assign', 'display', 'redirectTo', 'printMessage', 'save'])->getMock();
        $page->method('display')->willThrowException(new RuntimeException('page-stopped'));
        $page->method('redirectTo')->willThrowException(new RuntimeException('page-stopped'));
        $this->capture($page);
        (new ReflectionProperty(ShowFleetStep3Page::class, 'ecoObj'))->setValue($page, new stdClass());
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['gotoside'])->getMock();
        (new ReflectionProperty(ShowFleetStep3Page::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
        $sent = $this->fleets() > $before;
        if (!$sent) {
            $this->assertSame($GLOBALS['LNG']['fl_invalid_mission'], $this->message, "mission $mission");
        }
        return $sent;
    }

    private function quick(int $mission): int
    {
        $response = [];
        $GLOBALS['_REQUEST'] = ['planetID' => $this->lair['id'], 'mission' => $mission];
        $page = $this->page(ShowFleetAjaxPage::class, ['sendJSON']);
        $page->method('sendJSON')->willReturnCallback(function ($data) use (&$response) {
            $response = $data;
            throw new RuntimeException('page-stopped');
        });
        $this->callPage($page, 'show');
        return $response['code'];
    }

    public function testLairsTakeOnlyAttacksAndSpies(): void
    {
        $this->assertTrue($this->step3(1, [202 => 1]));
        $this->assertTrue($this->step3(6, [210 => 1]));
        foreach ([3, 4, 5] as $mission) {
            $this->assertFalse($this->step3($mission, [202 => 1]));
        }
        $this->assertTrue($this->step3(8, [209 => 1], 2));
        $this->assertSame([600, 600], [$this->quick(6), $this->quick(8)]);
    }

    public function testLairsTakeNoMissionWhileTheModuleIsOff(): void
    {
        $this->setCorsairs(false);
        foreach ([1 => [202 => 1], 6 => [210 => 1], 3 => [202 => 1], 5 => [202 => 1]] as $mission => $ships) {
            $this->assertFalse($this->step3($mission, $ships));
        }
        $this->assertSame(619, $this->quick(6));
        // The debris field is not the lair.
        $this->assertTrue($this->step3(8, [209 => 1], 2));
        $this->assertSame(600, $this->quick(8));
    }

    public function testLairsTakeNoMissiles(): void
    {
        $before = $this->fleets();
        $GLOBALS['_REQUEST'] = ['galaxy' => $this->lair['galaxy'], 'system' => $this->lair['system'],
            'planet' => $this->lair['planet'], 'type' => 1, 'SendMI' => 1, 'Target' => 0];
        $page = $this->getMockBuilder(ShowFleetMissilePage::class)->disableOriginalConstructor()
            ->onlyMethods(['printMessage'])->getMock();
        $this->capture($page);
        $this->callPage($page, 'show');
        $this->assertSame($GLOBALS['LNG']['fl_invalid_mission'], $this->message);
        $this->assertSame($before, $this->fleets());
    }
}
