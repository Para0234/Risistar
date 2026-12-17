<?php

namespace Risistar\Tests\Unit;

use MissionCaseSpy;

/**
 * What a spy report shows from the probes sent and both spy technologies; probes above
 * MissionCaseSpy::MAX_PROBES see no more.
 */
class SpyVisibilityTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseSpy.class.php';
    }

    public function testProbesAboveTheCapSeeNoMore(): void
    {
        $this->assertSame(MissionCaseSpy::getSpyVisibility(MissionCaseSpy::MAX_PROBES, 5, 10), MissionCaseSpy::getSpyVisibility(1000, 5, 10));
        $this->assertSame(MissionCaseSpy::getSpyVisibility(MissionCaseSpy::MAX_PROBES, 4, 10), MissionCaseSpy::getSpyVisibility(MissionCaseSpy::MAX_PROBES + 1, 4, 10));
    }

    public function testAMissingTechnologyCountsAsLevelOne(): void
    {
        $this->assertSame(MissionCaseSpy::getSpyVisibility(5, 1, 3), MissionCaseSpy::getSpyVisibility(5, 0, 3));
    }
}
