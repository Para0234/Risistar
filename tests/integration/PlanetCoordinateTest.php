<?php

namespace Risistar\Tests\Integration;

use PDO;
use PlayerUtil;

class PlanetCoordinateTest extends IntegrationTestCase
{
    public function testSecondClaimReturnsOccupiedUntilTheAbandonedPlanetIsRemoved(): void
    {
        $this->requireDatabase();
        require DATABASE_CONFIG_FILE;
        $writer = new PDO("mysql:host={$database['host']};port={$database['port']};dbname={$database['databasename']}",
            $database['user'], $database['userpw'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $table = $database['tableprefix'] . 'planets';
        $where = 'universe = 1 AND galaxy = 1 AND `system` = 99 AND planet = 4 AND planet_type = 1';
        $this->assertSame(0, (int) $writer->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn());
        $writer->beginTransaction();
        try {
            $writer->exec("INSERT INTO $table SET universe=1, galaxy=1, `system`=99, planet=4, planet_type=1");
            $this->assertTrue(PlayerUtil::isPositionFree(1, 1, 99, 4));
            $writer->commit();
            $this->assertFalse(PlayerUtil::createPlanet(1, 99, 4, 1, 1, 'Second colony'));
            $this->assertSame(1, (int) $writer->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn());
            $writer->exec("UPDATE $table SET destruyed=1 WHERE $where");
            $this->assertFalse(PlayerUtil::isPositionFree(1, 1, 99, 4));
            $writer->exec("DELETE FROM $table WHERE $where");
            $this->assertNotFalse(PlayerUtil::createPlanet(1, 99, 4, 1, 1, 'New colony'));
        } finally {
            if ($writer->inTransaction()) {
                $writer->rollBack();
            }
            $writer->exec("DELETE FROM $table WHERE $where");
        }
    }

    public function testRegistrationRollsBackAfterLosingEveryHomePositionClaim(): void
    {
        $this->requireDatabase();
        $pdo = self::$db->getHandle();
        $pdo->exec("SET @lost_claims = 0");
        $pdo->exec("CREATE TRIGGER coordinate_test_lose_claim BEFORE INSERT ON " . PLANETS . " FOR EACH ROW
            BEGIN
                IF NEW.name = 'Retry test' THEN
                    SET @lost_claims = @lost_claims + 1;
                    IF @lost_claims > 4 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registration exceeded its candidate budget';
                    END IF;
                    SIGNAL SQLSTATE '23000' SET MYSQL_ERRNO = 1062, MESSAGE_TEXT = 'Duplicate entry for key ''planet_coordinate''';
                END IF;
            END");
        try {
            self::$db->beginTransaction();
            $config = \Config::get(1);
            $config->max_galaxy = $config->max_system = 1;
            $config->max_planets = 8;
            $pdo->exec('DELETE FROM ' . PLANETS . ' WHERE galaxy = 1 AND `system` = 1');
            try {
                PlayerUtil::createPlayer(1, 'RetryTest', 'password', 'retry@example.test', 'fr', null, null, null, 'Retry test');
                $this->fail('Registration accepted an occupied home position');
            } catch (\Exception $e) {
                $this->assertSame('No assignable home planet remains.', $e->getMessage());
            }
            $this->assertEquals(4, $pdo->query('SELECT @lost_claims')->fetchColumn());
            $this->assertEquals(0, $pdo->query("SELECT COUNT(*) FROM " . USERS . " WHERE username = 'RetryTest'")->fetchColumn());
        } finally {
            self::$db->rollBack();
            (new \ReflectionProperty(self::$db, 'requestRolledBack'))->setValue(self::$db, false);
            $pdo->exec('DROP TRIGGER coordinate_test_lose_claim');
            \Config::reload();
        }
    }
}
