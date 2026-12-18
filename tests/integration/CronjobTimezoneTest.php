<?php

namespace Risistar\Tests\Integration;

use Config;
use Cronjob;

/**
 * Cron hours are read in the game's timezone, even when the installer or the upgrade recomputes them on the server clock.
 */
class CronjobTimezoneTest extends IntegrationTestCase
{
    private array $saved = array();
    private string $savedGameTimezone = '';
    private string $savedServerTimezone = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/Cronjob.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireDatabase();
        $this->saved = self::$db->select('SELECT cronjobID, nextTime FROM %%CRONJOBS%%;');
        $this->savedGameTimezone = Config::get()->timezone;
        $this->savedServerTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        if (self::$db !== null) {
            foreach ($this->saved as $row) {
                self::$db->update('UPDATE %%CRONJOBS%% SET nextTime = :nextTime WHERE cronjobID = :id;', array(
                    ':nextTime' => $row['nextTime'],
                    ':id' => $row['cronjobID'],
                ));
            }
        }
        Config::get()->timezone = $this->savedGameTimezone;
        date_default_timezone_set($this->savedServerTimezone);
        parent::tearDown();
    }

    public function testTheDarkMatterRoundRunsAt23InTheGameTimezoneOnAUtcServer(): void
    {
        $job = self::$db->selectSingle("SELECT cronjobID FROM %%CRONJOBS%% WHERE name = 'DMForMail';");
        $this->assertNotEmpty($job['cronjobID'] ?? null, 'install.sql ships the DMForMail cronjob');

        // A scheduled job (not yet due): a due one keeps its time through a full recalculation.
        self::$db->update('UPDATE %%CRONJOBS%% SET nextTime = :t WHERE cronjobID = :id;', array(':t' => TIMESTAMP + 3600, ':id' => $job['cronjobID']));
        Config::get()->timezone = 'Europe/Paris';
        date_default_timezone_set('UTC');
        Cronjob::reCalculateCronjobs();

        $nextTime = (int) self::$db->selectSingle('SELECT nextTime FROM %%CRONJOBS%% WHERE cronjobID = :id;', array(
            ':id' => $job['cronjobID'],
        ), 'nextTime');
        $paris = (new \DateTime('@' . $nextTime))->setTimezone(new \DateTimeZone('Europe/Paris'));
        $this->assertSame('23:00', $paris->format('H:i'));
        $this->assertGreaterThan(TIMESTAMP, $nextTime);
        $this->assertSame('UTC', date_default_timezone_get(), 'the server clock is given back');
    }
}
