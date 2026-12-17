<?php

namespace Risistar\Tests\Integration;

use DumpCronjob;
use Exception;
use SQLDumper;

/**
 * The weekly backup job against the test database: what run() leaves in includes/backups/.
 */
class DumpCronjobTest extends IntegrationTestCase
{
    private string $dir = '';
    private string $file = '';
    private array $created = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/cronjob/DumpCronjob.class.php';
        require_once self::rootPath() . 'includes/classes/SQLDumper.class.php';
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
        $this->dir = self::rootPath() . DumpCronjob::BACKUP_DIR;
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
        // run() rotates the real backup folder: never run where weekly backups already exist.
        $this->assertEmpty(glob($this->dir . DumpCronjob::FILE_PREFIX . '*'), 'includes/backups/ already holds weekly backups: run the test on a copy of the tree.');
        $this->file = $this->dir . DumpCronjob::FILE_PREFIX . date('d_m_Y_H_i_s', TIMESTAMP) . '.sql.gz';
        $this->created = [$this->file];
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** run() with a dumper that writes $content to the file, then throws $error when given. */
    private function runWith(string $content, ?string $error = null): void
    {
        $job = new class ($content, $error) extends DumpCronjob {
            public function __construct(private string $content, private ?string $error)
            {
            }

            protected function createDumper()
            {
                return new class ($this->content, $this->error) extends SQLDumper {
                    public function __construct(private string $content, private ?string $error)
                    {
                    }

                    public function dumpTablesToFile($dbTables, $filePath)
                    {
                        file_put_contents($filePath, gzencode($this->content));
                        if ($this->error !== null) {
                            throw new Exception($this->error);
                        }
                        return true;
                    }
                };
            }
        };
        $job->run();
    }

    public function testRunWritesACompleteGzipDumpOfTheGameTables(): void
    {
        (new DumpCronjob())->run();

        $this->assertFileExists($this->file);
        $sql = gzdecode((string) file_get_contents($this->file));
        $this->assertIsString($sql, 'a valid gzip file');
        $this->assertTrue(SQLDumper::isCompleteDump($this->file));
        foreach (['users', 'planets', 'config'] as $table) {
            $this->assertMatchesRegularExpression('/CREATE TABLE `' . preg_quote(DB_PREFIX . $table, '/') . '`/', $sql, $table);
        }
        $this->assertStringContainsString('INSERT INTO `' . DB_PREFIX . 'config`', $sql);
    }

    public function testAnIncompleteDumpIsRemoved(): void
    {
        try {
            $this->runWith("CREATE TABLE `x` (\n");
            $this->fail('An incomplete dump was accepted.');
        } catch (Exception $e) {
            $this->assertStringContainsString('incomplete', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->file);
    }

    public function testACompleteDumpIsKeptWhenTheDumperStillReportsAnError(): void
    {
        try {
            $this->runWith("SELECT 1;\n-- Dump completed on 2026-12-10 01:30:00\n", 'gzip warning');
            $this->fail('The error was swallowed.');
        } catch (Exception $e) {
            $this->assertSame('gzip warning', $e->getMessage());
        }
        $this->assertFileExists($this->file);
        $this->assertTrue(SQLDumper::isCompleteDump($this->file));
    }

    public function testAfterADumpOnlyTheNewestWeeklyBackupsStay(): void
    {
        $old = [];
        for ($week = 1; $week <= DumpCronjob::KEEP_BACKUPS; $week++) {
            $path = $this->dir . DumpCronjob::FILE_PREFIX . date('d_m_Y_H_i_s', TIMESTAMP - $week * 7 * 86400) . '.sql.gz';
            file_put_contents($path, 'x');
            touch($path, TIMESTAMP - $week * 7 * 86400);
            $old[$week] = $path;
        }
        // A backup made from the admin page, older than all of them.
        $manual = $this->dir . '2MoonsBackup_' . date('d_m_Y_H_i_s', TIMESTAMP - 365 * 86400) . '.sql';
        file_put_contents($manual, 'keep');
        touch($manual, TIMESTAMP - 365 * 86400);
        $this->created = array_merge($this->created, array_values($old), [$manual]);

        $this->runWith("SELECT 1;\n-- Dump completed on 2026-12-10 01:30:00\n");

        $this->assertFileExists($this->file);
        $this->assertFileDoesNotExist($old[DumpCronjob::KEEP_BACKUPS], 'the oldest weekly backup goes');
        for ($week = 1; $week < DumpCronjob::KEEP_BACKUPS; $week++) {
            $this->assertFileExists($old[$week]);
        }
        $this->assertFileExists($manual);
    }
}
