<?php

namespace Risistar\Tests\Integration;

use Config;
use PlayerUtil;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Session;
use ShowFleetAjaxPage;
use ShowFleetMissilePage;
use ShowFleetStep3Page;
use ShowGalaxyPage;
use statbuilder;
use stdClass;
use template;

/**
 * The stat builder replaces the statistics table, which commits, so the class marks its Corsair and
 * restores it outside the rolled back transaction of each test.
 */
class CorsairStatsTest extends GamePageTestCase
{
    protected const PLAYERS = 3;

    private array $corsair = [];
    private array $player = [];
    private array $response = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$db === null || empty(self::$classPlayers[static::class])) {
            return;
        }
        foreach (['class.statbuilder.php', 'class.GalaxyRows.php'] as $file) {
            require_once self::rootPath() . 'includes/classes/' . $file;
        }
        foreach (['ShowFleetStep3Page', 'ShowFleetAjaxPage', 'ShowFleetMissilePage', 'ShowGalaxyPage'] as $page) {
            require_once self::rootPath() . 'includes/pages/game/' . $page . '.class.php';
        }
        // The first player of the class is the Corsair.
        self::$db->update('UPDATE %%USERS%% SET is_corsair = 1, onlinetime = :now WHERE id = :id;',
            [':now' => TIMESTAMP, ':id' => self::$classPlayers[static::class][0]]);
        // The third is the Corsair account (Onchbot): a non-player character with the Corsair class.
        self::$db->update('UPDATE %%USERS%% SET is_corsair = 1, class_corsair = 1 WHERE id = :id;',
            [':id' => self::$classPlayers[static::class][2]]);
        (new statbuilder())->MakeStats();
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        if (self::$db !== null) {
            (new statbuilder())->MakeStats();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        [$this->corsair, $this->player] = $this->players(2);
        $this->assertEquals(1, $this->corsair['is_corsair']);
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        $GLOBALS['reslist']['ressources'] = [901, 902, 903, 911, 921];
        $GLOBALS['reslist']['resstype'] = [1 => [901, 902, 903], 2 => [911], 3 => [921]];
        $modules = array_pad(explode(';', Config::get(1)->moduls), MODULE_AMOUNT, 1);
        $this->assertEquals(1, $modules[MODULE_CORSAIRS]);
    }

    public function testTheLairAccountIsLeftOutOfTheRankingAndNoCorsairCountsAsAPlayer(): void
    {
        $this->assertFalse(self::$db->selectSingle('SELECT id_owner FROM %%STATPOINTS%% WHERE id_owner = :id AND stat_type = 1;',
            [':id' => $this->corsair['id']]));
        // Only ranked players count: no Corsair account, no account the ranking lists without points.
        $players = count(array_filter(self::$db->select('SELECT authlevel, bana, class_corsair FROM %%USERS%% WHERE universe = 1 AND is_corsair = 0;'),
            fn ($user) => !statbuilder::unranked($user)));
        // Every account but the lair one is listed: ranked players, then the unranked ones.
        $listed = self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%USERS%% WHERE universe = 1 AND (is_corsair = 0 OR class_corsair = 1);', [], 'n');
        $this->assertEquals($players, self::$db->selectSingle('SELECT users_amount FROM %%CONFIG%% WHERE uni = 1;', [], 'users_amount'));
        $ranks = self::$db->select('SELECT total_rank FROM %%STATPOINTS%% WHERE universe = 1 AND stat_type = 1 ORDER BY total_rank;');
        $this->assertEquals(range(1, $listed), array_column($ranks, 'total_rank'));
    }

    public function testTheCorsairAccountIsListedAfterRankedPlayersWithoutPointsAndCountsAsNoPlayer(): void
    {
        $onchbot = self::$classPlayers[static::class][2];
        $row = self::$db->selectSingle('SELECT total_points, total_rank FROM %%STATPOINTS%% WHERE id_owner = :id AND stat_type = 1;',
            [':id' => $onchbot]);
        $this->assertNotFalse($row, 'the Corsair account is in the ranking');
        $this->assertEquals(0, $row['total_points']);
        $players = self::$db->selectSingle('SELECT users_amount FROM %%CONFIG%% WHERE uni = 1;', [], 'users_amount');
        $this->assertGreaterThan($players, $row['total_rank']);
    }

    public function testCorsairCanOpenTheGalaxy(): void
    {
        $this->act($this->corsair);
        $page = $this->page(ShowGalaxyPage::class);
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['loadscript'])->getMock();
        (new ReflectionProperty(ShowGalaxyPage::class, 'tplObj'))->setValue($page, $tpl);
        $session = new ReflectionProperty(Session::class, 'obj');
        $previous = $session->getValue();
        $session->setValue(null, (new ReflectionClass(Session::class))->newInstanceWithoutConstructor());
        try {
            $this->callPage($page, 'show');
        } finally {
            $session->setValue(null, $previous);
        }
        $this->assertNotEmpty($this->assigned['GalaxyRows']);
    }

    public function testCorsairCanAttackSpyAndFireMissiles(): void
    {
        $this->assertMissionsWork($this->corsair, $this->player);
    }

    public function testCorsairCanBeTargeted(): void
    {
        $this->assertMissionsWork($this->player, $this->corsair);
    }

    private function assertMissionsWork(array $sender, array $receiver): void
    {
        $this->act($sender);
        $target = $this->nearbyPlanet($receiver);

        $this->attack($target);
        $this->assertLatestMission($sender, 1, $target);

        $this->response = [];
        $GLOBALS['_REQUEST'] = ['planetID' => $target['id'], 'mission' => 6];
        $page = $this->page(ShowFleetAjaxPage::class, ['sendJSON']);
        $page->method('sendJSON')->willReturnCallback(function ($data) {
            $this->response = $data;
            throw new RuntimeException('page-stopped');
        });
        $this->callPage($page, 'show');
        $this->assertEquals(600, $this->response['code'], $this->response['mess'] ?? '');
        $this->assertLatestMission($sender, 6, $target);

        $GLOBALS['_REQUEST'] = ['galaxy' => $target['galaxy'], 'system' => $target['system'], 'planet' => $target['planet'],
            'type' => 1, 'SendMI' => 1, 'Target' => 0];
        $this->callPage($this->page(ShowFleetMissilePage::class), 'show');
        $this->assertLatestMission($sender, 10, $target);
    }

    private function act(array $user): void
    {
        $this->setUser($user);
        $GLOBALS['USER']['factor'] = ['ShipStorage' => 0, 'FlyTime' => 0, 'FleetSlots' => 10];
        $GLOBALS['USER']['PLANETS'] = [$GLOBALS['PLANET']];
        $GLOBALS['USER']['spio_anz'] = 1;
        $GLOBALS['USER']['impulse_motor_tech'] = 10;
        $ships = ['small_ship_cargo' => 10, 'spy_sonde' => 10, 'interplanetary_misil' => 10, 'silo' => 4, 'deuterium' => 1000000];
        self::$db->update('UPDATE %%PLANETS%% SET small_ship_cargo = 10, spy_sonde = 10, interplanetary_misil = 10, silo = 4, deuterium = 1000000 WHERE id = :id;',
            [':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['PLANET'] = $ships + $GLOBALS['PLANET'];
    }

    /**
     * A new planet of $receiver in the system of the current planet, so missiles reach it.
     */
    private function nearbyPlanet(array $receiver): array
    {
        $home = $GLOBALS['PLANET'];
        for ($position = 1; $position <= Config::get(1)->max_planets; $position++) {
            if (PlayerUtil::isPositionFree(1, $home['galaxy'], $home['system'], $position)) {
                $id = PlayerUtil::createPlanet($home['galaxy'], $home['system'], $position, 1, $receiver['id'], 'Target');
                return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
            }
        }
        $this->fail('No free position next to the home planet.');
    }

    private function attack(array $target): void
    {
        $GLOBALS['_REQUEST'] = ['token' => 'stats-token', 'mission' => 1];
        $GLOBALS['_SESSION']['fleet']['stats-token'] = [
            'time' => TIMESTAMP, 'fleet' => [202 => 1], 'fleetRoom' => 5000, 'distance' => 5,
            'targetGalaxy' => $target['galaxy'], 'targetSystem' => $target['system'],
            'targetPlanet' => $target['planet'], 'targetType' => 1, 'fleetGroup' => 0, 'fleetSpeed' => 10,
        ];
        $page = $this->page(ShowFleetStep3Page::class, ['save']);
        (new ReflectionProperty(ShowFleetStep3Page::class, 'ecoObj'))->setValue($page, new stdClass());
        $tpl = $this->getMockBuilder(template::class)->disableOriginalConstructor()->onlyMethods(['gotoside'])->getMock();
        (new ReflectionProperty(ShowFleetStep3Page::class, 'tplObj'))->setValue($page, $tpl);
        $this->callPage($page, 'show');
    }

    private function assertLatestMission(array $sender, int $mission, array $target): void
    {
        $fleet = self::$db->selectSingle('SELECT * FROM %%FLEETS%% WHERE fleet_owner = :owner ORDER BY fleet_id DESC LIMIT 1;',
            [':owner' => $sender['id']]);
        $this->assertNotFalse($fleet);
        $this->assertEquals([$mission, $target['id']], [$fleet['fleet_mission'], $fleet['fleet_end_id']]);
    }
}
