<?php

namespace Risistar\Tests\Unit;

use Exception;
use SQLDumper;

// The test doubles below extend SQLDumper when this file is loaded.
require_once dirname(__DIR__, 2) . '/includes/classes/SQLDumper.class.php';

/** A mysqldump run replaced by a script: each call writes a file and returns the shell output. */
class ScriptedSQLDumper extends SQLDumper
{
    /** @var array<int, callable(string $command): ?string> */
    public array $runs = array();
    public array $commands = array();

    protected function runShell($command)
    {
        $this->commands[] = $command;
        $run = array_shift($this->runs);
        return $run($command);
    }
}

/** dumpTablesToFile() with the native and PHP dumpers replaced. */
class FallbackSQLDumper extends SQLDumper
{
    public ?string $nativeError = null;
    public ?string $phpError = null;
    public array $calls = array();

    protected function canNative($command)
    {
        return true;
    }

    protected function nativeDumpToFile($dbTables, $filePath)
    {
        $this->calls[] = 'native';
        file_put_contents($filePath, "-- partial\n");
        if ($this->nativeError !== null) {
            throw new Exception($this->nativeError);
        }
        return '';
    }

    protected function softwareDumpToFile($dbTables, $filePath)
    {
        $this->calls[] = 'php';
        if ($this->phpError !== null) {
            throw new Exception($this->phpError);
        }
        file_put_contents($filePath, "SELECT 1;\r\n-- Dump completed on 2026-08-12 01:30:00");
        return true;
    }
}

/**
 * Backups are judged by their last line and the exit status of mysqldump and gzip,
 * not by what mysqldump prints on stderr.
 */
class SQLDumperCompletionTest extends UnitTestCase
{
    private const COMPLETE = "-- MySQL dump 10.13\n\nINSERT INTO `uni1_users` VALUES (1);\n-- Dump completed on 2026-12-08 21:00:00\n";
    private const TABLESPACES_WARNING = "mysqldump: Error: 'Access denied; you need (at least one of) the PROCESS privilege(s) for this operation' when trying to dump tablespaces";
    private const FLUSH_ERROR = "mysqldump: Couldn't execute 'FLUSH TABLES WITH READ LOCK': Access denied; you need (at least one of) the RELOAD or FLUSH_TABLES privilege(s) for this operation (1227)";

