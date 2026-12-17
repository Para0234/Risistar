<?php

namespace Risistar\Tests\Unit;

use RankingDraw;

class RankingDrawTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::rootPath().'includes/classes/RankingDraw.class.php';
    }

    public function testWholePointsAndInclusiveDrawDate(): void
    {
        $today = '2026-12-14';
        $this->assertSame(
            ['ranking_draw_points' => 1000000000000, 'ranking_draw_date' => $today],
            RankingDraw::settings('1000000000000', $today, $today)
        );
        foreach (['0', '-1', '', '1.5', '20e3', '9007199254740992'] as $points) {
            $this->assertNull(RankingDraw::settings($points, $today, $today));
        }
        foreach (['', '2026-12-13', '2027-02-29', '2027-03-00', '2027-01-02T23:00'] as $date) {
            $this->assertNull(RankingDraw::settings('100', $date, $today));
        }
        $this->assertNotNull(RankingDraw::settings('100', '2028-02-29', $today));
    }
}
