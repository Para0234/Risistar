<?php

namespace Risistar\Tests\Integration;

use PlayerTelemetry;
use TelemetryConnection;
use TelemetryCronjob;
use TelemetryDetectors;
use TelemetryReview;
use TelemetrySettings;
use TelemetryStore;

require_once __DIR__ . '/TelemetryTestCase.php';

/**
 * Integration tests for telemetry storage: schema upgrade, retention, quota and the analysis cron.
 */
class TelemetryStoreTest extends TelemetryTestCase
{
    public function testJournalKeepsOnlyCommittedDetailsUpToTheRequestLimit(): void
    {
        $now = 1704110400;
        PlayerTelemetry::record(900001, 1, 'fleet.send', 900002, 42, ['element' => 6, 'planet' => 7], true, $now);
        PlayerTelemetry::record(900001, 1, 'account.username', 0, 0, ['data' => 'Alpha'], true, $now);
        for ($i = 1; $i <= 25; $i++) {
            PlayerTelemetry::record(900001, 1, 'shipyard.add', 0, 0, ['planet' => 8, 'element' => 204, 'amount' => $i], true, $now);
        }
        PlayerTelemetry::flush();
        $rows = $this->store->actions(1, 900001, 0, $now, PHP_INT_MAX, '');
        $this->assertCount(20, $rows);
        $this->assertSame(18, (int) $rows[0]['amount']);
        $this->assertSame('Alpha', $rows[18]['data']);
        $this->assertNull($rows[19]['data']);
        $this->assertSame('fleet.send', $rows[19]['kind']);
        $this->assertSame([7, 900002, 42, 6], array_map('intval', [
            $rows[19]['planet'], $rows[19]['target'], $rows[19]['ref'], $rows[19]['element'],
        ]));
        $this->assertSame(25, $this->store->actionCounts(1, 900001, $now, $now)['shipyard.add']);
    }

    public function testSuspendedJournalSkipsActions(): void
    {
        TelemetryStore::health(['suspended' => true]);
        $this->store->write([$this->event(900001, 1704110400, 'login')]);
        $this->assertSame([], $this->store->actions(1, 900001, 0, 1704110400, PHP_INT_MAX, ''));
    }

    public function testJournalPurgesByAgeAndPerAccountCap(): void
    {
        $now = 1704110400;
        $events = [];
        for ($i = 1; $i <= 103; $i++) {
            $events[] = $this->event(900001, $now, 'message.send', 900002, ['ref' => $i]);
        }
        $events[] = $this->event(900002, $now - 172800, 'login');
        $events[] = $this->event(900002, $now - 172801, 'login');
        $this->store->write($events);
        $settings = ['actions_days' => 2, 'actions_keep' => 100, 'suspend_mb' => 750] + $this->settings;
        $health = $this->store->maintenance(21, 72, $now, [1 => $settings]);
        $this->assertSame(750, $health['suspend_mb']);
        $refs = $this->store->query('SELECT ref FROM %%TELEMETRY_ACTIONS%% WHERE actor=? ORDER BY id', [900001]);
        $this->assertSame(range(4, 103), array_map('intval', $refs->fetchAll(\PDO::FETCH_COLUMN)));
        $rows = $this->store->actions(1, 900002, 0, $now, PHP_INT_MAX, '');
        $this->assertCount(1, $rows);
        $this->assertSame($now - 172800, (int) $rows[0]['at']);
    }

    public function testPageLoadsNeverPushTheActionsOutOfTheJournal(): void
    {
        $now = 1704110400;
        $events = [$this->event(900001, $now, 'login')];
        for ($i = 0; $i < TelemetrySettings::VIEWS_KEEP + 5; $i++) {
            $events[] = $this->event(900001, $now + $i, 'reload', 0, ['page' => 'overview']);
        }
        for ($i = 0; $i < 101; $i++) {
            $events[] = $this->event(900001, $now, 'message.send', 900002, ['ref' => $i]);
        }
        foreach (array_chunk($events, 2000) as $batch) {
            $this->store->write($batch);
        }

        $this->store->maintenance(21, 72, $now, [1 => ['actions_keep' => 102] + $this->settings]);

        $kept = $this->store->query('SELECT kind,COUNT(*),MIN(at) FROM %%TELEMETRY_ACTIONS%% WHERE actor=? GROUP BY kind ORDER BY kind',
            [900001])->fetchAll(\PDO::FETCH_NUM);
        $this->assertEquals([
            [TelemetryStore::ACTIONS['message.send'][0], 101, $now],
            [TelemetryStore::ACTIONS['login'][0], 1, $now],
            [TelemetryStore::ACTIONS['reload'][0], TelemetrySettings::VIEWS_KEEP, $now + 5],
        ], $kept);
    }

