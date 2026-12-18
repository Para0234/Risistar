<?php

namespace Risistar\Tests\Integration;

use ReflectionClass;
use Session;

/**
 * Integration tests for what a game request loads at start (tests/fixtures/game-start.php, in its own process).
 */
class GameStartTest extends IntegrationTestCase
{
    private array $user = [];
    private array $planets = [];
    private string $sessionId = '';
    /** @var string[] */
    private array $sessionIds = [];

    protected function setUp(): void
    {
        // A player with its home planet and one colony, deleted after the test.
        [$this->user, $this->planets] = $this->createPlayer(2);
    }

    protected function tearDown(): void
    {
        foreach ($this->sessionIds as $id) {
            self::$db->delete('DELETE FROM %%SESSION%% WHERE sessionID = :id;', [':id' => $id]);
            @unlink(CACHE_PATH . 'sessions/sess_' . $id);
        }
    }

    public function testExpiredBanIsLifted(): void
    {
        $this->setBan(TIMESTAMP - 1);

        $this->assertSame(0, (int) $this->startRequest($this->planets[0]['id'])['bana']);
        $this->assertEquals(0, $this->savedUser()['bana']);
    }

    public function testRunningBanIsKept(): void
    {
        $this->setBan(TIMESTAMP + 3600);

        $this->assertSame(1, (int) $this->startRequest($this->planets[0]['id'])['bana']);
        $this->assertEquals(1, $this->savedUser()['bana']);
    }

    public function testAbandonedPlanetIsNotLoadedFromTheSession(): void
    {
        $this->abandon($this->planets[1]['id']);

        $loaded = $this->startRequest($this->planets[1]['id']);
        $this->assertEquals($this->user['id_planet'], $loaded['planet']);
        require_once self::rootPath() . 'includes/classes/PlayerPlacement.class.php';
        $this->assertEquals(min(\Config::get(1)->max_planets, \PlayerPlacement::HOME_POSITION), $loaded['position']);
    }

    public function testAbandonedPlanetCannotBeSelected(): void
    {
        $this->assertEquals($this->planets[1]['id'], $this->startRequest($this->user['id_planet'], $this->planets[1]['id'])['planet'],
            'the colony can be selected before it is abandoned');
        $this->abandon($this->planets[1]['id']);

        $this->assertNotEquals($this->planets[1]['id'], $this->startRequest($this->user['id_planet'], $this->planets[1]['id'])['planet']);
    }

    public function testFleetDepositRace(): void
    {
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseStay.class.php';
        $id = (int) $this->planets[0]['id'];
        self::$db->update('UPDATE %%PLANETS%% SET metal = 1000, small_ship_cargo = 10 WHERE id = :id;', [':id' => $id]);
        $fleet = new \MissionCaseStay(['fleet_id' => 0, 'fleet_owner' => $this->user['id'], 'fleet_universe' => 1,
            'fleet_mission' => 4, 'fleet_array' => '202,4', 'fleet_end_id' => $id, 'fleet_resource_metal' => 500000,
            'fleet_resource_crystal' => 0, 'fleet_resource_deuterium' => 0, 'fleet_resource_darkmatter' => 0]);
        $pdo = self::$db->getHandle();
        $timeout = (int) $pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
        $page = proc_open([...$this->requestCommand($id), '0', 'deposit'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        try {
            $this->assertSame($id, (int) fgets($pipes[1]));
            // A deposit between the page's read and save would be overwritten by the stale save.
            self::$db->beginTransaction();
            try {
                $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
                $fleet->RestoreFleet(false);
                $this->fail('The page did not lock the planet.');
            } catch (\Exception $error) {
                $this->assertInstanceOf(\PDOException::class, $error->getPrevious());
                $this->assertSame(1205, $error->getPrevious()->errorInfo[1]);
                $this->assertContains('lockPlanet', array_column($error->getTrace(), 'function'));
            } finally {
                self::$db->rollBack();
                $pdo->exec('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
            }
        } finally {
            fclose($pipes[0]);
            $result = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $status = proc_close($page);
        }
        $this->assertSame(0, $status);
        $this->assertEquals($id, json_decode($result, true)['planet']);
        self::$db->beginTransaction();
        try {
            $fleet->RestoreFleet(false);
            $this->assertEquals(['metal' => 501000, 'small_ship_cargo' => 14], self::$db->selectSingle(
                'SELECT metal, small_ship_cargo FROM %%PLANETS%% WHERE id = :id;', [':id' => $id]));
        } finally {
            self::$db->rollBack();
        }
    }

    private function requestCommand(int $planetId): array
    {
        $this->sessionId = 'test' . bin2hex(random_bytes(12));
        $this->sessionIds[] = $this->sessionId;
        $session = (new ReflectionClass(Session::class))->newInstanceWithoutConstructor();
        $session->userId = $this->user['id'];
        $session->planetId = $planetId;
        $session->sessionId = $this->sessionId;
        $session->lastActivity = time();
        @mkdir(CACHE_PATH . 'sessions', 0770, true);
        file_put_contents(CACHE_PATH . 'sessions/sess_' . $this->sessionId, 'obj|' . serialize(serialize($session)));
        self::$db->replace('REPLACE INTO %%SESSION%% (sessionID, userID, lastonline, created, userIP) VALUES (:id, :user, :time, :time, :ip);',
            [':id' => $this->sessionId, ':user' => $this->user['id'], ':time' => time(), ':ip' => '127.0.0.1']);

        return [PHP_BINARY, self::rootPath() . 'tests/fixtures/game-start.php', $this->sessionId];
    }

    private function startRequest(int $planetId, ?int $selected = null): array
    {
        $command = $this->requestCommand($planetId);
        if ($selected !== null) {
            $command[] = (string) $selected;
        }
        $output = shell_exec(implode(' ', array_map('escapeshellarg', $command)));
        $result = json_decode(trim((string) $output), true);
        $this->assertIsArray($result, 'Unexpected output: ' . $output);
        return $result;
    }

    private function setBan(int $until): void
    {
        self::$db->update('UPDATE %%USERS%% SET bana = 1, banaday = :until WHERE id = :id;', [':until' => $until, ':id' => $this->user['id']]);
    }

    private function abandon(int $planetId): void
    {
        self::$db->update('UPDATE %%PLANETS%% SET destruyed = :time WHERE id = :id;', [':time' => TIMESTAMP + 86400, ':id' => $planetId]);
    }

    private function savedUser(): array
    {
        return self::$db->selectSingle('SELECT bana, banaday FROM %%USERS%% WHERE id = :id;', [':id' => $this->user['id']]);
    }
}
