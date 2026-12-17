<?php

namespace Risistar\Tests\Integration;

use RuntimeException;
use ShowInformationPage;

/**
 * Integration tests for sending ships through a jump gate.
 */
class JumpGateAccessTest extends GamePageTestCase
{
    private array $target = [];
    private array $response = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/pages/game/ShowInformationPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = $this->moon($this->createColony($GLOBALS['USER']));
        self::$db->update('UPDATE %%PLANETS%% SET sprungtor = 1, last_jump_time = 0, small_ship_cargo = 0 WHERE id = :id;',
            [':id' => $this->target['id']]);
        self::$db->update('UPDATE %%PLANETS%% SET sprungtor = 0, last_jump_time = 0, small_ship_cargo = 10 WHERE id = :id;',
            [':id' => $GLOBALS['PLANET']['id']]);
        $GLOBALS['PLANET']['sprungtor'] = 0;
        $GLOBALS['PLANET']['last_jump_time'] = 0;
        $GLOBALS['PLANET']['small_ship_cargo'] = 10;
        $GLOBALS['_REQUEST'] = ['jmpto' => $this->target['id'], 'ship' => [202 => 5]];
    }

    public function testPlanetWithoutAGateCannotSendShips(): void
    {
        $this->assertDeniedWithoutChanges();
    }

    public function testMoonWithoutAGateCannotSendShips(): void
    {
        $GLOBALS['PLANET']['planet_type'] = 3;
        $this->assertDeniedWithoutChanges();
    }

    public function testMoonGateSendsShips(): void
    {
        $this->readyOrigin();
        $this->send();
        $this->assertFalse($this->response['error']);
        $this->assertEquals(5, $this->planet($GLOBALS['PLANET']['id'])['small_ship_cargo']);
        $this->assertEquals(5, $this->planet($this->target['id'])['small_ship_cargo']);
        $this->assertEquals(TIMESTAMP, $this->planet($this->target['id'])['last_jump_time']);
    }

    public function testAnotherJumpHasAlreadyUsedTheTargetGate(): void
    {
        self::$db->commit();
        try {
            $this->withStaleSnapshot(
                'UPDATE ' . PLANETS . ' SET last_jump_time = :now WHERE id = :id;',
                [':id' => $this->target['id'], ':now' => TIMESTAMP],
                function () {
                    $this->readyOrigin();
                    $this->send();
                    $this->assertTrue($this->response['error']);
                }
            );
        } finally {
            self::$db->delete('DELETE FROM %%PLANETS%% WHERE id = :moon OR id_luna = :moon;', [':moon' => $this->target['id']]);
        }
    }

    public function testMissingTargetCannotSendShips(): void
    {
        $this->readyOrigin();
        $GLOBALS['_REQUEST']['jmpto'] = 999999;
        $this->assertDeniedWithoutChanges();
    }

    public function testEachMoonRechargesWithItsOwnGateLevel(): void
    {
        // Moon A (origin) has a level 3 gate: 30 min. Moon B (target) has a level 1 gate: 60 min.
        $this->readyOrigin(3);
        $moonA = (int) $GLOBALS['PLANET']['id'];
        $moonB = (int) $this->target['id'];

        $this->send();
        $this->assertFalse($this->response['error']);
        $this->assertEquals(TIMESTAMP, $this->planet($moonA)['last_jump_time']);
        $this->assertEquals(TIMESTAMP, $this->planet($moonB)['last_jump_time']);

        // 30 minutes later: moon A is ready again, moon B still needs 30 minutes.
        $this->jumpedSecondsAgo($moonA, $moonB, 1800);
        $this->assertLessThanOrEqual(TIMESTAMP,
            ShowInformationPage::getNextJumpWaitTime($this->planet($moonA)['last_jump_time'], 3));
        $this->assertSame(TIMESTAMP + 1800,
            ShowInformationPage::getNextJumpWaitTime($this->planet($moonB)['last_jump_time'], 1));

        // A -> B: A passes its own check, B refuses as the target.
        $this->send();
        $this->assertTrue($this->response['error']);

        // B -> A: B refuses as the origin.
        $GLOBALS['PLANET'] = $this->planet($moonB);
        $GLOBALS['_REQUEST'] = ['jmpto' => $moonA, 'ship' => [202 => 1]];
        $this->send();
        $this->assertTrue($this->response['error']);
        $this->assertEquals(5, $this->planet($moonA)['small_ship_cargo'], 'no ship jumped while a gate recharges');

        // 60 minutes after the first jump, B is ready too and A -> B works again.
        $this->jumpedSecondsAgo($moonA, $moonB, 3600);
        $GLOBALS['PLANET'] = $this->planet($moonA);
        $GLOBALS['_REQUEST'] = ['jmpto' => $moonB, 'ship' => [202 => 1]];
        $this->send();
        $this->assertFalse($this->response['error']);
        $this->assertEquals(4, $this->planet($moonA)['small_ship_cargo']);
        $this->assertEquals(6, $this->planet($moonB)['small_ship_cargo']);
    }

    private function readyOrigin(int $level = 1): void
    {
        $GLOBALS['PLANET'] = $this->moon($GLOBALS['PLANET']);
        $GLOBALS['PLANET']['sprungtor'] = $level;
        $GLOBALS['PLANET']['last_jump_time'] = 0;
        $GLOBALS['PLANET']['small_ship_cargo'] = 10;
        self::$db->update('UPDATE %%PLANETS%% SET sprungtor = :level, last_jump_time = 0, small_ship_cargo = 10 WHERE id = :id;',
            [':level' => $level, ':id' => $GLOBALS['PLANET']['id']]);
    }

    private function moon(array $planet): array
    {
        $id = $planet['id_luna'] ?: \PlayerUtil::createMoon($planet['universe'], $planet['galaxy'], $planet['system'],
            $planet['planet'], $planet['id_owner'], 20);
        return $this->planet($id);
    }

    /**
     * Moves the last jump of both moons back in time, as if the jump happened $seconds ago.
     */
    private function jumpedSecondsAgo(int $moonA, int $moonB, int $seconds): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET last_jump_time = :time WHERE id IN (:a, :b);',
            [':time' => TIMESTAMP - $seconds, ':a' => $moonA, ':b' => $moonB]);
        $GLOBALS['PLANET'] = $this->planet((int) $GLOBALS['PLANET']['id']);
    }

    private function assertDeniedWithoutChanges(): void
    {
        $before = self::$db->select('SELECT * FROM %%PLANETS%% ORDER BY id;');
        $this->send();
        $this->assertTrue($this->response['error']);
        $this->assertSame($before, self::$db->select('SELECT * FROM %%PLANETS%% ORDER BY id;'));
    }

    private function planet(int $id): array
    {
        return self::$db->selectSingle('SELECT * FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]);
    }

    private function send(): void
    {
        $page = $this->page(ShowInformationPage::class, ['sendJSON']);
        $page->method('sendJSON')->willReturnCallback(function ($data) {
            $this->response = $data;
            throw new RuntimeException('page-stopped');
        });
        $this->callPage($page, 'sendFleet');
    }
}
