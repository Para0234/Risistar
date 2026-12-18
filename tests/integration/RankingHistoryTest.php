<?php

namespace Risistar\Tests\Integration;

use RankingHistory;
use ShowStatisticsPage;

class RankingHistoryTest extends GamePageTestCase
{
    private const UPDATE = 'UPDATE %%STATPOINTS%% SET total_points = :points, total_rank = :rank
        WHERE stat_type = 1 AND id_owner = :id';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once self::rootPath().'includes/classes/RankingHistory.class.php';
        require_once self::rootPath().'includes/pages/game/ShowStatisticsPage.class.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$db->delete('DELETE FROM %%RANKING_HOURLY%%');
    }

    public function testOnlyTheMidnightSamplesOutliveADay(): void
    {
        $this->setScore(1000, 1);
        $midnight = intdiv(TIMESTAMP, 86400) * 86400 - 3 * 86400;
        foreach ([0, 3600, 86400, 86400 + 7200] as $offset) {
            RankingHistory::capture($midnight + $offset);
        }
        RankingHistory::capture($midnight + 3 * 86400 + 3600);
        $hours = array_map('intval', array_column(self::$db->select(
            'SELECT DISTINCT hour_id FROM %%RANKING_HOURLY%% ORDER BY hour_id'), 'hour_id'));
        $first = intdiv($midnight, 3600);
        $this->assertSame([$first, $first + 24, $first + 73], $hours);
    }

    private function setScore(float $points, int $rank): void
    {
        self::$db->update(self::UPDATE, [':points' => $points, ':rank' => $rank, ':id' => (int) $GLOBALS['USER']['id']]);
    }

    private function statisticsPage(): ShowStatisticsPage
    {
        $page = $this->page(ShowStatisticsPage::class);
        $tpl = new \template();
        $tpl->setCaching(false);
        (new \ReflectionProperty($page, 'tplObj'))->setValue($page, $tpl);
        return $page;
    }

    public function testChangeComparesLiveScoreWithYesterdaySample(): void
    {
        $id = (int) $GLOBALS['USER']['id'];
        $now = intdiv(TIMESTAMP, 3600) * 3600;
        $page = $this->statisticsPage();

        $this->setScore(1000, 2);
        $this->callPage($page, 'show');
        $this->assertFalse($this->assigned['hasHistory']);

        RankingHistory::capture($now - 86400);
        // Later runs in the same hour keep the first sample.
        $this->setScore(900, 3);
        RankingHistory::capture($now - 86400 + 300);
        $this->setScore(800, 4);
        // Only yesterday's sample: the newest hour has nothing to compare with.
        $this->callPage($page, 'show');
        $this->assertFalse($this->assigned['hasHistory']);
        RankingHistory::capture($now);

        $this->callPage($page, 'show');
        $rows = array_column($this->assigned['RangeList'], null, 'id');
        $this->assertSame(-1, $rows[$id]['change']['direction']);

        $_REQUEST = ['who' => 2];
        $this->callPage($page, 'show');
        $this->assertFalse($this->assigned['hasHistory']);
    }

    public function testAZeroBaseStillGivesAChangeAndSamplesExpireAfterADay(): void
    {
        $id = (int) $GLOBALS['USER']['id'];
        // Noon UTC: the sample a day before is no midnight, which the admin page keeps.
        $now = intdiv(TIMESTAMP, 86400) * 86400 + 12 * 3600;
        $page = $this->statisticsPage();

        $this->setScore(0, 5);
        RankingHistory::capture($now - 86400);
        $this->setScore(1234567890123, 4);
        RankingHistory::capture($now);
        $this->callPage($page, 'show');
        $this->assertSame(1, array_column($this->assigned['RangeList'], null, 'id')[$id]['change']['direction']);

        for ($i = 1; $i <= 24; $i++) {
            RankingHistory::capture($now + $i * 3600);
        }
        // 25 hours are kept: the newest and the one 24 h before it.
        $hours = self::$db->select('SELECT hour_id FROM %%RANKING_HOURLY%% WHERE id_owner = :id ORDER BY hour_id', [':id' => $id]);
        $this->assertCount(25, $hours);
        $this->assertSame(24, $hours[24]['hour_id'] - $hours[0]['hour_id']);
        // A missing sample yesterday never invents a change.
        self::$db->delete('DELETE FROM %%RANKING_HOURLY%% WHERE hour_id = :hour', [':hour' => $hours[0]['hour_id']]);
        $this->callPage($page, 'show');
        $this->assertFalse($this->assigned['hasHistory']);
        $this->assertArrayNotHasKey('change', array_column($this->assigned['RangeList'], null, 'id')[$id]);
    }
}
