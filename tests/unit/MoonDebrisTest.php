<?php

namespace Risistar\Tests\Unit;

class MoonDebrisTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseAttack.class.php';
    }

    public function testANewMoonTakesItsShareOfTheDebrisField(): void
    {
        $this->assertSame(500000.0, \MissionCaseAttack::debrisLeftByMoon(1000000, 50));
        $this->assertSame(0.0, \MissionCaseAttack::debrisLeftByMoon(1000000, 100));
        $this->assertSame(1000000.0, \MissionCaseAttack::debrisLeftByMoon(1000000, 0));
        // Whole units only, and the share stays between 0 and 100 %.
        $this->assertSame(12.0, \MissionCaseAttack::debrisLeftByMoon(25, 50));
        $this->assertSame(0.0, \MissionCaseAttack::debrisLeftByMoon(1000, 250));
        $this->assertSame(1000.0, \MissionCaseAttack::debrisLeftByMoon(1000, -5));
    }
}
