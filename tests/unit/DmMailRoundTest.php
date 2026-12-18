<?php

namespace Risistar\Tests\Unit;

use DmMailCronjob;

/**
 * The 23:00 round of the Boîte aux Lettres: [level, gauge, dark matter] after the round. The gauge holds
 * the dark matter kept at the rounds of the current level, out of 100 x the level.
 */
class DmMailRoundTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        require_once self::rootPath() . 'includes/classes/cronjob/DmMailCronjob.class.php';
    }

    public function testTheGaugeIsTheRoundCap(): void
    {
        $this->assertSame(['progress' => 150, 'cap' => 300, 'percent' => 50], DmMailCronjob::gauge(3, 150));
        $this->assertSame(['progress' => 0, 'cap' => 0, 'percent' => 0], DmMailCronjob::gauge(0, 40));
        // A round that fills the gauge raises the box.
        $this->assertSame(4, DmMailCronjob::round(3, 150, DmMailCronjob::gauge(3, 150)['cap'] - 150)[0]);
    }

    public function testANewPlayerGetsTheFirstHundredAtTheFirstRound(): void
    {
        $this->assertSame([1, 0, 100], DmMailCronjob::round(1, 0, 0));
    }

    public function testKeepingEverythingRaisesTheBoxAtOnce(): void
    {
        $this->assertSame([2, 0, 200], DmMailCronjob::round(1, 0, 100));
    }

    public function testKeepingHalfTwiceRaisesTheBoxAtTheSecondRound(): void
    {
        [$level, $progress, $darkMatter] = DmMailCronjob::round(2, 0, 100);
        $this->assertSame([2, 100, 200], [$level, $progress, $darkMatter]);

        $this->assertSame([3, 0, 300], DmMailCronjob::round($level, $progress, 100));
    }

    public function testSpendingEverythingKeepsTheGauge(): void
    {
        $this->assertSame([3, 150, 300], DmMailCronjob::round(3, 150, 0));
    }

    public function testAGiftAboveTheCapCountsAsOneFullRound(): void
    {
        $this->assertSame([3, 0, 300], DmMailCronjob::round(2, 0, 5000));
        $this->assertSame([3, 0, 300], DmMailCronjob::round(2, 150, 5000));
    }

    public function testNegativeOrFractionalDarkMatter(): void
    {
        $this->assertSame([3, 0, 300], DmMailCronjob::round(3, 0, -40));
        $this->assertSame([3, 99, 300], DmMailCronjob::round(3, 0, 99.9));
        $this->assertSame([3, 99, 300], DmMailCronjob::round(3, 0, '99'));
    }

    public function testTheBoxStopsAtTheLastLevel(): void
    {
        $this->assertSame([DmMailCronjob::MAX_LEVEL, 0, DmMailCronjob::MAX_LEVEL * 100], DmMailCronjob::round(DmMailCronjob::MAX_LEVEL, 0, DmMailCronjob::MAX_LEVEL * 100));
    }

    public function testACarriedSurplusStartsTheNextGauge(): void
    {
        // 200 of 300 kept, then 300 more: full, and 200 go on the gauge of level 4.
        $this->assertSame([4, 200, 400], DmMailCronjob::round(3, 200, 300, DmMailCronjob::MODE_GAUGE, true));
        $this->assertSame([4, 0, 400], DmMailCronjob::round(3, 200, 300, DmMailCronjob::MODE_GAUGE, false));
    }

    public function testTheS19ModeRaisesTheBoxOnlyWhenAllTheDarkMatterIsKept(): void
    {
        $this->assertSame([4, 0, 400], DmMailCronjob::round(3, 0, 300, DmMailCronjob::MODE_S19));
        $this->assertSame([3, 0, 300], DmMailCronjob::round(3, 0, 299, DmMailCronjob::MODE_S19));
        // No gauge: what was kept before does not help.
        $this->assertSame([3, 0, 300], DmMailCronjob::round(3, 250, 299, DmMailCronjob::MODE_S19));
    }

    public function testS19DiscardsSurplusWithoutRaisingTheBox(): void
    {
        $this->assertSame([3, 0, 300], DmMailCronjob::round(3, 0, 301, DmMailCronjob::MODE_S19));
        $this->assertSame([3, 0, 300], DmMailCronjob::round(3, 0, 300.5, DmMailCronjob::MODE_S19));
    }

    public function testTheDailyModeRaisesTheBoxEveryNight(): void
    {
        $this->assertSame([4, 0, 400], DmMailCronjob::round(3, 0, 0, DmMailCronjob::MODE_DAILY));
        $this->assertSame([DmMailCronjob::MAX_LEVEL, 0, DmMailCronjob::amount(DmMailCronjob::MAX_LEVEL)],
            DmMailCronjob::round(DmMailCronjob::MAX_LEVEL, 0, 0, DmMailCronjob::MODE_DAILY));
    }
}
