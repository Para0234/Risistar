<?php

namespace Risistar\Tests\Unit;

use CleanerCronjob;
use CombatReportCodec;
use DailyCronJob;
use Database;
use ShowBattleSimulatorPage;
use SpyReportStore;

/**
 * Season 20 database hygiene: compressed battle reports, compact spy report payloads, the nightly cleaner,
 * no nightly table rebuild and the battle simulator rate limit.
 */
class DbOptimizationTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        self::bootConstants();
        set_include_path(self::rootPath() . PATH_SEPARATOR . get_include_path());
        require_once self::rootPath() . 'includes/classes/Database.class.php';
        require_once self::rootPath() . 'includes/classes/CombatReportCodec.class.php';
        require_once self::rootPath() . 'includes/classes/SpyReportStore.class.php';
        require_once self::rootPath() . 'includes/classes/cronjob/CleanerCronjob.class.php';
        require_once self::rootPath() . 'includes/classes/cronjob/DailyCronjob.class.php';
        require_once self::rootPath() . 'includes/pages/game/AbstractGamePage.class.php';
        require_once self::rootPath() . 'includes/pages/game/ShowBattleSimulatorPage.class.php';
    }

    // ------------------------------------------------------------------ CombatReportCodec

    public function testEncodedReportRoundTrips(): void
    {
        $report = self::realisticReport(6, 12);
        $encoded = CombatReportCodec::encode($report);

        $this->assertStringStartsWith(CombatReportCodec::PREFIX, $encoded);
        $this->assertSame($report, CombatReportCodec::decode($encoded));
    }

    public function testEncodedReportIsPlainAscii(): void
    {
        $report = self::realisticReport(3, 5);
        $report['additionalInfo'] = 'Le champ de débris se compose de 12 Recycleurs. Planète « Ünïcødé » 🚀';

        $encoded = CombatReportCodec::encode($report);

        $this->assertMatchesRegularExpression('/^GZ1:[A-Za-z0-9+\/=]+$/', $encoded);
        $this->assertSame($report, CombatReportCodec::decode($encoded));
    }

    public function testLegacySerializedReportIsStillRead(): void
    {
        $report = self::realisticReport(2, 4);

        $this->assertSame($report, CombatReportCodec::decode(serialize($report)));

        // Shape of the reports BattleReportAccessTest stores and of reports written before season 20.
        $report = array('time' => 1700000000, 'result' => 'a', 'rounds' => array(array(), array()),
            'debris' => array(901 => 0.0, 902 => 1500.5), 'moon' => array('moonName' => null));
        $this->assertSame($report, CombatReportCodec::decode(serialize($report)));
    }

    /**
     * @dataProvider corruptedReports
     */
    public function testCorruptedReportGivesFalse(string $raw): void
    {
        $this->assertFalse(CombatReportCodec::decode($raw));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function corruptedReports(): array
    {
        // Data providers run before setUpBeforeClass().
        require_once self::rootPath() . 'includes/classes/CombatReportCodec.class.php';

        return array(
            'empty'                     => array(''),
            'prefix only'               => array('GZ1:'),
            'not base64'                => array('GZ1:%%%not-base64%%%'),
            'base64 of non zlib bytes'  => array('GZ1:' . base64_encode('plain text, not zlib')),
            'truncated stream'          => array(substr(CombatReportCodec::encode(self::realisticReport(2, 3)), 0, 40)),
            'zlib of non serialize'     => array('GZ1:' . base64_encode(gzcompress('not serialized', 6))),
            'zlib of a scalar'          => array('GZ1:' . base64_encode(gzcompress(serialize('text'), 6))),
            'garbage'                   => array('a:3:{i:0;s:5:"broken'),
            'serialized false'          => array('b:0;'),
            'serialized string'         => array('s:3:"abc";'),
        );
    }

    // ------------------------------------------------------------------ Spy report payload

    public function testSpyPayloadLeavesOutZeroUnitsButKeepsResources(): void
    {
        $payload = array(
            900 => array(901 => 0, 902 => 1500, 903 => 0, 911 => 0),
            200 => array(202 => 0, 203 => 12, 204 => 0),
            400 => array(401 => 0, 402 => 0),
            0   => array(1 => 20, 2 => 0),
            100 => array(106 => 0, 109 => 11),
        );

        $json = SpyReportStore::encodePayload($payload);
        $decoded = SpyReportStore::decodePayload($json);

        $this->assertSame(array(901 => 0, 902 => 1500, 903 => 0, 911 => 0), $decoded[900]);
        $this->assertSame(array(203 => 12), $decoded[200]);
        $this->assertSame(array(), $decoded[400]);
        $this->assertSame(array(1 => 20), $decoded[0]);
        $this->assertSame(array(109 => 11), $decoded[100]);
        $this->assertLessThan(strlen(json_encode($payload)), strlen($json));
    }

    public function testSpyPayloadReadsTheSameAsBefore(): void
    {
        $payload = array(
            900 => array(901 => 125000, 902 => 0, 903 => 3.5, 911 => -40),
            200 => array(202 => 0, 203 => 12, 210 => 0, 214 => 1),
            400 => array(401 => 300, 402 => 0, 502 => 0, 503 => 7),
            100 => array(109 => 0, 110 => 14, 111 => 0),
        );
        $before = self::legacyEncodePayload($payload);
        $after = SpyReportStore::encodePayload($payload);

        $old = SpyReportStore::decodePayload($before);
        $new = SpyReportStore::decodePayload($after);

        // Same sections, and every element reads the same with ShowSpyReportsPage's rule (missing = 0).
        $this->assertSame(array_keys($old), array_keys($new));
        foreach ($old as $classId => $elements) {
            foreach ($elements as $elementId => $amount) {
                $this->assertEquals($amount, $new[$classId][$elementId] ?? 0, "$classId/$elementId");
            }
            foreach ($new[$classId] as $elementId => $amount) {
                $this->assertSame($old[$classId][$elementId], $amount, "$classId/$elementId");
            }
        }
        $this->assertSame(SpyReportStore::reportMetalEquivalent($before), SpyReportStore::reportMetalEquivalent($after));
    }

    public function testSpySectionSeenEmptyStaysVisible(): void
    {
        $decoded = SpyReportStore::decodePayload(SpyReportStore::encodePayload(array(
            900 => array(901 => 0, 902 => 0, 903 => 0),
            200 => array(202 => 0, 203 => 0),
            400 => array(401 => 0),
        )));

        $this->assertSame(array(900, 200, 400), array_keys($decoded));
        $this->assertSame(array(), $decoded[200]);
        $this->assertSame(array(), $decoded[400]);

        // A section the probes did not see stays missing.
        $notSeen = SpyReportStore::decodePayload(SpyReportStore::encodePayload(array(900 => array(901 => 10))));
        $this->assertSame(array(900), array_keys($notSeen));
    }

    public function testSpyBuildingSectionAloneSurvivesTheListEncoding(): void
    {
        // array(0 => ...) json-encodes as a list: the building section must still come back under 0.
        $decoded = SpyReportStore::decodePayload(SpyReportStore::encodePayload(array(0 => array(1 => 0))));

        $this->assertSame(array(0 => array()), $decoded);
    }

    public function testSpyPayloadWrittenBeforeIsReadUnchanged(): void
    {
        $legacy = '{"900":{"901":0,"902":5,"903":0},"200":{"202":0,"203":4}}';

        $this->assertSame(
            array(900 => array(901 => 0, 902 => 5, 903 => 0), 200 => array(202 => 0, 203 => 4)),
            SpyReportStore::decodePayload($legacy)
        );
    }

    // ------------------------------------------------------------------ DailyCronjob

    public function testDailyCronjobNoLongerRebuildsTables(): void
    {
        // An OPTIMIZE TABLE takes a metadata lock: every query on the table waited behind it (the game froze).
        $queries = array();
        $db = $this->createMock(Database::class);
        foreach (array('select', 'selectSingle', 'update', 'replace', 'delete', 'insert', 'nativeQuery') as $method) {
            $db->method($method)->willReturnCallback(function ($sql) use (&$queries) {
                $queries[] = $sql;
                return array();
            });
        }
        $instance = new \ReflectionProperty(Database::class, 'instance');
        $instance->setAccessible(true);
        $previous = $instance->getValue();
        $instance->setValue(null, $db);

        $job = new class extends DailyCronJob {
            public $calls = array();

            function clearCache()
            {
                $this->calls[] = 'clearCache';
            }

        };
        try {
            $job->run();
        } finally {
            $instance->setValue(null, $previous);
        }

        $this->assertSame(array('clearCache'), $job->calls);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsStringIgnoringCase('OPTIMIZE', $sql);
        }
    }

    // ------------------------------------------------------------------ CleanerCronjob

    public function testPurgeLoopsUntilABatchIsNotFull(): void
    {
        $calls = array();
        $results = array('a' => array(2000, 2000, 15), 'b' => array(0));
        $rules = array(
            'a' => array('sql' => 'A', 'params' => array(':cutoff' => 1)),
            'b' => array('sql' => 'B', 'params' => array()),
        );

        $deleted = CleanerCronjob::runPurges($rules, function (string $sql, array $params) use (&$calls, &$results) {
            $calls[] = $sql;
            return array_shift($results[strtolower($sql)]);
        }, function () {
            return 100.0;
        });

        $this->assertSame(array('A', 'A', 'A', 'B'), $calls);
        $this->assertSame(array('a' => 4015, 'b' => 0), $deleted);
    }

    public function testPurgeStopsWhenTheTimeBudgetIsSpent(): void
    {
        $now = 0.0;
        $calls = 0;
        $rules = array(
            'a' => array('sql' => 'A', 'params' => array()),
            'b' => array('sql' => 'B', 'params' => array()),
        );

        $deleted = CleanerCronjob::runPurges($rules, function () use (&$now, &$calls) {
            $calls++;
            $now += 6.0;
            return CleanerCronjob::BATCH_SIZE;
        }, function () use (&$now) {
            return $now;
        });

        // 0 s, 6 s, 12 s, 18 s start a batch; at 24 s the 20 s budget is spent.
        $this->assertSame(4, $calls);
        $this->assertSame(array('a' => 8000, 'b' => 0), $deleted);
    }

    public function testFailingPurgeDoesNotStopTheNextOnes(): void
    {
        $rules = array(
            'broken' => array('sql' => 'X', 'params' => array()),
            'fine'   => array('sql' => 'Y', 'params' => array()),
        );
        $previousLog = ini_set('error_log', '/dev/null');

        $deleted = CleanerCronjob::runPurges($rules, function (string $sql) {
            if ($sql === 'X') {
                throw new \Exception('table is locked');
            }
            return 3;
        }, function () {
            return 1.0;
        });
        ini_set('error_log', (string) $previousLog);

        $this->assertSame(array('broken' => 0, 'fine' => 3), $deleted);
    }

    // ------------------------------------------------------------------ Indexes (install.sql agrees: MigrationInstallSyncTest)

    public function testIndexMigrationsRunWithTheUpgradeSplitter(): void
    {
        // install/index.php splits a migration on ";\n" and runs each piece alone: every guarded ALTER must come
        // as a whole SET / PREPARE / EXECUTE / DEALLOCATE group.
        $migration = file_get_contents(self::rootPath() . 'install/migrations/migration_10.sql');
        self::assertSame(1, preg_match('/^-- Cleanup indexes\n(.*?)^-- Scheduled maintenance/ms', $migration, $block));
        $steps = array();
        foreach (array_filter(array_map('trim', explode(";\n", $block[1]))) as $query) {
            $statement = trim(preg_replace('/^--.*$/m', '', $query));
            $this->assertSame(
                1,
                preg_match('/^(SET @db_opt_sql :=|PREPARE db_opt_stmt FROM @db_opt_sql|EXECUTE db_opt_stmt|DEALLOCATE PREPARE db_opt_stmt)/', $statement, $step),
                "migration_10: $statement"
            );
            $steps[] = $step[1];
        }

        $this->assertCount(8 * 4, $steps);
        $this->assertSame(0, count($steps) % 4, "migration_10");
        foreach (array_chunk($steps, 4) as $group) {
            $this->assertSame(
                array('SET @db_opt_sql :=', 'PREPARE db_opt_stmt FROM @db_opt_sql', 'EXECUTE db_opt_stmt', 'DEALLOCATE PREPARE db_opt_stmt'),
                $group,
                "migration_10"
            );
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A battle report shaped like GenerateReport() output: players, fleets, rounds with ship stats, debris.
     *
     * @return array<string, mixed>
     */
    private static function realisticReport(int $rounds, int $shipTypes): array
    {
        mt_srand(20 + $rounds * 100 + $shipTypes);
        $players = array();
        foreach (array('attacker', 'defender') as $side) {
            for ($p = 0; $p < 2; $p++) {
                $players[$side][$p] = array(
                    'name' => ($side === 'attacker' ? 'Corsaire' : 'Colon') . $p,
                    'koords' => array(mt_rand(1, 9), mt_rand(1, 499), mt_rand(1, 15), 1),
                    'tech' => array(mt_rand(10, 22) * 10, mt_rand(10, 22) * 10, mt_rand(10, 22) * 10),
                );
            }
        }

        $report = array(
            'mode' => 0,
            'time' => 1797000000 + mt_rand(0, 86400),
            'start' => array(),
            'debris' => array(901 => mt_rand(0, 9000000), 902 => mt_rand(0, 6000000)),
            'stealResource' => array(901 => mt_rand(0, 900000), 902 => mt_rand(0, 600000), 903 => mt_rand(0, 300000)),
            'result' => 'a',
            'moon' => array('moonName' => null, 'moonChance' => mt_rand(0, 20), 'moonDestroySuccess' => null),
            'additionalInfo' => '',
            'players' => $players,
            'rounds' => array(),
        );

        $amounts = array();
        for ($round = 0; $round <= $rounds; $round++) {
            $entry = array();
            foreach (array('attacker', 'defender') as $side) {
                for ($p = 0; $p < 2; $p++) {
                    $ships = array();
                    for ($s = 0; $s < $shipTypes; $s++) {
                        $id = ($side === 'attacker' ? 202 : 401) + $s;
                        $amounts[$side][$p][$id] = $round === 0
                            ? mt_rand(50, 50000)
                            : (int) floor($amounts[$side][$p][$id] * mt_rand(40, 95) / 100);
                        $ships[$id] = $round === 0
                            ? array($amounts[$side][$p][$id], mt_rand(10, 9000) * 1.1, mt_rand(100, 900000) * 1.1, mt_rand(10, 90000) * 1.1)
                            : array($amounts[$side][$p][$id]);
                    }
                    $entry[$side][$p] = array('userID' => 1000 + $p, 'ships' => $ships);
                }
            }
            $entry['info'] = array(mt_rand(1, 9e9), mt_rand(1, 9e8), mt_rand(1, 9e9), mt_rand(1, 9e8));
            $report['rounds'][] = $entry;
        }

        return $report;
    }

    /**
     * SpyReportStore::encodePayload() before season 20: every element, zeros included.
     */
    private static function legacyEncodePayload(array $payload): string
    {
        $normalized = array();
        foreach ($payload as $classId => $elements) {
            $row = array();
            foreach ($elements as $elementId => $amount) {
                $row[(string) (int) $elementId] = is_numeric($amount) ? 0 + $amount : 0;
            }
            $normalized[(string) (int) $classId] = $row;
        }

        return json_encode($normalized);
    }
}
