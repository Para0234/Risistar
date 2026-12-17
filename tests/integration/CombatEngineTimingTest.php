<?php

namespace Risistar\Tests\Integration;

use CombatEngine;
use Config;

class CombatEngineTimingTest extends IntegrationTestCase
{
    private const STATS = ['engine' => 'ronch', 'ms' => 12.5, 'peakMb' => 1.5,
        'attackerUnits' => 3000, 'defenderUnits' => 2000, 'attackerStacks' => 3, 'defenderStacks' => 2,
        'attackerPlayers' => 1, 'defenderPlayers' => 1, 'rounds' => 4];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireDatabase();
        require_once self::rootPath() . 'includes/classes/CombatEngine.class.php';
        CombatEngine::clear();
    }

    protected function tearDown(): void
    {
        $this->timeUntil(0);
        CombatEngine::clear();
        parent::tearDown();
    }

    public function testBattlesAreOnlyTimedWhileTheStaffSwitchedItOn(): void
    {
        $this->timeUntil(0);
        CombatEngine::record(self::STATS);
        $this->assertSame([], CombatEngine::summary());

        // An expired switch is off: the timing stops by itself.
        $this->timeUntil(TIMESTAMP - 1);
        CombatEngine::record(self::STATS);
        $this->assertSame([], CombatEngine::summary());

        $this->timeUntil(TIMESTAMP + 3600);
        CombatEngine::record(self::STATS);
        CombatEngine::record(['ms' => 40.0] + self::STATS);
        $summary = CombatEngine::summary();
        $this->assertCount(1, $summary);
        $this->assertSame(2, $summary[0]['battles']);
        $this->assertEquals(40.0, $summary[0]['max']);
        $this->assertSame(1, $summary[0]['size'], '5,000 units is a medium battle');
    }

    public function testOldTimingRowsArePurged(): void
    {
        $this->timeUntil(TIMESTAMP + 3600);
        CombatEngine::record(self::STATS);
        self::$db->update('UPDATE %%COMBAT_TELEMETRY%% SET `time` = :old;', [':old' => TIMESTAMP - 15 * 86400]);
        CombatEngine::record(self::STATS);

        CombatEngine::purge(TIMESTAMP);

        $this->assertSame(1, CombatEngine::summary()[0]['battles']);
    }

    private function timeUntil(int $until): void
    {
        $config = Config::get(ROOT_UNI);
        $config->combat_telemetry_until = $until;
        $config->save();
    }
}
