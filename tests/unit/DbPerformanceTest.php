<?php

namespace Risistar\Tests\Unit;

use Cronjob;
use Database;
use DumpCronjob;
use ReflectionClass;
use ReflectionProperty;
use ResourceUpdate;
use Session;
use SQLDumper;

// Parent classes of the doubles below must exist when PHPUnit loads this file.
require_once dirname(__DIR__, 2) . '/includes/classes/Database.class.php';
require_once dirname(__DIR__, 2) . '/includes/classes/class.FlyingFleetHandler.php';
require_once dirname(__DIR__, 2) . '/includes/classes/Session.class.php';
require_once dirname(__DIR__, 2) . '/includes/classes/SQLDumper.class.php';

/**
 * Database double: records every statement instead of running it. Transactions use the real
 * depth counter, so lockPlanet() and getTransactionDepth() behave as in production.
 */
class RecordingDatabase extends \Database
{
    /** @var array<int, array{type: string, sql: string, params: array}> */
    public $log = array();
    /** @var callable|null function(string $sql, array $params): array rows */
    public $rows;
    /** @var string|null throw when a statement contains this text */
    public $failOn;

    public static function install(): self
    {
        /** @var self $db */
        $db = (new ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $db->dbTableNames = array('keys' => array(), 'names' => array());
        self::setInstance($db);

        return $db;
    }

    public static function setInstance(?\Database $db): void
    {
        $property = new ReflectionProperty(\Database::class, 'instance');
        $property->setAccessible(true);
        $property->setValue(null, $db);
    }

    public static function currentInstance(): ?\Database
    {
        $property = new ReflectionProperty(\Database::class, 'instance');
        $property->setAccessible(true);

        return $property->getValue();
    }

    private function record(string $type, string $sql, array $params): array
    {
        $this->log[] = array('type' => $type, 'sql' => $sql, 'params' => $params);
        if ($this->failOn !== null && strpos($sql, $this->failOn) !== false) {
            throw new \Exception('Simulated failure on ' . $this->failOn);
        }

        return $this->rows ? ($this->rows)($sql, $params) : array();
    }

    public function select($qry, array $params = array())
    {
        return $this->record('select', $qry, $params);
    }

    public function selectSingle($qry, array $params = array(), $field = false)
    {
        $rows = $this->record('select', $qry, $params);
        $row = $rows[0] ?? false;

        return ($field === false || empty($row)) ? $row : $row[$field];
    }

    public function update($qry, array $params = array())
    {
        $this->record('update', $qry, $params);
        return true;
    }

    public function replace($qry, array $params = array())
    {
        $this->record('replace', $qry, $params);
        return true;
    }

    public function delete($qry, array $params = array())
    {
        $this->record('delete', $qry, $params);
        return true;
    }

    public function insert($qry, array $params = array())
    {
        $this->record('insert', $qry, $params);
        return true;
    }

    public function query($qry)
    {
        $this->record('raw', $qry, array());
    }

    public function nativeQuery($qry)
    {
        return $this->record('native', $qry, array());
    }

    public function beginTransaction()
    {
        $this->log[] = array('type' => 'begin', 'sql' => '', 'params' => array());
        $this->transactionDepth++;
        return true;
    }

    public function commit()
    {
        if ($this->transactionDepth <= 0) {
            return false;
        }
        $this->log[] = array('type' => 'commit', 'sql' => '', 'params' => array());
        $this->transactionDepth--;
        return true;
    }

    public function rollBack()
    {
        if ($this->transactionDepth <= 0) {
            return false;
        }
        $this->log[] = array('type' => 'rollback', 'sql' => '', 'params' => array());
        $this->transactionDepth--;
        return true;
    }

    public function inTransaction()
    {
        return $this->transactionDepth > 0;
    }

    public function quote($str)
    {
        return "'" . addslashes((string) $str) . "'";
    }

    /** @return string[] statement types in order */
    public function types(): array
    {
        return array_column($this->log, 'type');
    }

    /** @return array<int, array{type: string, sql: string, params: array}> */
    public function writes(): array
    {
        return array_values(array_filter($this->log, function ($entry) {
            return in_array($entry['type'], array('update', 'replace', 'delete', 'insert'), true);
        }));
    }
}

/** Session with a fixed id: PHP refuses session_id('...') once PHPUnit has printed output. */
class FixedIdSession extends \Session
{
    protected function sessionId()
    {
        return 'dbperf-session';
    }

