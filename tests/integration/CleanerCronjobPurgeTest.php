<?php

namespace Risistar\Tests\Integration;

use CleanerCronjob;

/**
 * The nightly purges against the real schema: what goes and, above all, what stays.
 */
class CleanerCronjobPurgeTest extends IntegrationTestCase
{
    private const FIRST_ID = 990001;

    private int $userId = 0;
    private int $userAllyId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/cronjob/CleanerCronjob.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireDatabase();

        [$user] = $this->createPlayer();
        $this->userId = (int) $user['id'];
        $this->userAllyId = (int) $user['ally_id'];
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        if (self::$db !== null && $this->userId > 0) {
            self::$db->update('UPDATE %%USERS%% SET ally_id = :allyId WHERE id = :id;', array(
                ':allyId' => $this->userAllyId,
                ':id' => $this->userId,
            ));
            $this->cleanup();
        }
        parent::tearDown();
    }

    public function testOnlyMessagesDeletedByThePlayerLongEnoughAgoGo(): void
    {
        $ids = array(
            'deleted_old'       => $this->insertMessage(3, TIMESTAMP - 30 * 86400, TIMESTAMP - 8 * 86400),
            'deleted_recent'    => $this->insertMessage(3, TIMESTAMP - 30 * 86400, TIMESTAMP - 2 * 86400),
            'inbox_old_unread'  => $this->insertMessage(3, TIMESTAMP - 300 * 86400, null),
            'inbox_private_old' => $this->insertMessage(1, TIMESTAMP - 300 * 86400, null),
            'inbox_spy_old'     => $this->insertMessage(0, TIMESTAMP - 300 * 86400, null),
        );

        $this->purge();

        $left = $this->column(
            'SELECT message_id FROM %%MESSAGES%% WHERE message_id IN (' . implode(',', $ids) . ') ORDER BY message_id;',
            'message_id'
        );
        $this->assertSame(
            array($ids['deleted_recent'], $ids['inbox_old_unread'], $ids['inbox_private_old'], $ids['inbox_spy_old']),
            array_map('intval', $left)
        );
    }

    public function testCronjobLogKeepsThirtyDays(): void
    {
        foreach (array(31, 29) as $days) {
            self::$db->insert('INSERT INTO %%CRONJOBS_LOG%% SET cronjobId = :id, executionTime = :time, lockToken = :token;', array(
                ':id' => self::FIRST_ID,
                ':time' => date('Y-m-d H:i:s', TIMESTAMP - $days * 86400),
                ':token' => 'dbopt' . $days,
            ));
        }

        $this->purge();

        $this->assertSame(array('dbopt29'), $this->column(
            'SELECT lockToken FROM %%CRONJOBS_LOG%% WHERE cronjobId = :id;',
            'lockToken',
            array(':id' => self::FIRST_ID)
        ));
    }

    public function testExpiredSessionsAndOrphanFleetEventsGo(): void
    {
        foreach (array(self::FIRST_ID => TIMESTAMP - SESSION_LIFETIME - 60, self::FIRST_ID + 1 => TIMESTAMP - 60) as $userId => $lastOnline) {
            self::$db->insert('INSERT INTO %%SESSION%% SET sessionID = :sid, userID = :uid, userIP = :ip, lastonline = :last;', array(
                ':sid' => md5('dbopt' . $userId),
                ':uid' => $userId,
                ':ip' => '127.0.0.1',
                ':last' => $lastOnline,
            ));
        }
        self::$db->insert('INSERT INTO %%FLEETS%% SET fleet_id = :id, fleet_universe = 1, fleet_start_id = 0, fleet_end_id = 0;', array(
            ':id' => self::FIRST_ID,
        ));
        foreach (array(self::FIRST_ID, self::FIRST_ID + 1) as $fleetId) {
            self::$db->insert('INSERT INTO %%FLEETS_EVENT%% SET fleetID = :id, time = :time;', array(
                ':id' => $fleetId,
                ':time' => TIMESTAMP + 3600,
            ));
        }

        $this->purge();

        $this->assertSame(array((string) (self::FIRST_ID + 1)), $this->column(
            'SELECT userID FROM %%SESSION%% WHERE userID IN (:a, :b);', 'userID',
            array(':a' => self::FIRST_ID, ':b' => self::FIRST_ID + 1)
        ));
        $this->assertSame(array((string) self::FIRST_ID), $this->column(
            'SELECT fleetID FROM %%FLEETS_EVENT%% WHERE fleetID IN (:a, :b);', 'fleetID',
            array(':a' => self::FIRST_ID, ':b' => self::FIRST_ID + 1)
        ));
    }

    public function testOnlyAlliancesWithNobodyInThemGo(): void
    {
        $empty = self::FIRST_ID;
        $counterOff = self::FIRST_ID + 1;
        $alive = self::FIRST_ID + 2;
        foreach (array($empty => 0, $counterOff => 0, $alive => 1) as $id => $members) {
            self::$db->insert('INSERT INTO %%ALLIANCE%% SET id = :id, ally_name = :name, ally_tag = :tag, ally_members = :members, ally_universe = 1;', array(
                ':id' => $id,
                ':name' => 'dbopt' . $id,
                ':tag' => 'D' . ($id - self::FIRST_ID),
                ':members' => $members,
            ));
            self::$db->insert('INSERT INTO %%ALLIANCE_RANK%% SET rankName = :name, allianceID = :id;', array(':name' => 'dbopt', ':id' => $id));
            self::$db->insert('INSERT INTO %%ALLIANCE_REQUEST%% SET text = :text, userID = :uid, allianceID = :id, time = :time;', array(
                ':text' => 'dbopt', ':uid' => self::FIRST_ID, ':id' => $id, ':time' => TIMESTAMP,
            ));
        }
        self::$db->insert('INSERT INTO %%DIPLO%% SET owner_1 = :a, owner_2 = :b, level = 1, accept = 1, accept_text = :t, universe = 1;', array(
            ':a' => $empty, ':b' => $alive, ':t' => 'dbopt',
        ));
        self::$db->insert('INSERT INTO %%DIPLO%% SET owner_1 = :a, owner_2 = :b, level = 1, accept = 1, accept_text = :t, universe = 1;', array(
            ':a' => $alive, ':b' => $counterOff, ':t' => 'dbopt',
        ));
        // The member counter says 0, but a player still belongs to it: it stays.
        self::$db->update('UPDATE %%USERS%% SET ally_id = :allyId WHERE id = :id;', array(':allyId' => $counterOff, ':id' => $this->userId));

        $this->purge();

        $params = array(':a' => $empty, ':b' => $counterOff, ':c' => $alive);
        $kept = array((string) $counterOff, (string) $alive);
        $this->assertSame($kept, $this->column('SELECT id FROM %%ALLIANCE%% WHERE id IN (:a, :b, :c) ORDER BY id;', 'id', $params));
        $this->assertSame($kept, $this->column('SELECT allianceID FROM %%ALLIANCE_RANK%% WHERE allianceID IN (:a, :b, :c) ORDER BY allianceID;', 'allianceID', $params));
        $this->assertSame($kept, $this->column('SELECT allianceID FROM %%ALLIANCE_REQUEST%% WHERE allianceID IN (:a, :b, :c) ORDER BY allianceID;', 'allianceID', $params));
        $this->assertSame(array((string) $counterOff), $this->column('SELECT owner_2 FROM %%DIPLO%% WHERE accept_text = :t;', 'owner_2', array(':t' => 'dbopt')));
    }

    public function testPlayerTablesAndEveryBattleReportStay(): void
    {
        $tables = array('%%RW%%', '%%USERS%%', '%%PLANETS%%', '%%SPY_REPORTS%%', '%%LOG_FLEETS%%', '%%TOPKB%%', '%%TOPKB_USERS%%', '%%STATPOINTS%%');
        $this->insertReport('attack', TIMESTAMP - 400 * 86400, (string) $this->userId, '42');
        $this->insertReport('acs', TIMESTAMP - 90 * 86400, $this->userId . ',43', '42,44');
        $this->insertReport('expedition', TIMESTAMP - 60 * 86400, (string) $this->userId, '');
        $this->insertReport('defender_only', TIMESTAMP - 60 * 86400, '', '42');
        $before = array();
        foreach ($tables as $table) {
            $before[$table] = (int) self::$db->selectSingle('SELECT COUNT(*) AS c FROM ' . $table . ' WHERE 1;', array(), 'c');
        }
        $this->insertMessage(3, TIMESTAMP - 400 * 86400, null);

        $this->purge();

        foreach ($tables as $table) {
            $this->assertSame($before[$table], (int) self::$db->selectSingle('SELECT COUNT(*) AS c FROM ' . $table . ' WHERE 1;', array(), 'c'), $table);
        }
    }

    public function testTheNightlyRunStillRemovesAbandonedPlanetsAndClearsTheCache(): void
    {
        // Abandoning a planet flags it destruyed one day ahead (ShowOverviewPage); the run removes it
        // whatever the date, as in season 19.
        $abandoned = $this->insertPlanet(TIMESTAMP + 86400);
        $abandonedEarlier = $this->insertPlanet(TIMESTAMP - 3600);
        $kept = $this->insertPlanet(0);
        self::$db->update('UPDATE %%PLANETS%% SET eco_hash = :hash WHERE id = :id;', array(':hash' => 'dbopt', ':id' => $kept));
        // ClearCache() empties cache/ and cache/templates/, which the templates create on a server.
        if (!is_dir(self::rootPath() . 'cache/templates')) {
            mkdir(self::rootPath() . 'cache/templates', 0777, true);
        }
        $marker = self::rootPath() . 'cache/dbopt-cleaner.tmp';
        file_put_contents($marker, 'x');
        $deleted = $this->insertMessage(3, TIMESTAMP - 30 * 86400, TIMESTAMP - 8 * 86400);

        $log = tempnam(sys_get_temp_dir(), 'cleaner');
        $savedLog = ini_set('error_log', $log);
        try {
            (new CleanerCronjob())->run();
        } finally {
            ini_set('error_log', $savedLog);
            unlink($log);
        }

        $left = $this->column('SELECT id FROM %%PLANETS%% WHERE name = :name ORDER BY id;', 'id', array(':name' => 'dbopt'));
        $this->assertSame(array((string) $kept), $left, "planets $abandoned and $abandonedEarlier are removed");
        // The purges run as well.
        $this->assertSame(array(), $this->column('SELECT message_id FROM %%MESSAGES%% WHERE message_id = :id;', 'message_id', array(':id' => $deleted)));
        // The cache is cleared: cache files and the planets' production hash.
        $this->assertFileDoesNotExist($marker);
        $this->assertSame('', self::$db->selectSingle('SELECT eco_hash FROM %%PLANETS%% WHERE id = :id;', array(':id' => $kept), 'eco_hash'));
    }

    public function testMigrationAddsTheIndexesOnceAndCanRunAgain(): void
    {
        $migration = file_get_contents(self::rootPath() . 'install/migrations/migration_10.sql');
        self::assertSame(1, preg_match('/^-- Cleanup indexes\n(.*?)^-- Inbox,/ms', $migration, $block));
        $migration = rtrim($block[1]) . "\n";
        $run = static function () use ($migration): void {
            // Same splitting as the upgrade in install/index.php.
            foreach (array_filter(explode(";\n", str_replace('%PREFIX%', DB_PREFIX, $migration))) as $query) {
                \Database::get()->nativeQuery(trim($query));
            }
        };

        // install.sql already has the indexes: the migration must not fail on them.
        $run();
        $this->assertSame(3, $this->indexCount('messages', 'owner_deleted_time'));
        $this->assertSame(2, $this->indexCount('messages', 'type_time'));
        $this->assertSame(1, $this->indexCount('cronjobs_log', 'executionTime'));

        // A database from before: the migration adds them.
        self::$db->nativeQuery('ALTER TABLE %%MESSAGES%% DROP INDEX `owner_deleted_time`, DROP INDEX `type_time`;');
        self::$db->nativeQuery('ALTER TABLE %%CRONJOBS_LOG%% DROP INDEX `executionTime`;');
        $run();
        $run();

        $this->assertSame(3, $this->indexCount('messages', 'owner_deleted_time'));
        $this->assertSame(2, $this->indexCount('messages', 'type_time'));
        $this->assertSame(1, $this->indexCount('cronjobs_log', 'executionTime'));
    }

    private function purge(): void
    {
        $db = self::$db;
        CleanerCronjob::runPurges(
            CleanerCronjob::purgeRules(TIMESTAMP, 7),
            static function (string $sql, array $params) use ($db): int {
                $db->delete($sql, $params);
                return (int) $db->rowCount();
            },
            static function (): float {
                return microtime(true);
            }
        );
    }

    private function insertReport(string $name, int $time, string $attacker, string $defender): void
    {
        self::$db->insert('INSERT INTO %%RW%% SET rid = :rid, raport = :raport, time = :time, attacker = :a, defender = :d;', array(
            ':rid' => 'dbopt_' . $name,
            ':raport' => serialize(array('time' => $time, 'result' => 'a', 'rounds' => array())),
            ':time' => $time,
            ':a' => $attacker,
            ':d' => $defender,
        ));
    }

    /** A planet of the test player at an unused coordinate (galaxy 0), named dbopt. */
    private function insertPlanet(int $destroyed): int
    {
        self::$db->insert('INSERT INTO %%PLANETS%% SET name = :name, id_owner = :owner, universe = 1, galaxy = 0, `system` = 0,
            planet = :position, planet_type = 1, destruyed = :destroyed;', array(
            ':name' => 'dbopt',
            ':owner' => $this->userId,
            ':position' => 1 + (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%PLANETS%% WHERE name = :name;', array(':name' => 'dbopt'), 'n'),
            ':destroyed' => $destroyed,
        ));

        return (int) self::$db->lastInsertId();
    }

    private function insertMessage(int $type, int $time, ?int $deleted): int
    {
        self::$db->insert('INSERT INTO %%MESSAGES%% SET message_owner = :owner, message_sender = 0, message_time = :time,
            message_type = :type, message_from = :from, message_subject = :subject, message_text = :text,
            message_unread = 1, message_universe = 1, message_deleted = :deleted;', array(
            ':owner' => $this->userId,
            ':time' => $time,
            ':type' => $type,
            ':from' => 'dbopt',
            ':subject' => 'dbopt',
            ':text' => 'dbopt',
            ':deleted' => $deleted,
        ));

        return (int) self::$db->lastInsertId();
    }

    /**
     * Rows of one column.
     *
     * @return list<string>
     */
    private function column(string $sql, string $field, array $params = array()): array
    {
        $values = array();
        foreach (self::$db->select($sql, $params) as $row) {
            $values[] = (string) $row[$field];
        }

        return $values;
    }

    /**
     * Columns in the index (0 when it is missing).
     */
    private function indexCount(string $table, string $index): int
    {
        return (int) self::$db->selectSingle(
            'SELECT COUNT(*) AS c FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index;',
            array(':table' => DB_PREFIX . $table, ':index' => $index),
            'c'
        );
    }

    private function cleanup(): void
    {
        $ids = array(':a' => self::FIRST_ID, ':b' => self::FIRST_ID + 1, ':c' => self::FIRST_ID + 2);
        self::$db->delete('DELETE FROM %%RW%% WHERE rid LIKE :prefix;', array(':prefix' => 'dbopt_%'));
        self::$db->delete('DELETE FROM %%MESSAGES%% WHERE message_from = :from;', array(':from' => 'dbopt'));
        self::$db->delete('DELETE FROM %%CRONJOBS_LOG%% WHERE cronjobId = :id;', array(':id' => self::FIRST_ID));
        self::$db->delete('DELETE FROM %%SESSION%% WHERE userID IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%FLEETS_EVENT%% WHERE fleetID IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%FLEETS%% WHERE fleet_id IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%ALLIANCE_RANK%% WHERE allianceID IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%ALLIANCE_REQUEST%% WHERE allianceID IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%DIPLO%% WHERE accept_text = :t;', array(':t' => 'dbopt'));
        self::$db->delete('DELETE FROM %%ALLIANCE%% WHERE id IN (:a, :b, :c);', $ids);
        self::$db->delete('DELETE FROM %%PLANETS%% WHERE name = :name AND galaxy = 0;', array(':name' => 'dbopt'));
        @unlink(self::rootPath() . 'cache/dbopt-cleaner.tmp');
    }
}
