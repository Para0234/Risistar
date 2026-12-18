<?php

namespace Risistar\Tests\Integration;

/** Deleting an account (also what the universe reset does) leaves no row the player owned in any table. */
class PlayerDeletionTest extends IntegrationTestCase
{
    public function testNoTableKeepsARowOfTheDeletedPlayer(): void
    {
        [$user] = $this->createPlayer();
        $params = [':id' => $user['id'], ':uni' => $user['universe']];
        self::$db->insert('INSERT INTO %%EXPEDITION_LOG%% SET owner = :id, universe = :uni, fleet_id = 1, ended_at = 1,
            galaxy = 1, solar_system = 1, hours = 1, hours_played = 1, outcome = "empty";', $params);
        self::$db->insert('INSERT INTO %%EXPEDITION_DAILY%% SET owner = :id, universe = :uni, day = 1;', $params);
        self::$db->insert('INSERT INTO %%EXPEDITION_FOUND%% SET owner = :id, universe = :uni, day = 1, ship_id = 202;', $params);
        self::$db->insert('INSERT INTO %%RAID_LOG%% SET owner = :id, universe = :uni, at = 1, kind = 1;', $params);
        self::$db->insert('INSERT INTO %%RANKING_HOURLY%% SET id_owner = :id, universe = :uni, hour_id = 1, points = 1, position = 1;', $params);

        \PlayerUtil::deletePlayer((int) $user['id']);

        // Every column naming the account that owns the row. The fleet log stays as the admins' history.
        $columns = self::$db->select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE :prefix
            AND COLUMN_NAME IN ("owner", "id_owner", "owner_id", "message_owner", "fleet_owner")
            AND TABLE_NAME != :fleetLog;', [':prefix' => DB_PREFIX.'%', ':fleetLog' => LOG_FLEETS]);
        $this->assertNotEmpty($columns);
        $left = [];
        foreach ($columns as $column) {
            // Alliance rows of the ranking use the alliance id.
            $where = $column['t'] === STATPOINTS ? ' AND stat_type = 1' : '';
            if (self::$db->selectSingle('SELECT COUNT(*) AS n FROM `'.$column['t'].'` WHERE `'.$column['c'].'` = :id'.$where.';',
                [':id' => $user['id']], 'n')) {
                $left[] = $column['t'];
            }
        }
        $this->assertSame([], $left);
    }
}