    /** Session::__sleep() names its private $data, which a subclass only reaches by its mangled name. */
    public function __sleep()
    {
        return array("\0Session\0data");
    }
}

/** A server without the mysql client: restoreDatabase() reads the file in PHP. */
class PhpOnlySQLDumper extends \SQLDumper
{
    protected function canNative($command)
    {
        return false;
    }
}

/** Counts the stale-lock cleanups instead of running them. */
class CountingFleetHandler extends \FlyingFleetHandler
{
    public static $runs = 0;

    public static function clearStaleLocks($lockTimeout = 300)
    {
        self::$runs++;
    }
}

/**
 * Cron claims, backups, the planet save and the session writes, on a database double that records the statements.
 */
class DbPerformanceTest extends UnitTestCase
{
    /** @var \Database|null */
    private static $previousDb;
    /** @var bool */
    private static $previousSessionIniSet;
    /** @var array */
    private static $previousServer;

    /** @var RecordingDatabase */
    private $db;
    /** @var array */
    private $previousGlobals;
    /** @var string[] */
    private $tempPaths = array();

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        set_include_path(self::rootPath() . PATH_SEPARATOR . get_include_path());
        require_once self::rootPath() . 'includes/GeneralFunctions.php';
        require_once self::rootPath() . 'includes/classes/Session.class.php';
        require_once self::rootPath() . 'includes/classes/Cronjob.class.php';
        require_once self::rootPath() . 'includes/classes/class.PlanetRessUpdate.php';
        require_once self::rootPath() . 'includes/classes/SQLDumper.class.php';
        require_once self::rootPath() . 'includes/classes/cronjob/DumpCronjob.class.php';

        self::$previousDb = RecordingDatabase::currentInstance();
        self::$previousServer = $_SERVER;

        // Keep Session::init() (cookies, save path in cache/) out of the unit tests.
        $iniSet = new ReflectionProperty(Session::class, 'iniSet');
        $iniSet->setAccessible(true);
        self::$previousSessionIniSet = $iniSet->getValue();
        $iniSet->setValue(null, true);
    }

    public static function tearDownAfterClass(): void
    {
        RecordingDatabase::setInstance(self::$previousDb);
        $iniSet = new ReflectionProperty(Session::class, 'iniSet');
        $iniSet->setAccessible(true);
        $iniSet->setValue(null, self::$previousSessionIniSet);
        $_SERVER = self::$previousServer;
    }

    protected function setUp(): void
    {
        $this->db = RecordingDatabase::install();
        $this->previousGlobals = array(
            'resource' => $GLOBALS['resource'] ?? null,
            'reslist' => $GLOBALS['reslist'] ?? null,
        );
        CountingFleetHandler::$runs = 0;
    }

    protected function tearDown(): void
    {
        foreach ($this->previousGlobals as $name => $value) {
            if ($value === null) {
                unset($GLOBALS[$name]);
            } else {
                $GLOBALS[$name] = $value;
            }
        }
        foreach (array_reverse($this->tempPaths) as $path) {
            if (is_dir($path) && !is_link($path)) {
                foreach (scandir($path) as $entry) {
                    if ($entry !== '.' && $entry !== '..') {
                        $child = $path . '/' . $entry;
                        is_dir($child) ? @rmdir($child) : @unlink($child);
                    }
                }
                @rmdir($path);
            } elseif (file_exists($path) || is_link($path)) {
                @unlink($path);
            }
        }
        $this->tempPaths = array();
    }

    // ------------------------------------------------------------------ QW4: cronjob.php session lock