    private array $tempPaths = array();
    private array $loggedErrors = array();
    private $previousErrorLog;

    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/SQLDumper.class.php';
    }

    protected function setUp(): void
    {
        // error_log() goes to a temporary file so the warnings can be checked.
        $log = $this->tempDir() . '/php-error.log';
        $this->previousErrorLog = ini_set('error_log', $log);
        $this->loggedErrors = array($log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);
        foreach (array_reverse($this->tempPaths) as $dir) {
            foreach ((array) glob($dir . '/*') as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }

    public function testDumpCommandKeepsTheExitStatusOfMysqldumpBehindGzip(): void
    {
        $gz = SQLDumper::buildNativeDumpCommand(self::config(), '', array('uni1_users'), 'b.sql.gz');
        $plain = SQLDumper::buildNativeDumpCommand(self::config(), '', array('uni1_users'), 'b.sql');
        $locked = SQLDumper::buildNativeDumpCommand(self::config(), '', array('uni1_users'), 'b.sql', false);

        $this->assertStringStartsWith('{ { mysqldump ', $gz);
        $this->assertStringContainsString("; echo 2moons-exit:mysqldump=\$? >&2; } | gzip -6 > ".escapeshellarg('b.sql.gz')."; echo 2moons-exit:gzip=\$? >&2; } 2>&1", $gz);
        $this->assertStringEndsWith(" > ".escapeshellarg('b.sql')."; echo 2moons-exit:mysqldump=\$? >&2; } 2>&1", $plain);
        foreach (array($gz, $plain, $locked) as $command) {
            $this->assertStringContainsString(' --no-tablespaces ', $command);
            $this->assertStringNotContainsString('pipefail', $command, 'plain POSIX sh');
        }
        $this->assertStringContainsString(' --single-transaction ', $plain);
        $this->assertStringContainsString(' --set-gtid-purged=OFF ', $plain);
        $this->assertStringNotContainsString('--single-transaction', $locked);
        $this->assertStringNotContainsString('gtid', SQLDumper::buildNativeDumpCommand(self::config(), '', array('t'), 'b.sql', true, false));
    }

    public function testClientWithoutGtidOptionDumpsAgainWithoutIt(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new ScriptedSQLDumper();
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode(''));
            return "mysqldump: unknown variable 'set-gtid-purged=OFF'\n2moons-exit:mysqldump=7\n2moons-exit:gzip=0\n";
        };
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode(self::COMPLETE));
            return "2moons-exit:mysqldump=0\n2moons-exit:gzip=0\n";
        };

        $dumper->runNativeDump(self::config(), '', array('uni1_users'), $file);

        $this->assertCount(2, $dumper->commands);
        $this->assertStringNotContainsString('gtid', $dumper->commands[1]);
        $this->assertStringContainsString(' --single-transaction ', $dumper->commands[1], 'still one snapshot');
    }

    public function testOutputIsSplitIntoMessagesAndExitStatus(): void
    {
        $run = SQLDumper::parseDumpOutput(self::TABLESPACES_WARNING . "\n2moons-exit:mysqldump=0\n2moons-exit:gzip=0\n");
        $this->assertSame(self::TABLESPACES_WARNING, $run['messages']);
        $this->assertSame(array('mysqldump' => 0, 'gzip' => 0), $run['exit']);

        $this->assertSame(array('messages' => '', 'exit' => array('mysqldump' => null, 'gzip' => null)), SQLDumper::parseDumpOutput(null));
        $this->assertSame(2, SQLDumper::parseDumpOutput("x\n2moons-exit:mysqldump=2")['exit']['mysqldump']);
    }

    public function testCompleteDumpIsRecognisedPlainAndCompressed(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/a.sql', self::COMPLETE);
        file_put_contents($dir . '/a.sql.gz', gzencode(str_repeat("INSERT INTO t VALUES (1);\n", 200000) . self::COMPLETE));
        file_put_contents($dir . '/php.sql.gz', gzencode("SELECT 1;\r\n-- Dump completed on 2026-12-08 21:00:00"));

        $this->assertTrue(SQLDumper::isCompleteDump($dir . '/a.sql'));
        $this->assertTrue(SQLDumper::isCompleteDump($dir . '/a.sql.gz'));
        $this->assertTrue(SQLDumper::isCompleteDump($dir . '/php.sql.gz'), 'the PHP dumper ends without a new line');
    }

    public function testEmptyOrCutDumpIsNotComplete(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/empty.sql.gz', gzencode(''));
        file_put_contents($dir . '/cut.sql.gz', gzencode("-- MySQL dump 10.13\nINSERT INTO `uni1_users` VALUES (1),"));
        file_put_contents($dir . '/cut.sql', "-- MySQL dump 10.13\n-- Dump completed on 2026-12-08\nINSERT INTO t VALUES (1);\n");
        file_put_contents($dir . '/zero.sql', '');

        $this->assertGreaterThan(0, filesize($dir . '/empty.sql.gz'), 'an empty .gz is not 0 bytes');
        foreach (array('empty.sql.gz', 'cut.sql.gz', 'cut.sql', 'zero.sql', 'missing.sql.gz') as $name) {
            $this->assertFalse(SQLDumper::isCompleteDump($dir . '/' . $name), $name);
        }
    }

    public function testCompleteBackupIsKeptDespiteWarnings(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new ScriptedSQLDumper();
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode(self::COMPLETE));
            return self::TABLESPACES_WARNING . "\n2moons-exit:mysqldump=0\n2moons-exit:gzip=0\n";
        };

        $messages = $dumper->runNativeDump(self::config(), '', array('uni1_users'), $file);

        $this->assertSame(self::TABLESPACES_WARNING, $messages);
        $this->assertTrue(SQLDumper::isCompleteDump($file), 'the backup is kept');
        $this->assertCount(1, $dumper->commands);
        $this->assertStringContainsString('PROCESS privilege', $this->loggedText(), 'the warning is logged');
    }

    public function testFailedMysqldumpRemovesTheFileEvenWhenGzipSucceeded(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new ScriptedSQLDumper();
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode("-- MySQL dump 10.13\nINSERT INTO t VALUES (1),"));
            return "mysqldump: Error 2013: Lost connection to MySQL server during query\n2moons-exit:mysqldump=2\n2moons-exit:gzip=0\n";
        };

        try {
            $dumper->runNativeDump(self::config(), '', array('uni1_users'), $file);
            $this->fail('the failure is reported');
        } catch (Exception $e) {
            $this->assertStringContainsString('Lost connection', $e->getMessage());
            $this->assertStringContainsString('mysqldump=2', $e->getMessage());
        }
        $this->assertFileDoesNotExist($file);
        $this->assertCount(1, $dumper->commands, 'no retry for other errors');
    }

    public function testNonZeroExitWithACompleteFileIsStillAFailure(): void
    {
        $file = $this->tempDir() . '/b.sql';
        $dumper = new ScriptedSQLDumper();
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, self::COMPLETE);
            return "2moons-exit:mysqldump=5\n";
        };

        $this->expectException(Exception::class);
        $dumper->runNativeDump(self::config(), '', array('uni1_users'), $file);
    }

    public function testRefusedSingleTransactionDumpsAgainWithTableLocks(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new ScriptedSQLDumper();
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode(''));
            return self::FLUSH_ERROR . "\n2moons-exit:mysqldump=2\n2moons-exit:gzip=0\n";
        };
        $dumper->runs[] = function () use ($file) {
            file_put_contents($file, gzencode(self::COMPLETE));
            return "2moons-exit:mysqldump=0\n2moons-exit:gzip=0\n";
        };

        $this->assertSame('', $dumper->runNativeDump(self::config(), '', array('uni1_users'), $file));

        $this->assertCount(2, $dumper->commands);
        $this->assertStringContainsString(' --single-transaction ', $dumper->commands[0]);
        $this->assertStringNotContainsString('--single-transaction', $dumper->commands[1]);
        $this->assertStringContainsString(' --set-gtid-purged=OFF ', $dumper->commands[1]);
        $this->assertTrue(SQLDumper::isCompleteDump($file));
    }

    public function testFailedNativeDumpFallsBackToThePhpDumper(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new FallbackSQLDumper();
        $dumper->nativeError = 'mysqldump: Got error: 1045: Access denied';

        $this->assertTrue($dumper->dumpTablesToFile(array('uni1_users'), $file));

        $this->assertSame(array('native', 'php'), $dumper->calls);
        $this->assertStringContainsString('-- Dump completed', file_get_contents($file));
        $this->assertStringContainsString('1045', $this->loggedText());

        // A working native dump does not run the PHP dumper.
        $working = new FallbackSQLDumper();
        $working->dumpTablesToFile(array('uni1_users'), $this->tempDir() . '/c.sql.gz');
        $this->assertSame(array('native'), $working->calls);
    }

    public function testBothDumpersFailingReportsBothErrors(): void
    {
        $file = $this->tempDir() . '/b.sql.gz';
        $dumper = new FallbackSQLDumper();
        $dumper->nativeError = 'mysqldump: Got error: 1045: Access denied';
        $dumper->phpError = 'Can not write the backup file';

        try {
            $dumper->dumpTablesToFile(array('uni1_users'), $file);
            $this->fail('the failure is reported');
        } catch (Exception $e) {
            $this->assertStringContainsString('1045', $e->getMessage());
            $this->assertStringContainsString('Can not write the backup file', $e->getMessage());
        }
        $this->assertFileDoesNotExist($file, 'the partial native file is removed');
    }

    private static function config(): array
    {
        return array('host' => 'db', 'port' => 3306, 'user' => 'game', 'userpw' => 'x', 'databasename' => 'game_db');
    }

    private function loggedText(): string
    {
        return (string) @file_get_contents($this->loggedErrors[0]);
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/sqldumper_' . bin2hex(random_bytes(6));
        mkdir($dir);
        $this->tempPaths[] = $dir;

        return $dir;
    }
}