    public function testSharedDatabaseUsesItsOwnConnectionOutsideGameTransactions(): void
    {
        require (defined('DATABASE_CONFIG_FILE') ? DATABASE_CONFIG_FILE : ROOT_PATH . 'includes/config.php');
        TelemetryConnection::configure($database, []);

        try {
            $pdo = TelemetryConnection::open();

            $this->assertNotSame(self::$db->getHandle(), $pdo);
            $this->assertSame($database['databasename'], $pdo->query('SELECT DATABASE()')->fetchColumn());
            $this->assertStringContainsString($database['tableprefix'] . 'telemetry_events', TelemetryConnection::tables()['%%TELEMETRY_EVENTS%%']);

            // A telemetry rollback must never touch the game transaction.
            self::$db->beginTransaction();
            $pdo->beginTransaction();
            $pdo->rollBack();
            $this->assertTrue(self::$db->inTransaction());
            self::$db->rollBack();
        } finally {
            TelemetryConnection::configure($database, $telemetry ?? []);
        }
    }

    public function testOnlyPlayerActionsCountAsActivityTime(): void
    {
        $at = gmmktime(0, 0, 0) - 1;
        $login = ['ip' => '192.0.2.55', 'client' => 'Firefox · Linux · desktop'] + $this->event(900001, $at, 'login');
        $send = ['ip' => '2001:db8::55', 'client' => 'Safari · iOS · mobile'] + $this->event(900001, $at + 2, 'fleet.send');
        $delivery = $this->event(900001, $at, 'delivery', 900002, ['metal' => 1000]);

        $this->store->write([$login, $send, $delivery]);

        // The two actions are on both sides of midnight: one activity row per day,
        // and none for the player who received the delivery.
        $this->assertCount(2, $this->store->daily(1, 900001, $at - 3600));
        $this->assertSame([], $this->store->daily(1, 900002, 0));

        $network = $this->store->network(1, 900001, $at - 3600, time());
        $this->assertSame(2, (int) $network['ips']);
        $this->assertSame(2, (int) $network['clients']);
    }

    public function testEachLoginOfTheJournalLeadsToItsConnectionUntilItIsRemoved(): void
    {
        $now = 1704110400;
        $windows = ['ip' => '192.0.2.55', 'client' => 'Firefox · Windows · desktop'];
        $this->store->write([
            $windows + $this->event(900001, $now, 'login'),
            ['ip' => '192.0.2.56'] + $windows + $this->event(900001, $now + 5, 'login'),
            $windows + $this->event(900001, $now + 10, 'login'),
            $windows + $this->event(900001, $now + 11, 'message.send'),
            // Network collection turned off: no address reaches the store.
            $this->event(900001, $now + 12, 'login'),
        ]);

        $keys = array_column($this->store->actions(1, 900001, 0, $now + 12, PHP_INT_MAX, ''), 'data');
        $kept = \TelemetryPresentation::connectionLabels($this->store->connections(1, 900001, $now));

        $this->assertNull($keys[0]);
        $this->assertNull($keys[1]);
        $this->assertSame($keys[4], $keys[2]);
        $this->assertStringContainsString('192.0.2.55', $kept[$keys[4]]);
        $this->assertStringContainsString('192.0.2.56', $kept[$keys[3]]);

        // The journal itself holds no address: it goes with the network rows.
        $this->store->query('DELETE FROM %%TELEMETRY_NETWORK%%');
        $this->assertSame([], \TelemetryPresentation::connectionLabels($this->store->connections(1, 900001, $now)));
    }

    public function testCleanupKeepsDeliveriesForThreePushPeriods(): void
    {
        $now = time();
        $this->store->write([
            $this->event(900001, $now - 22 * 86400, 'delivery', 900002, ['metal' => 1000]),
            $this->event(900001, $now - 8 * 86400, 'delivery', 900002, ['metal' => 4000000]),
            $this->event(900002, $now - 6 * 86400, 'delivery', 900001, ['deuterium' => 1300000]),
        ]);

        $health = $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, $now);