    public function testCronjobThatIsNotClaimedRunsNothing(): void
    {
        // Not due, disabled or already locked: the claim UPDATE changes no row.
        $rowCount = new ReflectionProperty(Database::class, 'rowCount');
        $rowCount->setAccessible(true);
        $rowCount->setValue($this->db, 0);

        $this->assertFalse(Cronjob::execute(3));

        // Claiming the lock and checking the schedule are one statement, so two parallel requests cannot both run the job.
        $this->assertSame(array('update'), $this->db->types());
        $this->assertStringContainsString('AND `lock` IS NULL AND nextTime < :time', $this->db->log[0]['sql']);
        $this->assertSame(array(3, 1, TIMESTAMP), array($this->db->log[0]['params'][':cronjobId'], $this->db->log[0]['params'][':isActive'], $this->db->log[0]['params'][':time']));
    }

    public function testClosedSessionWritesNothingAtTheEndOfTheRequest(): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));

        $session->close();
        $session->save();

        $this->assertSame(array(), $this->db->log);
    }

    public function testClosedFlagIsNotStoredInThePhpSession(): void
    {
        $session = $this->newSession(array('userId' => 7));
        $session->close();

        $restored = unserialize(serialize($session));
        $closed = new ReflectionProperty(Session::class, 'closed');
        $closed->setAccessible(true);

        $this->assertFalse($closed->getValue($restored));
    }

    // ------------------------------------------------------------------ QW5: backups

    public function testNativeDumpEscapesEveryArgument(): void
    {
        $config = self::databaseConfig();
        $config['host'] = 'db; rm -rf /';
        $command = SQLDumper::buildNativeDumpCommand($config, '', array("t'; reboot"), "x y.sql.gz");

        $this->assertStringContainsString('--host='.escapeshellarg($config['host']), $command);
        $this->assertStringContainsString(escapeshellarg("t'; reboot"), $command);
        $this->assertStringContainsString('> '.escapeshellarg('x y.sql.gz'), $command);
    }

    public function testNativeRestoreReadsBothForms(): void
    {
        $plain = SQLDumper::buildNativeRestoreCommand(self::databaseConfig(), 'includes/backups/b.sql');
        $gz = SQLDumper::buildNativeRestoreCommand(self::databaseConfig(), 'includes/backups/b.sql.gz');

        $this->assertStringEndsWith(escapeshellarg('game_db').' < '.escapeshellarg('includes/backups/b.sql').' 2>&1 1> /dev/null', $plain);
        $this->assertStringStartsWith('{ gzip -dc '.escapeshellarg('includes/backups/b.sql.gz').' | mysql ', $gz);
        $this->assertStringNotContainsString('--password', $plain . $gz);
    }

    public function testDumpErrorsIgnoreWarnings(): void
    {
        $this->assertSame('', SQLDumper::commandErrors(''));
        $this->assertSame('', SQLDumper::commandErrors(null));
        $this->assertSame('', SQLDumper::commandErrors("mysqldump: [Warning] Using a password on the command line interface can be insecure.\n"));
        $this->assertSame('', SQLDumper::commandErrors("mysqldump: Deprecated program name. It will be removed in a future release, use '/usr/bin/mariadb-dump' instead\n"));
        $this->assertSame(
            'mysqldump: Got error: 1045: Access denied',
            SQLDumper::commandErrors("mysqldump: [Warning] x\nmysqldump: Got error: 1045: Access denied\n")
        );
    }

    public function testPhpDumperWritesTheSameDumpCompressedOrNot(): void
    {
        $dir = $this->tempDir();
        $this->installDumpTables(array(
            'uni1_messages' => array('pk' => 'message_id', 'rows' => 2345),
            'uni1_topkb' => array('pk' => null, 'rows' => 3),
            'uni1_empty' => array('pk' => 'id', 'rows' => 0),
        ));
        $dumper = new SQLDumper();
        $tables = array('uni1_messages', 'uni1_topkb', 'uni1_empty');

        $this->assertTrue($dumper->writeSoftwareDump($this->db, self::databaseConfig(), '2.0', $tables, $dir . '/b.sql'));
        $this->assertTrue($dumper->writeSoftwareDump($this->db, self::databaseConfig(), '2.0', $tables, $dir . '/b.sql.gz'));

        $plain = file_get_contents($dir . '/b.sql');
        $gzBytes = file_get_contents($dir . '/b.sql.gz');
        $this->assertSame("\x1f\x8b", substr($gzBytes, 0, 2), 'the .gz file is gzip');
        $this->assertSame(self::withoutDumpDate($plain), self::withoutDumpDate(gzdecode($gzBytes)));
        $this->assertLessThan(strlen($plain), strlen($gzBytes));

        // Every row once, 50 rows per INSERT as before, empty table marked as such.
        for ($id = 1; $id <= 2345; $id++) {
            $this->assertSame(1, substr_count($plain, "\n(" . $id . ", 'uni1_messages " . $id . "')"), 'row ' . $id);
        }
        $this->assertSame(1 + intdiv(2345, 50), substr_count($plain, 'INSERT INTO `uni1_messages`'));
        $this->assertStringContainsString("-- No data for table `uni1_empty`", $plain);
        $this->assertStringContainsString("LOCK TABLES `uni1_topkb` WRITE;", $plain);
        $this->assertStringNotContainsString("LOCK TABLES `uni1_empty` WRITE;", $plain);

        // The extension alone picks the compressed writer.
        $this->assertTrue(SQLDumper::isCompressedPath('a/2MoonsBackup_1.sql.gz'));
        $this->assertTrue(SQLDumper::isCompressedPath('a/2MoonsBackup_1.SQL.GZ'));
        $this->assertFalse(SQLDumper::isCompressedPath('a/2MoonsBackup_1.sql'));
        $this->assertFalse(SQLDumper::isCompressedPath('a/2MoonsBackup_1.gzip'));
    }

    public function testRestoreWithoutTheMysqlClientReadsPlainAndGzipBackups(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/r.sql', "SELECT 1;\r\nSELECT 2;\r\n");
        file_put_contents($dir . '/r.sql.gz', gzencode("SELECT 1;\r\nSELECT 2;\r\n"));

        foreach (array('r.sql', 'r.sql.gz') as $name) {
            $this->db->log = array();
            (new PhpOnlySQLDumper())->restoreDatabase($dir . '/' . $name);

            $this->assertSame(array('SELECT 1', 'SELECT 2'), array_column($this->db->log, 'sql'), $name);
        }
    }

    public function testRollbackOnlyRemovesTablesCreatedByThisUpgrade(): void
    {
        require_once self::rootPath().'install/upgrade.php';
        $dir = $this->tempDir();
        file_put_contents($dir.'/backup.sql', "SELECT '%%USERS%%; text';\n-- Dump completed\n");
        file_put_contents($dir.'/8.sql', "CREATE TABLE IF NOT EXISTS `%PREFIX%old` (id INT);\nCREATE TABLE `%PREFIX%new` (id INT);");
        file_put_contents($dir.'/9.sql', "CREATE TEMPORARY TABLE transient (id INT);\nCREATE TABLE `%PREFIX%broken` (id INT);");
        $this->db->failOn = 'u_broken';
        try {
            runSqlUpgrade([8 => $dir.'/8.sql', 9 => $dir.'/9.sql'], 'u_', ['u_old'], new PhpOnlySQLDumper(), $dir.'/backup.sql');
            $this->fail('The failed migration must be reported.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Backup restored.', $error->getMessage());
        }
        $this->assertSame(['DROP TABLE IF EXISTS `u_new`', "SELECT '%%USERS%%; text'"],
            array_slice(array_column($this->db->log, 'sql'), 4));
    }

    public function testRotationKeepsTheFourNewestBackupsOnly(): void
    {
        $dir = $this->tempDir();
        $backups = array(
            '2MoonsBackup_auto_01_01_2026_01_30_00.sql' => 600,
            '2MoonsBackup_auto_08_01_2026_01_30_00.sql.gz' => 500,
            '2MoonsBackup_auto_15_01_2026_01_30_00.sql.gz' => 400,
            '2MoonsBackup_auto_20_01_2026_10_00_00.sql.gz' => 300,
            '2MoonsBackup_auto_22_01_2026_01_30_00.sql.gz' => 200,
            '2MoonsBackup_auto_29_01_2026_01_30_00.sql.gz' => 100,
        );
        foreach ($backups as $name => $age) {
            file_put_contents($dir . '/' . $name, 'x');
            touch($dir . '/' . $name, TIMESTAMP - $age);
        }
        // Manual backups (admin page d_m_Y, install/index.php Y_m_d) are older but never rotated.
        $others = array('notes.txt', '.gitkeep', '2MoonsBackup_evil.php', '2MoonsBackup_1.sql.bak', 'other_1.sql.gz', '2MoonsBackup_.sql.gz.part',
            '2MoonsBackup_01_01_2026_01_30_00.sql', '2MoonsBackup_2026_01_20_10_00_00.sql', '2MoonsBackup_08_01_2026_01_30_00.sql.gz',
            '2MoonsBackup_auto_evil.php', '2MoonsBackup_auto_.sql.gz.part');
        foreach ($others as $name) {
            file_put_contents($dir . '/' . $name, 'keep');
            touch($dir . '/' . $name, TIMESTAMP - 10000);
        }
        mkdir($dir . '/2MoonsBackup_auto_05_01_2020_00_00_00.sql');
        touch($dir . '/2MoonsBackup_auto_05_01_2020_00_00_00.sql', TIMESTAMP - 20000);

        $deleted = DumpCronjob::rotateBackups($dir);
        sort($deleted);

        $this->assertSame(array('2MoonsBackup_auto_01_01_2026_01_30_00.sql', '2MoonsBackup_auto_08_01_2026_01_30_00.sql.gz'), $deleted);
        foreach (array_slice(array_keys($backups), 2) as $name) {
            $this->assertFileExists($dir . '/' . $name);
        }
        foreach ($others as $name) {
            $this->assertFileExists($dir . '/' . $name);
        }
        $this->assertDirectoryExists($dir . '/2MoonsBackup_auto_05_01_2020_00_00_00.sql');
        $this->assertSame(array(), DumpCronjob::rotateBackups($dir), 'a second run deletes nothing');

        // One old backup alone, or no backup directory, deletes nothing.
        $few = $this->tempDir();
        file_put_contents($few . '/2MoonsBackup_auto_01_01_2026_01_30_00.sql.gz', 'x');
        $this->assertSame(array(), DumpCronjob::rotateBackups($few));
        $this->assertSame(array(), DumpCronjob::rotateBackups($few . '/missing'));
        $this->assertFileExists($few . '/2MoonsBackup_auto_01_01_2026_01_30_00.sql.gz');
    }

    // ------------------------------------------------------------------ QW2: SavePlanetToDB

    public function testFinishedItemsGoToTheirOwnTable(): void
    {
        $this->savePlanet(array(1 => 2, 202 => 15, 106 => 1, 407 => 1, 999 => 4, 210 => 0));
        list($planetUpdate, $userUpdate, $researchUpdate) = $this->db->writes();

        $this->assertStringContainsString(', p.metal_mine = p.metal_mine + :metal_mine', $planetUpdate['sql']);
        $this->assertStringContainsString(', p.small_ship_cargo = p.small_ship_cargo + :small_ship_cargo', $planetUpdate['sql']);
        $this->assertStringContainsString(', p.small_protection_shield = :small_protection_shield', $planetUpdate['sql']);
        $this->assertSame('2', $planetUpdate['params'][':metal_mine']);
        $this->assertSame('15', $planetUpdate['params'][':small_ship_cargo']);
        $this->assertSame('1', $planetUpdate['params'][':small_protection_shield']);
        // A finished research goes with the research columns, written only over the state the request read.
        $this->assertStringContainsString(', u.spy_tech = u.spy_tech + :spy_tech', $researchUpdate['sql']);
        $this->assertStringContainsString("AND COALESCE(u.b_tech_queue, '') = :loaded_b_tech_queue", $researchUpdate['sql']);
        $this->assertSame('1', $researchUpdate['params'][':spy_tech']);
        // Unknown element and a count of 0 are skipped, as before.
        $this->assertStringNotContainsString('spy_sonde', $planetUpdate['sql'] . $userUpdate['sql'] . $researchUpdate['sql']);
        $this->assertArrayNotHasKey(':spy_tech', $planetUpdate['params']);
        $this->assertArrayNotHasKey(':spy_tech', $userUpdate['params']);
        $this->assertArrayNotHasKey(':metal_mine', $researchUpdate['params']);
        self::assertPlaceholdersMatch($planetUpdate['sql'], $planetUpdate['params']);
        self::assertPlaceholdersMatch($userUpdate['sql'], $userUpdate['params']);
        self::assertPlaceholdersMatch($researchUpdate['sql'], $researchUpdate['params']);
    }

    public function testFinishedItemsAreSavedOnlyOnce(): void
    {
        $updater = $this->newResourceUpdate(array(202 => 3));
        list($user, $planet) = self::economyRows();

        $updater->SavePlanetToDB($user, $planet);
        $this->db->log = array();
        $updater->SavePlanetToDB($user, $planet);

        $this->assertStringNotContainsString('small_ship_cargo', $this->db->writes()[0]['sql']);
    }

    public function testInsideTheRequestTransactionThePlanetIsLockedFirst(): void
    {
        $this->db->beginTransaction();
        $this->db->log = array();

        $this->savePlanet(array());

        // A savepoint around both UPDATEs, then the planet lock as before.
        $this->assertSame(array('begin', 'select', 'update', 'update', 'commit'), $this->db->types());
        $this->assertSame('SELECT id FROM %%PLANETS%% WHERE id = :planetId FOR UPDATE;', $this->db->log[1]['sql']);
        $this->assertSame(1, $this->db->getTransactionDepth(), 'the request transaction stays open');
    }

    // ------------------------------------------------------------------ QW7: per-request round trips

    public function testFleetStaleLocksAreClearedAtMostOncePerMinute(): void
    {
        $marker = $this->tempDir() . '/fleet.marker';

        $this->assertTrue(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        $this->assertFileExists($marker);
        $this->assertFalse(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        $this->assertFalse(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        $this->assertSame(1, CountingFleetHandler::$runs);

        touch($marker, TIMESTAMP - 59);
        $this->assertFalse(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        touch($marker, TIMESTAMP - 60);
        $this->assertTrue(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        $this->assertSame(2, CountingFleetHandler::$runs);

        // A marker that cannot be written, or one in the future, never stops the cleanup.
        $unwritable = $this->tempDir() . '/missing-dir/fleet.marker';
        $this->assertTrue(CountingFleetHandler::clearStaleLocksThrottled(60, $unwritable));
        $this->assertTrue(CountingFleetHandler::clearStaleLocksThrottled(60, $unwritable));
        touch($marker, TIMESTAMP + 3600);
        $this->assertTrue(CountingFleetHandler::clearStaleLocksThrottled(60, $marker));
        $this->assertSame(5, CountingFleetHandler::$runs);
    }

    // ------------------------------------------------------------------ QW8: session writes

    public function testSecondSaveWithinAMinuteWritesNothing(): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));
        $session->save();
        $this->db->log = array();

        $session->save();
        $this->assertSame(array(), $this->db->log);

        $this->forceDbWriteAge($session, Session::DB_WRITE_INTERVAL - 1);
        $session->save();
        $this->assertSame(array(), $this->db->log);

        $this->forceDbWriteAge($session, Session::DB_WRITE_INTERVAL);
        $session->save();
        $this->assertSame(array('begin', 'replace', 'update', 'commit'), $this->db->types());
    }

    public function testThrottledSaveSurvivesTheNextRequest(): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));
        $session->save();
        $this->db->log = array();

        /** @var Session $nextRequest */
        $nextRequest = unserialize(serialize($session));
        $nextRequest->save();

        $this->assertSame(array(), $this->db->log);
        $this->assertSame(TIMESTAMP, $nextRequest->lastActivity, 'the PHP session still records every request');
    }

    /**
     * @dataProvider sessionChanges
     */
    public function testChangedAccountAddressOrBrowserIsWrittenAtOnce(string $change): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));
        $session->save();
        $this->db->log = array();

        if ($change === 'userId') {
            $session->userId = 8;
        } elseif ($change === 'ip') {
            $_SERVER['REMOTE_ADDR'] = '198.51.100.4';
        } else {
            $_SERVER['HTTP_USER_AGENT'] = 'OtherBrowser/2.0';
        }
        $session->save();

        $this->assertSame(array('begin', 'replace', 'update', 'commit'), $this->db->types());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sessionChanges(): array
    {
        return array('account' => array('userId'), 'address' => array('ip'), 'browser' => array('agent'));
    }

    public function testSessionSaveJoinsTheRequestTransaction(): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));
        $this->db->beginTransaction();
        $this->db->log = array();

        $session->save();

        $this->assertSame(array('replace', 'update'), $this->db->types());
        $this->assertSame(1, $this->db->getTransactionDepth());
    }

    public function testFailedSessionWriteRollsBackAndIsRetried(): void
    {
        $session = $this->newSession(array('userId' => 7, 'created' => TIMESTAMP - 100));
        $this->db->failOn = 'UPDATE %%USERS%%';

        try {
            $session->save();
            $this->fail('the failure is not swallowed');
        } catch (\Exception $e) {
            $this->assertSame(array('begin', 'replace', 'update', 'rollback'), $this->db->types());
        }

        $this->db->failOn = null;
        $this->db->log = array();
        $session->save();
        $this->assertSame(array('begin', 'replace', 'update', 'commit'), $this->db->types(), 'nothing was marked as written');
    }

    public function testSessionWithoutUserIsStillDeleted(): void
    {
        $session = $this->newSession(array());

        @$session->save();

        $this->assertSame(array('delete'), $this->db->types());
        $this->assertSame('DELETE FROM %%SESSION%% WHERE sessionID = :sessionId;', $this->db->log[0]['sql']);
    }

    // ------------------------------------------------------------------ helpers

    private function newSession(array $data): Session
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $_SERVER['HTTP_USER_AGENT'] = 'UnitBrowser/1.0';
        unset($_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_FORWARDED'],
            $_SERVER['HTTP_FORWARDED_FOR'], $_SERVER['HTTP_FORWARDED']);
        $session = new FixedIdSession();
        foreach ($data as $key => $value) {
            $session->$key = $value;
        }

        return $session;
    }

    private function forceDbWriteAge(Session $session, int $age): void
    {
        $write = $session->dbWrite;
        $write['time'] = TIMESTAMP - $age;
        $session->dbWrite = $write;
    }

    /**
     * @return array{0: array, 1: array}
     */
    private function savePlanet(array $built): array
    {
        $updater = $this->newResourceUpdate($built);
        list($user, $planet) = self::economyRows();

        return $updater->SavePlanetToDB($user, $planet);
    }

    private function newResourceUpdate(array $built): ResourceUpdate
    {
        $GLOBALS['resource'] = array(1 => 'metal_mine', 106 => 'spy_tech', 202 => 'small_ship_cargo', 210 => 'spy_sonde', 407 => 'small_protection_shield');
        $GLOBALS['reslist'] = array('one' => array(407));

        $updater = new ResourceUpdate();
        $property = new ReflectionProperty(ResourceUpdate::class, 'Builded');
        $property->setAccessible(true);
        $property->setValue($updater, $built);

        return $updater;
    }

    /**
     * @return array{0: array, 1: array}
     */
    private static function economyRows(): array
    {
        $user = array('id' => 7, 'darkmatter' => 1500.0, 'b_tech' => 0, 'b_tech_id' => 0, 'b_tech_planet' => 0,
            'b_tech_queue' => '', 'spy_tech' => 4);
        // As every request reads it: the research is written only when it changed
        $user['research_loaded'] = \ResourceUpdate::researchOf($user);
        $planet = array('id' => 12, 'metal' => 1234.5, 'crystal' => 678.25, 'deuterium' => 90.0, 'eco_hash' => 'abc',
            'last_update' => TIMESTAMP - 17, 'b_building' => 0, 'b_building_id' => '', 'field_current' => 42,
            'b_hangar_id' => '', 'metal_perhour' => 3000, 'crystal_perhour' => 2000, 'deuterium_perhour' => 1000,
            'metal_max' => 100000, 'crystal_max' => 100000, 'deuterium_max' => 100000, 'energy_used' => -50,
            'energy' => 300, 'b_hangar' => 0, 'metal_mine' => 20, 'small_ship_cargo' => 3, 'small_protection_shield' => 0,
            'spy_sonde' => 0);

        return array($user, $planet);
    }

    private static function assertPlaceholdersMatch(string $sql, array $params): void
    {
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $sql, $matches);
        $placeholders = array_unique(array_map(function ($name) {
            return ':' . $name;
        }, $matches[1]));
        sort($placeholders);
        $keys = array_keys($params);
        sort($keys);

        self::assertSame($placeholders, $keys, 'every placeholder has a value and every value a placeholder');
    }

    /**
     * @return array<string, string>
     */
    private static function databaseConfig(): array
    {
        return array('host' => 'localhost', 'port' => 3306, 'user' => 'game', 'userpw' => 'not-used', 'databasename' => 'game_db');
    }

    /**
     * select() over an in-memory table that understands the dumper's two query forms.
     */
    private static function batchSelect(array $table, ?string $primaryKey): callable
    {
        return function (string $sql, array $params) use ($table, $primaryKey) {
            preg_match('/LIMIT (\d+)(?: OFFSET (\d+))?;$/', $sql, $limit);
            $rows = $table;
            if ($primaryKey !== null && isset($params[':lastKey'])) {
                $rows = array_values(array_filter($rows, function ($row) use ($primaryKey, $params) {
                    return $row[$primaryKey] > $params[':lastKey'];
                }));
            }

            return array_slice($rows, isset($limit[2]) ? (int) $limit[2] : 0, (int) $limit[1]);
        };
    }

    /**
     * @param array<string, array{pk: string|null, rows: int}> $tables
     */
    private function installDumpTables(array $tables): void
    {
        $data = array();
        foreach ($tables as $name => $table) {
            $data[$name] = array();
            for ($id = 1; $id <= $table['rows']; $id++) {
                $data[$name][] = array(($table['pk'] ?? 'id') => $id, 'body' => $name . ' ' . $id);
            }
        }

        $this->db->rows = function (string $sql, array $params) use ($tables, $data) {
            if (preg_match('/^SHOW CREATE TABLE (\w+)$/', $sql, $m)) {
                return array(array('Table' => $m[1], 'Create Table' => 'CREATE TABLE `' . $m[1] . '` (`id` int(11) NOT NULL)'));
            }
            if (preg_match('/^SHOW COLUMNS FROM `(\w+)`$/', $sql, $m)) {
                return array(
                    array('Field' => $tables[$m[1]]['pk'] ?? 'id', 'Type' => 'int(11) unsigned'),
                    array('Field' => 'body', 'Type' => 'varchar(255)'),
                );
            }
            if (preg_match("/^SHOW KEYS FROM `(\w+)` WHERE Key_name = 'PRIMARY'$/", $sql, $m)) {
                return $tables[$m[1]]['pk'] === null ? array() : array(array('Column_name' => $tables[$m[1]]['pk']));
            }
            if (preg_match('/^SELECT \* FROM `(\w+)`/', $sql, $m)) {
                return self::batchSelect($data[$m[1]], $tables[$m[1]]['pk'])($sql, $params);
            }

            return array();
        };
    }

    private static function withoutDumpDate(string $dump): string
    {
        return preg_replace('/-- Dump completed on .*$/', '', $dump);
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/dbperf_' . bin2hex(random_bytes(6));
        mkdir($dir);
        $this->tempPaths[] = $dir;

        return $dir;
    }
}
