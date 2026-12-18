<?php

namespace Risistar\Tests\Integration;

use BattleHall;

require_once __DIR__ . '/../../includes/classes/BattleHall.class.php';

/** When enabled, the nightly trim keeps the fights the Hall can show: the 100 biggest, the 100 newest, the ones not listed yet. */
class BattleHallTrimTest extends IntegrationTestCase
{
    private const UNIVERSE = 99;

    public function testOnlyTheFightsNoListShowsLeaveTheHall(): void
    {
        $this->requireDatabase();
        $now = TIMESTAMP;
        $listed = $now - 3 * 86400;
        // Fight $i is $i minutes older than the newest; from 150 on, the oldest are also the biggest.
        $rids = [];
        for ($i = 0; $i <= 200; $i++) {
            $rids[$i] = 'trim'.$i.'x'.bin2hex(random_bytes(4));
            $this->fight($rids[$i], $listed - 60 * $i, $i >= 150 ? 1000 + $i : 0);
        }
        $this->fight($recent = 'trimnew'.bin2hex(random_bytes(4)), $now - 60, 0);
        try {
            $this->assertSame([], BattleHall::expiryRules(self::UNIVERSE, $now, 0, 0, 2000));
            $this->assertSame(0, $this->purge(4, 0));
            $this->assertSame(0, $this->purge(0, 1));
            $this->assertSame(100, $this->purge(1, 0), '50 fights, each with its side row');
            $left = array_column(self::$db->select('SELECT rid FROM %%TOPKB%% WHERE universe = :uni;', [':uni' => self::UNIVERSE]), 'rid');
            $kept = array_merge(array_slice($rids, 0, 100), array_slice($rids, 150), [$recent]);
            sort($left);
            sort($kept);
            $this->assertSame($kept, $left);
            $this->assertEquals(0, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%TOPKB_USERS%% u
                LEFT JOIN %%TOPKB%% k ON k.rid = u.rid WHERE k.rid IS NULL AND u.rid LIKE "trim%";', [], 'n'));
        } finally {
            self::$db->delete('DELETE k, u FROM %%TOPKB%% k LEFT JOIN %%TOPKB_USERS%% u ON u.rid = k.rid WHERE k.universe = :uni;',
                [':uni' => self::UNIVERSE]);
        }
    }

    private function purge(int $combat, int $expedition): int
    {
        $count = 0;
        foreach (BattleHall::expiryRules(self::UNIVERSE, TIMESTAMP, $combat, $expedition, 2000) as $rule) {
            self::$db->delete($rule['sql'], $rule['params']);
            $count += self::$db->rowCount();
        }
        return $count;
    }

    public function testExpeditionExpiryPreservesBothPveListsAndDoesNotTouchLairsOrPrivateReports(): void
    {
        $this->requireDatabase();
        self::$db->beginTransaction();
        try {
            $old = TIMESTAMP - 10 * 86400;
            for ($i = 1; $i <= 100; ++$i) {
                $this->fight('exp'.$i, $old + $i, $i, 2);
            }
            $this->fight('old-big', $old - 1, 1000, 2);
            $this->fight('old-small', $old - 2, 0, 2);
            $this->fight('old-lair', $old - 3, 0, 1);
            self::$db->insert("INSERT INTO %%RW%% (rid, raport, time) VALUES ('old-small','kept',:time);", [':time'=>$old]);
            $this->assertSame(2, $this->purge(0, 1));
            $this->assertEquals(1, self::$db->selectSingle("SELECT COUNT(*) AS n FROM %%RW%% WHERE rid='old-small';", [], 'n'));
            $this->assertEmpty(self::$db->selectSingle("SELECT rid FROM %%TOPKB%% WHERE rid='old-small';"));
            $this->assertSame(2, $this->purge(1, 0));
            $this->assertEmpty(self::$db->selectSingle("SELECT rid FROM %%TOPKB%% WHERE rid='old-lair';"));
            $this->assertEquals(101, self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%TOPKB%% WHERE universe=:uni;', [':uni'=>self::UNIVERSE], 'n'));
        } finally {
            self::$db->rollBack();
        }
    }

    private function fight(string $rid, int $time, int $units, int $kind = 0): void
    {
        self::$db->insert('INSERT INTO %%TOPKB%% SET rid = :rid, units = :units, result = "a", time = :time, universe = :uni, kind = :kind, category = :category;',
            [':rid' => $rid, ':units' => $units, ':kind' => $kind, ':category' => (int) ($kind > 0), ':time' => $time, ':uni' => self::UNIVERSE]);
        self::$db->insert('INSERT INTO %%TOPKB_USERS%% SET rid = :rid, role = 1, uid = 1, username = "A";', [':rid' => $rid]);
    }
}