        $this->assertGreaterThan(0, $health['allocated_mb']);
        // The delivery of 8 days ago is still there, so its repayment two days later is still seen.
        $pair = $this->store->events(1, 900001, 0, 100, 900002);
        $this->assertCount(2, $pair);
        $this->assertSame([], TelemetryDetectors::pushing($pair, 900001, 900002, [], $this->settings, $now));
    }

    public function testFullSharedDatabaseStopsCollection(): void
    {
        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, time());
        TelemetryStore::health(['allocated_mb' => $this->settings['suspend_mb'], 'suspended' => true]);

        $written = $this->store->write([
            $this->event(900001, time(), 'login'),
            $this->event(900001, time(), 'delivery', 900002, ['metal' => 1000]),
        ]);

        // A dedicated database keeps activity time; a shared one leaves the space to the game.
        $this->assertSame(!TelemetryConnection::shared(), $written);
        $this->assertSame([], $this->storedEvents(900001));
        $this->assertCount(TelemetryConnection::shared() ? 0 : 1, $this->store->daily(1, 900001, 0));
    }

    public function testNextCleanupResumesCollectionOnceThereIsRoomAgain(): void
    {
        TelemetryStore::health(['allocated_mb' => $this->settings['suspend_mb'], 'suspended' => true]);

        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, time());

        $this->assertFalse(TelemetryStore::health()['suspended']);
    }

    public function testCronStoresWhereTheAnalysisStopped(): void
    {
        (new TelemetryCronjob())->run();

        $analysis = TelemetryStore::health()['analysis_1'];

        $this->assertEqualsWithDelta(time(), $analysis['at'], 5);
        $this->assertArrayHasKey('cursor', $analysis);
    }

    public function testFailedAnalysisDoesNotPauseCollection(): void
    {
        $table = trim(TelemetryConnection::tables()['%%TELEMETRY_WARNINGS%%'], '`');
        $this->store->query("RENAME TABLE `{$table}` TO `{$table}_off`");
        try {
            (new TelemetryCronjob())->run();
            $this->fail('The analysis should fail without its table.');
        } catch (\PDOException $e) {
        } finally {
            $this->store->query("RENAME TABLE `{$table}_off` TO `{$table}`");
        }

        $this->resetCollector();
        PlayerTelemetry::record(900001, 1, 'interaction', 0, 0, [], true);
        PlayerTelemetry::flush();

        $this->assertSame(['interaction' => 1], $this->store->actionCounts(1, 900001, time() - 60, time()));
    }

    public function testAnalysisResumesAfterTheLastCheckedAccount(): void
    {
        // Two accounts, so a batch of one cannot finish.
        $this->createPlayer();
        $this->createPlayer();
        $review = new TelemetryReview($this->store);
        $review->batch = 1;

        $first = $review->evaluate(1, $this->settings, time());
        $second = $review->evaluate(1, $this->settings, time(), $first['cursor'], $first['pair_a'], $first['pair_b']);

        $this->assertTrue($first['incomplete']);
        $this->assertGreaterThan($first['cursor'], $second['cursor']);
    }

    public function testRepaidExchangeKeepsItsOpeningEvidenceAndModeratorDecision(): void
    {
        $now = time();
        $review = new TelemetryReview($this->store);
        $this->store->write([$this->event(900001, $now - 3 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        $review->evaluate(1, $this->settings, $now, 900000, 900000);
        $id = (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001 AND other = 900002')->fetchColumn();
        $this->assertGreaterThan(0, $id, 'Four million metal sent three days ago and never repaid opens a case.');

        $review->decide(1, 1, $id, 'follow_up', 'Asked both players', $now);
        $opening = $review->evidence(1, $id)['evidence'];
        $this->store->write([$this->event(900002, $now, 'delivery', 900001, ['deuterium' => 1000000])]);
        $review->evaluate(1, $this->settings, $now + 1, 900000, 900000);

        $case = $review->evidence(1, $id);
        $this->assertFalse($case['latest_evidence']['matches']);
        $this->assertSame($opening, $case['evidence']);
        $this->assertSame('follow_up', $case['status']);

        $this->store->query('DELETE FROM %%TELEMETRY_AUDIT%% WHERE warning_id = ?', [$id]);
    }

    public function testWarnedPairIsStillCheckedAfterItsDeliveriesExpire(): void
    {
        $now = time();
        $review = new TelemetryReview($this->store);
        $this->store->write([$this->event(900001, $now - 3 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        $review->evaluate(1, $this->settings, $now, 900000, 900000);
        $id = (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001 AND other = 900002')->fetchColumn();

        // One month later this pair has no recent delivery, but its open case must still be checked.
        $later = $now + 30 * 86400;
        $review->evaluate(1, $this->settings, $later, 900000, 900000);

        $this->assertSame($later, $review->evidence(1, $id)['latest_evidence']['evaluated_at']);
    }

    public function testDismissedCaseOpensAgainWhenANewGiftAppears(): void
    {
        $now = time();
        $review = new TelemetryReview($this->store);
        $this->store->write([$this->event(900001, $now - 20 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        $review->evaluate(1, $this->settings, $now - 17 * 86400, 900000, 900000);
        $id = (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001 AND other = 900002')->fetchColumn();
        $review->decide(1, 1, $id, 'dismissed', 'Approved war loan', $now - 17 * 86400);
        // A week later the loan is too old to count: the case no longer matches.
        $review->evaluate(1, $this->settings, $now - 10 * 86400, 900000, 900000);

        $this->store->write([$this->event(900001, $now - 3 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        $review->evaluate(1, $this->settings, $now, 900000, 900000);

        $case = $review->evidence(1, $id);
        $this->assertSame('open', $case['status']);
        $reopening = json_decode(end($case['review_history'])['data'], true);
        $this->assertSame(['dismissed', 'open'], [$reopening['before'], $reopening['after']]);
    }

    public function testPairWithTooManyDeliveriesToCheckGetsNoPushingWarning(): void
    {
        // The repayment comes after the analysis limit: part of the deliveries would show a paid gift as unpaid.
        $now = time();
        $start = $now - 5 * 86400;
        $events = [$this->event(900001, $start, 'delivery', 900002, ['metal' => 4000000])];
        for ($i = 1; $i <= TelemetrySettings::ANALYSIS_EVENTS; $i++) {
            $events[] = $this->event(900002, $start + $i, 'delivery', 900001, ['metal' => 1]);
        }
        $events[] = $this->event(900002, $now - 4 * 86400, 'delivery', 900001, ['metal' => 4000000]);
        foreach (array_chunk($events, 256) as $chunk) {
            $this->store->write($chunk);
        }

        (new TelemetryReview($this->store))->evaluate(1, $this->settings, $now, 900000, 900000);

        $this->assertSame(0, (int) $this->store->query('SELECT COUNT(*) FROM %%TELEMETRY_WARNINGS%% WHERE actor IN (900001, 900002) AND other > 0')->fetchColumn());
    }

    public function testAllTimeExchangeOutlivesTheDeliveries(): void
    {
        $now = time();
        $review = new TelemetryReview($this->store);
        $this->store->write([
            $this->event(900002, $now - 60 * 86400, 'delivery', 900001, ['deuterium' => 500000]),
            $this->event(900001, $now - 3 * 86400, 'delivery', 900002, ['metal' => 4000000]),
        ]);
        // Old deliveries are removed; the totals per pair are not.
        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, $now);

        $review->evaluate(1, $this->settings, $now, 900000, 900000);

        $id = (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001 AND other = 900002')->fetchColumn();
        $lifetime = $review->evidence(1, $id)['evidence']['metrics']['lifetime'];
        $this->assertEquals(4000000, $lifetime['sent']['metal']);
        $this->assertEquals(500000, $lifetime['returned']['deuterium']);
        $this->assertSame($now - 60 * 86400, $lifetime['since']);
    }

    public function testAddressesAreKeptForTheConfiguredHours(): void
    {
        $now = time();
        $old = ['ip' => '192.0.2.1'] + $this->event(900001, $now - 73 * 3600, 'interaction');
        $recent = ['ip' => '192.0.2.2'] + $this->event(900001, $now - 3600, 'interaction');
        $this->store->write([$old, $recent]);

        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, $now);

        $network = $this->store->network(1, 900001, $now - 5 * 86400, $now);
        $this->assertSame(['192.0.2.2'], array_column($network['rows'], 'ip'));
    }

    public function testRecentDecisionKeepsAnOldCase(): void
    {
        $id = $this->caseSeenLongAgo();
        (new TelemetryReview($this->store))->decide(1, 1, $id, 'dismissed', 'Old alliance loan', time());

        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, time());

        $case = (new TelemetryReview($this->store))->evidence(1, $id);
        $this->assertSame('dismissed', $case['status']);
        $this->assertCount(1, $case['review_history']);
    }

    public function testOldDismissedCaseIsRemoved(): void
    {
        $id = $this->caseSeenLongAgo();
        (new TelemetryReview($this->store))->decide(1, 1, $id, 'dismissed', 'Old alliance loan', time() - 95 * 86400);

        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, time());

        $this->assertFalse($this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE id = ?', [$id])->fetchColumn());
    }

    public function testBrokenStatusFileKeepsCollectionPausedUntilTheNextMeasure(): void
    {
        $directory = (defined('CACHE_PATH') ? CACHE_PATH : ROOT_PATH . 'cache/') . 'telemetry/';
        file_put_contents($directory . 'health.json', '{"suspended":tr');

        $this->assertTrue(TelemetryStore::health()['suspended']);
        $this->store->write([$this->event(900001, time(), 'delivery', 900002, ['metal' => 1000])]);
        $this->assertSame([], $this->storedEvents(900001));

        $this->store->maintenance(TelemetrySettings::deliveryDays($this->settings), 72, time());
        $this->assertFalse(TelemetryStore::health()['suspended']);
    }

    /** A pushing case whose evidence was last seen 100 days ago. */
    private function caseSeenLongAgo(): int
    {
        $then = time() - 100 * 86400;
        $this->store->write([$this->event(900001, $then - 3 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        (new TelemetryReview($this->store))->evaluate(1, $this->settings, $then, 900000, 900000);

        return (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001 AND other = 900002')->fetchColumn();
    }
}
