<?php

namespace Risistar\Tests\Integration;

use SpyReportStore;

/**
 * Reports kept per spied body (setting 10 / 20 / 30) and the card view's deletes.
 * Uses an owner id with no account, so no real report is touched.
 */
class SpyReportRetentionTest extends IntegrationTestCase
{
	private const OWNER = 987654321;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requireDatabase();
		$this->cleanup();
	}

	protected function tearDown(): void
	{
		if (self::$db !== null) {
			$this->cleanup();
		}
		parent::tearDown();
	}

	public function testInsertKeepsTheNewestReportsOfTheBody(): void
	{
		for ($i = 1; $i <= 12; $i++) {
			$this->insertReport(5, 1, $i, 10);
		}
		$this->insertReport(6, 1, 1, 10);

		$times = array_map('intval', array_column(SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 1), 'report_time'));
		$this->assertSame(range(1012, 1003), $times);
		$this->assertCount(1, SpyReportStore::listHistory(self::OWNER, 6, 5, 5, 1));
	}

	public function testUnknownKeepValueFallsBackToTen(): void
	{
		$this->assertSame(10, SpyReportStore::normalizeKeep(15));
		$this->assertSame(30, SpyReportStore::normalizeKeep(30));
		for ($i = 1; $i <= 11; $i++) {
			$this->insertReport(5, 1, $i, 0);
		}
		$this->assertCount(10, SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 1));
	}

	public function testPurgeKeepsTheNewestReportOfEachBody(): void
	{
		foreach (array(1, 3, 2) as $i) {
			$this->insertReport(5, 1, $i, 10);
			$this->insertReport(5, 3, $i, 10);
		}
		SpyReportStore::deleteAllButLatest(self::OWNER);

		$this->assertSame(array(1003), array_map('intval', array_column(SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 1), 'report_time')));
		$this->assertSame(array(1003), array_map('intval', array_column(SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 3), 'report_time')));
	}

	public function testDeleteBodyLeavesTheMoonOfTheSamePosition(): void
	{
		$this->insertReport(5, 1, 1, 10);
		$this->insertReport(5, 1, 2, 10);
		$this->insertReport(5, 3, 1, 10);
		SpyReportStore::deleteBody(self::OWNER, 5, 5, 5, 1);

		$this->assertSame(array(), SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 1));
		$this->assertCount(1, SpyReportStore::listHistory(self::OWNER, 5, 5, 5, 3));
	}

	private function insertReport(int $galaxy, int $planetType, int $time, int $keep): void
	{
		SpyReportStore::insert(array(
			'owner_id'		=> self::OWNER,
			'universe'		=> 1,
			'report_time'	=> 1000 + $time,
			'viewed'		=> 1,
			'galaxy'		=> $galaxy,
			'system'		=> 5,
			'planet'		=> 5,
			'planet_type'	=> $planetType,
			'planet_name'	=> 'RetentionTest',
			'payload'		=> array(900 => array(901 => $time)),
			'keep'			=> $keep,
		));
	}

	private function cleanup(): void
	{
		self::$db->delete('DELETE FROM %%SPY_REPORTS%% WHERE owner_id = :ownerId;', array(
			':ownerId' => self::OWNER,
		));
	}
}
