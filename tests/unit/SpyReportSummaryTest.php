<?php

namespace Risistar\Tests\Unit;

use SpyReportSummary;

class SpyReportSummaryTest extends UnitTestCase
{
	private const PRICES = array(
		204 => array('cost' => array(901 => 3000, 902 => 1000, 903 => 0)),
		207 => array('cost' => array(901 => 45000, 902 => 15000, 903 => 0)),
		401 => array('cost' => array(901 => 2000, 902 => 0, 903 => 0)),
		403 => array('cost' => array(901 => 20000, 902 => 15000, 903 => 2000)),
		406 => array('cost' => array(901 => 50000, 902 => 50000, 903 => 30000)),
	);

	public static function setUpBeforeClass(): void
	{
		require_once self::rootPath() . 'includes/classes/SpyReportStore.class.php';
		require_once self::rootPath() . 'includes/classes/SpyReportSummary.class.php';
	}

	public function testUnseenSectionsAreNullNotZero(): void
	{
		$summary = SpyReportSummary::summarize(array(900 => array(901 => 5, 902 => 0, 903 => 0, 911 => 0)), self::PRICES, 1000);
		$this->assertSame(array(901 => 5, 902 => 0, 903 => 0), $summary['resources']);
		$this->assertNull($summary['fleet']);
		$this->assertNull($summary['defense']);

		$empty = SpyReportSummary::summarize(array(200 => array()), self::PRICES, 1000);
		$this->assertNull($empty['resources']);
		$this->assertSame(0.0, $empty['fleet']['total']);
		$this->assertSame(0, $empty['fleet']['top']);
	}

	public function testFleetPointsAndBiggestShip(): void
	{
		// 100 x 4 pts + 10 x 60 pts: the ten big ships weigh more than the hundred small ones.
		$fleet = SpyReportSummary::sectionPoints(array(200 => array(204 => 100, 207 => 10)), 200, self::PRICES, 1000);
		$this->assertSame(1000.0, $fleet['total']);
		// Points follow the ranking divisor of the universe.
		$this->assertSame(2000.0, SpyReportSummary::sectionPoints(array(200 => array(204 => 100, 207 => 10)), 200, self::PRICES, 500)['total']);
		$this->assertSame(207, $fleet['top']);
		$this->assertSame(10, $fleet['count']);
		$this->assertEqualsWithDelta(0.6, $fleet['share'], 1e-9);
	}
}

