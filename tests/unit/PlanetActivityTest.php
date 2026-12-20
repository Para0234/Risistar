<?php

namespace Risistar\Tests\Unit;

use PlanetActivity;

class PlanetActivityTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath() . 'includes/classes/PlanetActivity.class.php';
    }

    public function testStepsAreRisingMinutesOrRefused(): void
    {
        $this->assertSame([5, 10, 60], PlanetActivity::steps('60, 5,10,5'));
        foreach (['', '5,', '0,5', '5,abc', '-5', '1441', '5;10'] as $bad) {
            $this->assertSame([], PlanetActivity::steps($bad), $bad);
        }
    }

    public function testTheLabelIsTheFirstStepAboveTheMinutes(): void
    {
        $LNG = ['spy_activity_under' => '<%d', 'spy_activity_over' => '>%d'];
        $labels = array_map(fn($m) => PlanetActivity::label($m, '5,15', $LNG), [0, 4, 5, 14, 15, 9000]);
        $this->assertSame(['<5', '<5', '<15', '<15', '>15', '>15'], $labels);
        // A broken setting falls back on the default steps.
        $this->assertSame('<10', PlanetActivity::label(7, 'x', $LNG));
    }
}
