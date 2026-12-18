<?php

namespace Risistar\Tests\Unit;

class RonchTest extends UnitTestCase
{
    private const BATTLE_REPORT = \BattleReport::class;

    const ID_LIGHT_HUNTER = 202;
    const ID_HEAVY_HUNTER = 203;
    const ID_CRUISER = 204;
    const ID_BATTLESHIP = 207;
    const ID_BATTLECRUISER = 215;

    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath() . 'includes/libs/ronch/utils/includer.php';
        require_once self::rootPath() . 'includes/libs/ronch/tests/runnable/langs/MoonsLangImplementation.php';

        if (!\LangManager::getInstance()->implementationExist()) {
            \LangManager::getInstance()->setImplementation(new \MoonsLangImplementation());
        }
    }

    public function testAttackerDebrisCountsEachFleetOnce()
    {
        require_once self::rootPath() . 'includes/classes/Database.class.php';
        $db = $this->createMock(\Database::class);
        $db->method('selectSingle')->willReturn(['nodebris' => 0]);
        $instance = new \ReflectionProperty(\Database::class, 'instance');
        $previous = $instance->getValue();
        $instance->setValue(null, $db);
        try {
            $report = $this->createPartialMock(self::BATTLE_REPORT, ['getAttackersLostUnits']);
            $report->method('getAttackersLostUnits')->willReturn([
                1 => [
                    1 => ['Ship' => [202 => [100, 40]]],
                    2 => ['Ship' => [203 => [60, 20]]],
                ],
                2 => [3 => ['Ship' => [204 => [40, 100]]]],
            ]);
            $this->assertEquals([100, 80], $report->getAttackerDebris());
        } finally {
            $instance->setValue(null, $previous);
        }
    }
}
