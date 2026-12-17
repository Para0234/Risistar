<?php

namespace Risistar\Tests;

use PHPUnit\Framework\TestCase;
use Database;
use Cronjob;

class CronjobTest extends TestCase
{
    /** True when this class added cronjob #1, which a fresh install no longer has. */
    private static bool $addedJob = false;

    public static function setUpBeforeClass(): void
    {
        if (!defined('ROOT_PATH')) {
            define('ROOT_PATH', dirname(__DIR__) . '/');
        }
        if (!defined('MODE')) {
            define('MODE', 'TEST');
        }

        if (!defined('TIMESTAMP')) {
            define('TIMESTAMP', time());
        }

        require_once ROOT_PATH . 'includes/constants.php';
        require_once ROOT_PATH . 'includes/classes/Database.class.php';
        require_once ROOT_PATH . 'includes/classes/Cronjob.class.php';

        // The tests lock and run cronjob #1. Season 20 removed the referral job that held that id
        // (migration_10) and its class, so the row is added for the test, on a class that has no file:
        // running it fails the way a broken job does, and nothing else happens.
        $db = Database::get();
        if (!$db->selectSingle('SELECT cronjobID FROM %%CRONJOBS%% WHERE cronjobID = 1;')) {
            $db->insert("INSERT INTO %%CRONJOBS%% (`cronjobID`, `name`, `isActive`, `min`, `hours`, `dom`, `month`, `dow`, `class`, `nextTime`)
                VALUES (1, 'test', 1, '*', '*', '*', '*', '*', 'MissingTestCronjob', 0);");
            self::$addedJob = true;
        }
    }

    protected function tearDown(): void
    {
        Database::get()->update("UPDATE %%CRONJOBS%% SET `lock` = NULL, lockedAt = NULL WHERE cronjobID = 1;");
    }

    public static function tearDownAfterClass(): void
    {
        Database::get()->update("UPDATE %%CRONJOBS%% SET `lock` = NULL, lockedAt = NULL;");
        if (self::$addedJob) {
            Database::get()->delete('DELETE FROM %%CRONJOBS%% WHERE cronjobID = 1;');
            self::$addedJob = false;
        }
    }

    public function testLockedCronjobIsIgnoredAndFailsToExecute()
    {
        $db = Database::get();

        // Recent lock with an old nextTime: reproduces overnight late start.
        // clearStaleLocks must use lockedAt, not nextTime, so this lock stays.
        $oldNextTime = time() - 3600;
        $recentLockedAt = time() - 120;
        $fakeLock = md5('recent_cronjob_lock_1');

        $db->update("UPDATE %%CRONJOBS%% SET `lock` = :lock, lockedAt = :lockedAt, `nextTime` = :nextTime WHERE cronjobID = 1;", [
            ':lock'     => $fakeLock,
            ':lockedAt' => $recentLockedAt,
            ':nextTime' => $oldNextTime,
        ]);

        $jobsTodo = Cronjob::getDueJobs();

        $this->assertNotContains(1, $jobsTodo, "Cronjob #1 should be omitted from getDueJobs() when locked recently.");

        $executed = Cronjob::execute(1);
        $this->assertFalse($executed, "Cronjob #1 should fail to execute when locked recently (< 15 min).");

        $currentLock = $db->selectSingle("SELECT `lock` FROM %%CRONJOBS%% WHERE cronjobID = 1;", [], 'lock');
        $this->assertSame($fakeLock, $currentLock, "Recent lock must not be cleared just because nextTime is old.");
    }

    public function testStaleLockAutoReleaseAndRecovery()
    {
        $db = Database::get();

        $staleTime = time() - 3600;
        $staleLock = md5('stale_lock_token');

        $db->update("UPDATE %%CRONJOBS%% SET `lock` = :lock, lockedAt = :lockedAt, `nextTime` = :nextTime WHERE cronjobID = 1;", [
            ':lock'     => $staleLock,
            ':lockedAt' => $staleTime,
            ':nextTime' => $staleTime,
        ]);

        // Still asked for, or no page would call cronjob.php and the lock would stay for ever.
        $this->assertContains(1, Cronjob::getDueJobs());
        Cronjob::clearStaleLocks(900);

        $currentLock = $db->selectSingle("SELECT `lock` FROM %%CRONJOBS%% WHERE cronjobID = 1;", [], 'lock');
        $this->assertNull($currentLock, "Stale lock should be automatically cleared.");

        $currentLockedAt = $db->selectSingle("SELECT lockedAt FROM %%CRONJOBS%% WHERE cronjobID = 1;", [], 'lockedAt');
        $this->assertNull($currentLockedAt, "lockedAt should be cleared with the stale lock.");

        $jobsTodo = Cronjob::getDueJobs();
        $this->assertContains(1, $jobsTodo, "Job #1 should be in getDueJobs() after stale lock is cleared.");
    }

    public function testOrphanLockWithoutLockedAtIsCleared()
    {
        $db = Database::get();

        $orphanLock = md5('orphan_lock_token');

        $db->update("UPDATE %%CRONJOBS%% SET `lock` = :lock, lockedAt = NULL, `nextTime` = :nextTime WHERE cronjobID = 1;", [
            ':lock'     => $orphanLock,
            ':nextTime' => time() - 100,
        ]);

        Cronjob::clearStaleLocks(900);

        $currentLock = $db->selectSingle("SELECT `lock` FROM %%CRONJOBS%% WHERE cronjobID = 1;", [], 'lock');
        $this->assertNull($currentLock, "Pre-migration / orphan locks with lockedAt NULL should be cleared.");
    }

    public function testTaskExceptionIsCaughtAndLockIsReleased()
    {
        $db = Database::get();

        $db->update("UPDATE %%CRONJOBS%% SET `lock` = NULL, lockedAt = NULL, `nextTime` = :nextTime WHERE cronjobID = 1;", [
            ':nextTime' => time() - 100
        ]);

        // Job #1 has no class file: the failure is logged, not thrown.
        $log = tempnam(sys_get_temp_dir(), 'cron');
        $savedLog = ini_set('error_log', $log);
        try {
            $executed = Cronjob::execute(1);
        } finally {
            ini_set('error_log', $savedLog);
        }
        $logged = file_get_contents($log);
        unlink($log);
        $this->assertTrue($executed, "A due cronjob that fails still counts as executed.");
        $this->assertStringContainsString('Cronjob #1 (MissingTestCronjob) failed', $logged);

        $row = $db->selectSingle("SELECT `lock`, lockedAt, nextTime FROM %%CRONJOBS%% WHERE cronjobID = 1;");
        $this->assertNull($row['lock'], "Lock should be released to NULL in finally block.");
        $this->assertNull($row['lockedAt'], "lockedAt should be released to NULL in finally block.");
        $this->assertGreaterThan(TIMESTAMP, (int) $row['nextTime'], "The failed job moves on to its next slot.");
    }

    /** At 00:19 a five-minute cron runs next at 00:20 the same day: hour 0 is a valid hour, not +24 h. */
    public function testOldBuggyLogicBehaviorVsFixed()
    {
        require_once ROOT_PATH . 'includes/libs/tdcron/class.tdcron.php';
        $at = strtotime('2026-08-02 00:19:00');

        $this->assertEquals(strtotime('2026-08-02 00:20:00'), \tdCron::getNextOccurrence('*/5 * * * *', $at + 60));
    }
}
