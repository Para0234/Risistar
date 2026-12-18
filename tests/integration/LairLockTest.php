<?php

namespace Risistar\Tests\Integration;

use Lairs;
use MissionCaseAttack;
use PDO;

/**
 * A second connection must see the lair, so the test commits it and restores the planet itself.
 */
class LairLockTest extends IntegrationTestCase
{
    public function testAFightOnALairWaitsForItsLockBeforeReadingThePlanet(): void
    {
        $this->requireDatabase();
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseAttack.class.php';
        $planet = self::$db->selectSingle('SELECT id FROM %%PLANETS%% WHERE planet_type = 1 AND id_owner > 0 ORDER BY id DESC LIMIT 1;');
        $handle = self::$db->getHandle();
        $timeout = $handle->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
        $database = [];
        require DATABASE_CONFIG_FILE;
        $other = new PDO("mysql:host={$database['host']};port={$database['port']};dbname={$database['databasename']}",
            $database['user'], $database['userpw'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        self::$db->update('UPDATE %%PLANETS%% SET lair_tier = :tier WHERE id = :id;',
            [':tier' => array_key_first(Lairs::templates(1)), ':id' => $planet['id']]);
        try {
            $other->beginTransaction();
            $other->query('SELECT id FROM ' . PLANETS . ' WHERE id = ' . (int) $planet['id'] . ' FOR UPDATE;');
            $handle->exec('SET SESSION innodb_lock_wait_timeout = 1');
            $depth = self::$db->getTransactionDepth();
            self::$db->beginTransaction();
            try {
                (new MissionCaseAttack(['fleet_id' => 0, 'fleet_universe' => 1, 'fleet_end_id' => $planet['id']]))->TargetEvent();
                $this->fail('The fight did not wait for the lair.');
            } catch (\Exception $e) {
                $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
                $this->assertContains('lockPlanet', array_column($e->getTrace(), 'function'));
            } finally {
                // the fight opens its own savepoint too: undo every level, as the fleet handler does
                while (self::$db->getTransactionDepth() > $depth) {
                    self::$db->rollBack();
                }
            }
        } finally {
            $other->rollBack();
            $handle->exec('SET SESSION innodb_lock_wait_timeout = ' . (int) $timeout);
            self::$db->update('UPDATE %%PLANETS%% SET lair_tier = 0 WHERE id = :id;', [':id' => $planet['id']]);
        }
    }
}
