<?php

namespace Risistar\Tests\Unit;

use MissionCaseSpy;
use SimulatorTools;

/**
 * Probes the Sondes simulator shows for each part of a spy report, from MissionCaseSpy, and the production
 * formulas it hands to the browser.
 */
class SimulatorProbesTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . "includes/classes/class.MissionFunctions.php";
        require_once self::rootPath() . "includes/classes/missions/Mission.interface.php";
        require_once self::rootPath() . "includes/classes/missions/MissionCaseSpy.class.php";
        require_once self::rootPath() . "includes/classes/SimulatorTools.class.php";
    }

    public function testTheTableByGapMatchesTheMissionAtAnyLevel(): void
    {
        $gaps = SimulatorTools::probes()["gaps"];
        $low = min(array_keys($gaps));
        $high = max(array_keys($gaps));
        foreach ([[0, 3], [4, 4], [8, 11], [11, 8], [3, 20], [20, 3], [9, 14]] as [$sender, $target]) {
            $gap = max($sender, MissionCaseSpy::MIN_LEVEL) - max($target, MissionCaseSpy::MIN_LEVEL);
            $this->assertSame(MissionCaseSpy::probesNeeded($sender, $target), $gaps[min(max($gap, $low), $high)], "$sender vs $target");
        }
    }

    public function testProductionFormulasBecomeJavascriptAndNothingElseDoes(): void
    {
        $this->assertSame("(30 * v.BuildLevel * Math.pow(1.05 + v.BuildEnergy * 0.01, v.BuildLevel)) * (0.1 * v.BuildLevelFactor)",
            SimulatorTools::jsFormula("(30 * \$BuildLevel * pow(1.05 + \$BuildEnergy * 0.01, \$BuildLevel)) * (0.1 * \$BuildLevelFactor);"));
        $this->assertSame("((v.BuildTemp + 160) / 6) * v.BuildLevel", SimulatorTools::jsFormula("((\$BuildTemp + 160) / 6) * \$BuildLevel"));
        foreach (["system(\"id\")", "\$USER[\"id\"] * 2", "1; alert(1)", "\$BuildLevel . \"x\"", "v.constructor", ""] as $code) {
            $this->assertNull(SimulatorTools::jsFormula($code), $code);
        }
    }
}
