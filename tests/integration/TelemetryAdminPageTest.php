<?php

namespace Risistar\Tests\Integration;

use Language;
use TelemetryConnection;
use TelemetryPresentation;
use TelemetryReview;
use TelemetrySettings;
use TelemetryStore;

require_once __DIR__ . '/TelemetryTestCase.php';

/**
 * Integration tests for the moderator page: forms, audit trail and account names.
 */
class TelemetryAdminPageTest extends TelemetryTestCase
{
    private const MODERATOR_ID = 1;

    private TelemetryReview $review;
    private int $lastAuditId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (self::$db === null) {
            return;
        }

        require_once self::rootPath() . 'includes/classes/TelemetryPresentation.class.php';
        require_once self::rootPath() . 'includes/pages/adm/ShowTelemetryPage.php';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['LNG'] = new Language('en');
        $GLOBALS['LNG']->includeData(['L18N', 'INGAME', 'ADMIN', 'CUSTOM']);
        $GLOBALS['USER'] = ['id' => self::MODERATOR_ID, 'authlevel' => AUTH_MOD];
        $_POST = [];
        $this->review = new TelemetryReview($this->store);
        $this->lastAuditId = (int) $this->store->query('SELECT COALESCE(MAX(id), 0) FROM %%TELEMETRY_AUDIT%%')->fetchColumn();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $this->store->query('DELETE FROM %%TELEMETRY_AUDIT%% WHERE id > ?', [$this->lastAuditId]);
        }
        $_POST = [];

        parent::tearDown();
    }

    public function testSettingsFormRejectsAForgedSessionToken(): void
    {
        $_POST = ['sid' => 'forged', 'action' => 'settings', 'settings' => $this->formValues(['timing_share' => 95])];

        try {
            telemetryHandlePost($this->review, 1, 'session-token', time());
            $this->fail('A forged token was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($GLOBALS['LNG']['telemetry_expired'], $e->getMessage());
        }

        $this->assertSame(0.8, TelemetrySettings::get(1)['timing_share']);
    }

    public function testSettingsFormStoresPercentagesAsFractions(): void
    {
        $GLOBALS['USER']['authlevel'] = AUTH_ADM;
        $_POST = ['sid' => 'session-token', 'action' => 'settings', 'settings' => $this->formValues(['timing_share' => 85])];

        telemetryHandlePost($this->review, 1, 'session-token', time());

        $this->assertSame(0.85, TelemetrySettings::get(1)['timing_share']);

        // The change is in the audit history.
        $history = telemetrySettingsHistory($this->store, new TelemetryPresentation(new \DateTimeZone('UTC')), 1);
        $this->assertCount(1, $history[0]['changes']);
    }

    public function testSettingsStayUnchangedWhenTheirAuditCannotBeSaved(): void
    {
        $GLOBALS['USER']['authlevel'] = AUTH_ADM;
        $store = new class (TelemetryConnection::open()) extends TelemetryStore {
            public function query(string $sql, array $values = []): \PDOStatement
            {
                if (str_contains($sql, 'INSERT INTO %%TELEMETRY_AUDIT%%')) {
                    throw new \RuntimeException('Audit table unavailable');
                }
                return parent::query($sql, $values);
            }
        };
        $_POST = ['sid' => 'session-token', 'action' => 'settings', 'settings' => $this->formValues(['timing_share' => 95])];

        try {
            telemetryHandlePost(new TelemetryReview($store), 1, 'session-token', time());
            $this->fail('The settings were saved without their audit entry.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit table unavailable', $e->getMessage());
        }

        $this->assertSame(0.8, TelemetrySettings::get(1)['timing_share']);
    }

    public function testAuditEntryIsRemovedWhenTheSettingsCannotBeSaved(): void
    {
        // An unknown column makes the game's own Config::save() fail after the audit entry is written.
        $config = \Config::get(1);
        $data = new \ReflectionProperty($config, 'configData');
        $records = new \ReflectionProperty($config, 'updateRecords');
        $data->setValue($config, $data->getValue($config) + ['no_such_column' => 1]);
        $records->setValue($config, ['no_such_column']);
        $_POST = ['sid' => 'session-token', 'action' => 'settings', 'settings' => $this->formValues(['timing_share' => 95])];

        try {
            telemetryHandlePost($this->review, 1, 'session-token', time());
            $this->fail('The settings were saved with a broken config table.');
        } catch (\Exception $e) {
        } finally {
            $values = $data->getValue($config);
            unset($values['no_such_column']);
            $data->setValue($config, $values);
            $records->setValue($config, []);
        }

        $saved = json_decode(self::$db->selectSingle('SELECT telemetry_settings FROM %%CONFIG%% WHERE uni = 1;', [], 'telemetry_settings'), true);
        $this->assertSame(0.8, $saved['timing_share']);
        $this->assertSame(0, (int) $this->store->query('SELECT COUNT(*) FROM %%TELEMETRY_AUDIT%% WHERE id > ?', [$this->lastAuditId])->fetchColumn());
    }

    public function testModeratorDecisionIsSavedWithItsNote(): void
    {
        $now = time();
        $this->store->write([$this->event(900001, $now - 3 * 86400, 'delivery', 900002, ['metal' => 4000000])]);
        $this->review->evaluate(1, $this->settings, $now, 900000, 900000);
        $id = (int) $this->store->query('SELECT id FROM %%TELEMETRY_WARNINGS%% WHERE actor = 900001')->fetchColumn();
        $_POST = ['sid' => 'session-token', 'action' => 'review', 'id' => $id, 'status' => 'dismissed', 'note' => 'Alliance war loan'];

        telemetryHandlePost($this->review, 1, 'session-token', $now);

        $case = $this->review->evidence(1, $id);
        $this->assertSame('dismissed', $case['status']);
        $decision = json_decode($case['review_history'][0]['data'], true);
        $this->assertSame(self::MODERATOR_ID, (int) $case['review_history'][0]['admin']);
        // MySQL JSON columns do not keep the key order.
        $this->assertEquals(['before' => 'open', 'after' => 'dismissed', 'note' => 'Alliance war loan'], $decision);
    }

    public function testFailedAnalysisIsShownUntilTheNextPass(): void
    {
        $view = new TelemetryPresentation(new \DateTimeZone('UTC'));
        TelemetryStore::health(['analysis_failed_at' => time() - 60, 'analysis_1' => ['at' => time() - 300]]);
        $failed = telemetryHealth($view, 1, $this->settings);

        TelemetryStore::health(['analysis_1' => ['at' => time()]]);
        $passed = telemetryHealth($view, 1, $this->settings);

        // The failure is one more line of the health panel, gone once a pass ran after it.
        $this->assertCount(count($passed) + 1, $failed);
    }

    public function testJournalUsesAccountFamilyDateAndIdCursor(): void
    {
        $now = 1704110400;
        $events = [];
        $total = TelemetryStore::JOURNAL_SIZE + 1;
        for ($i = 1; $i <= $total; $i++) {
            $events[] = $this->event(900001, $now, 'message.send', 900002, ['ref' => $i]);
        }
        $events[] = $this->event(900001, $now, 'login');
        $events[] = $this->event(900002, $now, 'message.send');
        $events[] = $this->event(900001, $now - 86400, 'message.send');
        $events[] = $this->event(900001, $now + 86400, 'message.send');
        $this->store->write($events);
        $zone = new \DateTimeZone('Europe/Paris');
        $view = new TelemetryPresentation($zone);
        $original = $_GET;
        try {
            $_GET = ['family' => 'social', 'from' => '2024-01-01', 'to' => '2024-01-01'];
            $first = telemetryAccount($this->store, $view, 1, 900001, $zone, $now)['journal'];
            $this->assertSame(range($total, 2), array_map('intval', array_column($first['rows'], 'ref')));
            $_GET['before_action'] = $first['next'];
            $last = telemetryAccount($this->store, $view, 1, 900001, $zone, $now)['journal'];
            $this->assertCount(1, $last['rows']);
            $this->assertSame(1, (int) $last['rows'][0]['ref']);
            $this->assertNull($last['next']);

            // Page loads only show when asked for.
            $this->store->write([$this->event(900001, $now, 'reload', 0, ['page' => 'overview'])]);
            $count = function (string $family) use ($view, $zone, $now): array {
                $_GET = ['family' => $family, 'from' => '2024-01-01T12:59', 'to' => '2024-01-01T13:00', 'before_action' => PHP_INT_MAX];
                $rows = telemetryAccount($this->store, $view, 1, 900001, $zone, $now)['journal']['rows'];
                return [$rows[0]['kind'], count(array_filter(array_column($rows, 'view')))];
            };
            $this->assertSame(['login', 0], $count(''));
            $this->assertSame(['reload', 1], $count(TelemetryStore::VIEWS));
            $this->assertSame(['reload', 1], $count(TelemetryStore::ALL));

            // The last minute is searched whole.
            $this->store->write([$this->event(900001, $now + 59, 'login'), $this->event(900001, $now + 60, 'login')]);
            $_GET = ['family' => 'login', 'from' => '2024-01-01T13:00', 'to' => '2024-01-01T13:00'];
            $minute = telemetryAccount($this->store, $view, 1, 900001, $zone, $now)['journal'];
            $this->assertSame([$now + 59, $now], array_map('intval', array_column($minute['rows'], 'at')));
        } finally {
            $_GET = $original;
        }
    }

    public function testJournalAndBudgetSettings(): void
    {
        $defaults = TelemetrySettings::defaults();
        foreach (['actions_days' => [1, 90], 'actions_keep' => [100, 50000], 'suspend_mb' => [200, 20000]] as $key => [$min, $max]) {
            foreach ([$min, $max] as $limit) {
                $this->assertSame($limit, TelemetrySettings::validate([$key => $limit] + $defaults)[$key]);
            }
            foreach ([$min - 1, $max + 1] as $invalid) {
                try {
                    TelemetrySettings::validate([$key => $invalid] + $defaults);
                    $this->fail($key);
                } catch (\InvalidArgumentException $expected) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testTopPlayersMatchesAccountTimeAcrossMidnightAndIncludesIdleDays(): void
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $now = strtotime('2026-03-29 12:00 UTC');
        $start = strtotime('2026-03-28 23:59 UTC');
        $events = [];
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            [$player] = $this->createPlayer(1, $i === 6 ? AUTH_MOD : AUTH_USR);
            $id = (int) $player['id'];
            $ids[] = $this->actors[] = $id;
            self::$db->update('UPDATE %%USERS%% SET register_time = :time WHERE id = :id;', [':time' => $now - 30 * 86400, ':id' => $id]);
            $events[] = $this->event($id, $start, 'login');
            $events[] = $this->event($id, $start + 30 * $i, 'message.send');
        }
        $this->store->write($events);
        $top = telemetryTopPlayers($this->store, 1, $now, 7);
        $this->assertSame(array_reverse(array_slice($ids, 1, 5)), array_column($top, 'id'));
        $average = fn(int $id, int $at): string => telemetryAccount($this->store, new TelemetryPresentation($zone), 1, $id, $zone, $at)
            ['players'][0]['activity']['average'];
        $this->assertSame(TelemetryPresentation::duration(30), $top[0]['average']);
        $this->assertSame($top[0]['average'], $average($ids[5], $now));

        // A day that has just started changes nothing: 22:05 and 00:05 give the same averages, over 7 days and over 24 h.
        $midnight = strtotime('2026-03-30 00:00 Europe/Paris');
        $this->store->write([$this->event($ids[1], $midnight - 7200, 'login')]);
        foreach ([1, 7] as $period) {
            $this->assertSame(telemetryTopPlayers($this->store, 1, $midnight - 6900, $period),
                telemetryTopPlayers($this->store, 1, $midnight + 300, $period));
        }
        $this->assertSame($average($ids[1], $midnight - 6900), $average($ids[1], $midnight + 300));

        // Registered a day and a half ago: 2 min over 1.5 days, and the first place follows.
        self::$db->update('UPDATE %%USERS%% SET register_time = :time WHERE id = :id;',
            [':time' => $now - 129600, ':id' => $ids[2]]);
        $top = telemetryTopPlayers($this->store, 1, $now, 7);
        $this->assertSame($ids[2], $top[0]['id']);
        $this->assertSame(TelemetryPresentation::duration(80), $top[0]['average']);
        $this->assertSame($top[0]['average'], $average($ids[2], $now));
    }

    /** Values as the browser sends them: percentages, not fractions. */
    private function formValues(array $changes): array
    {
        $values = [];
        foreach (telemetrySettingFields(TelemetrySettings::get(1)) as $fields) {
            foreach ($fields as $field) {
                $values[$field['key']] = $field['value'];
            }
        }

        return array_replace($values, $changes);
    }
}
