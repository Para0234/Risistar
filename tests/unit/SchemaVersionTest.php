<?php

namespace Risistar\Tests\Unit;

/**
 * The upgrade (install/index.php) runs every migration_N.sql above the database version up to
 * DB_VERSION_REQUIRED, and common.php sends a database below that version to the upgrade. So a fresh
 * install must start at DB_VERSION_REQUIRED, and DB_VERSION_REQUIRED must reach the last migration.
 */
class SchemaVersionTest extends UnitTestCase
{
    public function testFreshInstallStartsAtTheRequiredVersion(): void
    {
        $install = (string) file_get_contents(self::rootPath() . 'install/install.sql');

        $this->assertSame(
            1,
            preg_match('/INSERT INTO `%PREFIX%system` \(`dbVersion`\) VALUES\s*\((\d+)\);/', $install, $match),
            'install.sql sets the dbVersion once'
        );
        $this->assertSame(self::requiredVersion(), (int) $match[1]);
    }

    public function testRequiredVersionIsTheHighestMigration(): void
    {
        $numbers = array();
        foreach (glob(self::rootPath() . 'install/migrations/migration_*.sql') ?: array() as $path) {
            $this->assertSame(1, preg_match('/migration_(\d+)\.sql$/', $path, $match), basename($path));
            $numbers[] = (int) $match[1];
        }

        $this->assertNotEmpty($numbers);
        // Gaps are allowed; a migration above the version would never run.
        $this->assertSame(max($numbers), self::requiredVersion());
    }

    private static function requiredVersion(): int
    {
        $source = (string) file_get_contents(self::rootPath() . 'includes/dbtables.php');
        self::assertSame(1, preg_match("/define\\('DB_VERSION_REQUIRED',\\s*(\\d+)\\);/", $source, $match));

        return (int) $match[1];
    }
}
