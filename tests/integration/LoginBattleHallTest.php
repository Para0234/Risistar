<?php

namespace Risistar\Tests\Integration;

use BattleHall;
use ShowBattleHallPage;
use Universe;

/**
 * The public battle hall list. Its page class has the same name as the in-game one,
 * so each test loads it in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LoginBattleHallTest extends GamePageTestCase
{
    public static function setUpBeforeClass(): void
    {
        // The child process runs code read from standard input. includes/constants.php builds the
        // page URL from the script name, and Universe sends a script it takes for a subfolder to the
        // root URL, so give it the script name PHPUnit has in the main process. Any output on
        // standard error fails the child.
        if (!defined('HTTP_BASE')) {
            $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_FILENAME'] = $_SERVER['PHP_SELF'] = 'vendor/bin/phpunit';
        }
        parent::setUpBeforeClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::rootPath() . 'includes/pages/login/AbstractLoginPage.class.php';
        require_once self::rootPath() . 'includes/pages/login/ShowBattleHallPage.class.php';
    }

    public function testListShowsOnlyFightsOlderThanTheDelay(): void
    {
        $recent = md5('login-battle-hall-recent');
        $old = md5('login-battle-hall-old');
        $older = md5('login-battle-hall-older');
        $this->addToBattleHall($recent, TIMESTAMP - BattleHall::LIST_DELAY + 60, 3e15);
        $this->addToBattleHall($old, TIMESTAMP - BattleHall::LIST_DELAY - 60, 1e15);
        $this->addToBattleHall($older, TIMESTAMP - BattleHall::LIST_DELAY - 120, 2e15);

        $this->callPage($this->page(ShowBattleHallPage::class, ['getUniverseSelector']), 'show');

        $listed = array_values(array_intersect(array_column($this->assigned['hallList'], 'rid'), [$recent, $old, $older]));
        $this->assertSame([$older, $old], $listed);
    }

    private function addToBattleHall(string $reportId, int $time, float $units): void
    {
        self::$db->insert('INSERT INTO %%TOPKB%% (rid, units, result, time, universe) VALUES (:id, :units, :result, :time, :universe);', [
            ':id' => $reportId,
            ':units' => $units,
            ':result' => 'a',
            ':time' => $time,
            ':universe' => Universe::current(),
        ]);
    }
}
