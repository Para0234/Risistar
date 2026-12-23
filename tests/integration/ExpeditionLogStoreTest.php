<?php

namespace Risistar\Tests\Integration;

use CleanerCronjob;
use ExpeditionConfig;
use ExpeditionLog;
use MissionCaseExpedition;

/**
 * A finished expedition writes its trip and its day for the Expéditions page, the goal waits for the
 * planned end of the hold, and the cleaner keeps each player's newest expedition reports.
 * Each test rolls back what it wrote.
 */
class ExpeditionLogStoreTest extends IntegrationTestCase
{
    private const CALM = [
        'black_hole_per_mille' => 0, 'incident_per_mille' => 0, 'pirate_per_mille' => 0,
        'minor_find_per_mille' => 0, 'flavour_per_mille' => 0,
        'find_ships_pct' => 0, 'find_resources_pct' => 0, 'big_find_pct' => 0, 'theft_chance_pct' => 0,
        'mines_per_mille' => 0, 'nebula_per_mille' => 0, 'current_pct' => 0, 'tow_pct' => 0, 'convoy_pct' => 0,
    ];

    private static array $player = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (self::$db === null) {
            return;
        }

        require_once self::rootPath() . 'includes/classes/class.BuildFunctions.php';
        require_once self::rootPath() . 'includes/classes/class.MissionFunctions.php';
        require_once self::rootPath() . 'includes/classes/missions/Mission.interface.php';
        require_once self::rootPath() . 'includes/classes/missions/MissionCaseExpedition.class.php';
        require_once self::rootPath() . 'includes/classes/ExpeditionConfig.class.php';
        require_once self::rootPath() . 'includes/classes/cronjob/CleanerCronjob.class.php';
        self::$player = self::$db->selectSingle(
            'SELECT u.id, p.galaxy, p.`system`, p.planet FROM %%USERS%% u JOIN %%PLANETS%% p ON p.id = u.id_planet WHERE u.universe = 1 ORDER BY u.id LIMIT 1;'
        );
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
        $GLOBALS['resource'] += [901 => 'metal', 902 => 'crystal', 903 => 'deuterium', 911 => 'energy', 921 => 'darkmatter'];
        ExpeditionConfig::clearCache();
        self::$db->beginTransaction();
        ExpeditionConfig::save(1, self::CALM);
    }

    protected function tearDown(): void
    {
        if (self::$db !== null && self::$db->inTransaction()) {
            self::$db->rollBack();
        }
        ExpeditionConfig::clearCache();
    }

    public function testAFinishedTripWritesItsRowItsDayAndLinksItsReport(): void
    {
        $fleetId = 990000000 + random_int(1, 999999);
        $mission = $this->stay($fleetId, [202 => 10], 2, 3 * 3600);

        $row = self::$db->selectSingle('SELECT * FROM %%EXPEDITION_LOG%% WHERE fleet_id = :id;', [':id' => $fleetId]);
        $this->assertNotEmpty($row);
        $this->assertSame('goal', $row['outcome']);
        $this->assertEquals($mission->_fleet['fleet_end_stay'], $row['ended_at']);
        $this->assertEquals(2, $row['hours_played']);
        $this->assertEquals(20000, $row['sent_metal']);
        $this->assertEquals(0, $row['net_metal']);
        $report = self::$db->selectSingle('SELECT message_type, message_owner FROM %%MESSAGES%% WHERE message_id = :id;', [':id' => $row['report_id']]);
        $this->assertEquals(15, $report['message_type']);
        $this->assertEquals(self::$player['id'], $report['message_owner']);

        $day = self::$db->selectSingle('SELECT * FROM %%EXPEDITION_DAILY%% WHERE owner = :owner AND day = :day;',
            [':owner' => self::$player['id'], ':day' => ExpeditionLog::day($row['ended_at'])]);
        $this->assertGreaterThanOrEqual(1, $day['trips']);
        $this->assertGreaterThanOrEqual(20000, $day['sent_metal']);
    }

    public function testTwoTripsTheSameDayAddUpInOneDayRow(): void
    {
        $before = ExpeditionLog::total(ExpeditionLog::days(self::$player['id']));
        $this->stay(990000000 + random_int(1, 499999), [202 => 10], 1, 2 * 3600);
        $this->stay(990500000 + random_int(1, 499999), [202 => 5], 1, 2 * 3600);
        $after = ExpeditionLog::total(ExpeditionLog::days(self::$player['id']));

        $this->assertSame($before['trips'] + 2, $after['trips']);
        $this->assertEquals($before['sent'][901] + 30000, $after['sent'][901]);
    }

    public function testShipsFoundAddUpPerShipForTheOwnerAndTheUniverse(): void
    {
        $owner = (int) self::$player['id'];
        $today = ExpeditionLog::day(TIMESTAMP);
        $before = ExpeditionLog::foundShips(1, $today, $owner);
        $all = ExpeditionLog::foundShips(1, $today);
        $yesterday = ExpeditionLog::day(TIMESTAMP - 86400);
        $since = ExpeditionLog::foundShips(1, $yesterday, $owner);
        $this->record($owner, ExpeditionLog::tripFigures([202 => 10], [202 => 13, 204 => 2], [], [], $GLOBALS['pricelist']));
        $this->record($owner, ExpeditionLog::tripFigures([202 => 10], [202 => 11], [], [], $GLOBALS['pricelist']));
        // A ship found yesterday is not in today's period.
        $this->record($owner, ExpeditionLog::tripFigures([202 => 10], [202 => 15], [], [], $GLOBALS['pricelist']), TIMESTAMP - 86400);

        $found = ExpeditionLog::foundShips(1, $today, $owner);
        $this->assertSame(($before[202] ?? 0) + 4, $found[202]);
        $this->assertSame(($before[204] ?? 0) + 2, $found[204]);
        $this->assertSame(($all[202] ?? 0) + 4, ExpeditionLog::foundShips(1, $today)[202]);
        $this->assertSame(($since[202] ?? 0) + 9, ExpeditionLog::foundShips(1, $yesterday, $owner)[202]);
    }

    public function testThePlayersTotalOfFoundShipsLeavesAdminsOut(): void
    {
        $owner = (int) self::$player['id'];
        $today = ExpeditionLog::day(TIMESTAMP);
        self::$db->update('UPDATE %%USERS%% SET authlevel = :admin WHERE id = :id;', [':admin' => AUTH_ADM, ':id' => $owner]);
        try {
            $all = ExpeditionLog::foundShips(1, $today);
            $players = ExpeditionLog::foundShips(1, $today, 0, true);
            $this->record($owner, ExpeditionLog::tripFigures([202 => 10], [202 => 13], [], [], $GLOBALS['pricelist']));

            $this->assertSame(($all[202] ?? 0) + 3, ExpeditionLog::foundShips(1, $today)[202]);
            $this->assertSame($players[202] ?? null, ExpeditionLog::foundShips(1, $today, 0, true)[202] ?? null);
        } finally {
            self::$db->update('UPDATE %%USERS%% SET authlevel = 0 WHERE id = :id;', [':id' => $owner]);
        }
    }

    private function record(int $owner, array $figures, int $endedAt = TIMESTAMP): void
    {
        ExpeditionLog::record(['owner' => $owner, 'universe' => 1, 'fleet_id' => 990000000 + random_int(1, 999999),
            'ended_at' => $endedAt, 'galaxy' => 1, 'system' => 1, 'hours' => 1, 'hours_played' => 1,
            'outcome' => 'goal', 'treasures_spotted' => 0, 'treasures_kept' => 0, 'report_id' => null], $figures);
    }

    public function testTheGoalWaitsForThePlannedEndOfTheHold(): void
    {
        // Both hours are played (each inside its hour, at most a minute before its end), the goal is not.
        $mission = $this->stay(990000000 + random_int(1, 999999), [202 => 10], 2, 2 * 3600 - 30);

        $state = json_decode($mission->_fleet['fleet_expedition_state'], true);
        $this->assertSame(2, $state['hour']);
        $this->assertEquals(FLEET_HOLD, $mission->_fleet['fleet_mess']);
        $this->assertEquals($mission->_fleet['fleet_end_stay'], $mission->eventTime);
    }

    public function testAFleetWipedByPiratesIsLoggedAsDestroyedWithEverythingLost(): void
    {
        // A single transporter cannot fit in the 10% escape allowance. Force overwhelming pirates.
        $fleetId = 991000001;
        $mission = $this->stay($fleetId, [202 => 1], 1, 0);
        $verdict = \Closure::bind(function () {
            $state = json_decode($this->_fleet['fleet_expedition_state'], true);
            $state['hour'] = 1;
            $verdict = $this->fight(1, [202 => 1], [255 => 100], 125);
            $this->endTrip($verdict, $state);
            return $verdict;
        }, $mission, MissionCaseExpedition::class)();
        $this->assertSame(\ExpeditionRules::VERDICT_DESTROYED, $verdict);
        $this->assertEquals(1, $mission->kill);
        $row = self::$db->selectSingle('SELECT * FROM %%EXPEDITION_LOG%% WHERE fleet_id = :id;', [':id' => $fleetId]);
        $this->assertSame('destroyed', $row['outcome']);
        $this->assertEquals(1, $row['ships_lost']);
        $this->assertEquals(2000, $row['lost_metal']);
        $this->assertEquals(-2000, $row['net_metal']);
        $this->assertNotEmpty($row['report_id']);
    }

    public function testARecalledTripIsCountedWithItsJournalAsReport(): void
    {
        $fleetId = 992000000 + random_int(1, 999999);
        $mission = $this->stay($fleetId, [202 => 10], 3, 3600);
        $fleet = $mission->_fleet;
        $this->assertEquals(FLEET_HOLD, $fleet['fleet_mess']);

        MissionCaseExpedition::recordRecall($fleet);

        $row = self::$db->selectSingle('SELECT * FROM %%EXPEDITION_LOG%% WHERE fleet_id = :id;', [':id' => $fleetId]);
        $this->assertSame('recalled', $row['outcome']);
        $this->assertEquals(1, $row['hours_played']);
        $this->assertEquals(0, $row['treasures_kept']);
        $report = self::$db->selectSingle('SELECT message_type, message_text FROM %%MESSAGES%% WHERE message_id = :id;', [':id' => $row['report_id']]);
        $this->assertEquals(15, $report['message_type']);
    }

    public function testARecallBeforeTheFirstHourCountsNothing(): void
    {
        $fleetId = 993000000 + random_int(1, 999999);
        $mission = $this->stay($fleetId, [202 => 10], 3, 30);

        MissionCaseExpedition::recordRecall($mission->_fleet);

        $this->assertEmpty(self::$db->selectSingle('SELECT id FROM %%EXPEDITION_LOG%% WHERE fleet_id = :id;', [':id' => $fleetId]));
    }

    public function testTheCleanerKeepsEachPlayersNewestExpeditionReports(): void
    {
        $owner = self::$player['id'];
        $old = TIMESTAMP - 30 * 86400;
        for ($i = 0; $i < CleanerCronjob::EXPEDITION_REPORTS_KEPT + 3; $i++) {
            \PlayerUtil::sendMessage($owner, 0, 'test', 15, 'test', 'old report ' . $i, $old + $i, null, 0, 1);
        }
        $newestOld = self::$db->select('SELECT message_id FROM %%MESSAGES%% WHERE message_owner = :owner AND message_type = 15
            ORDER BY message_id DESC LIMIT ' . CleanerCronjob::EXPEDITION_REPORTS_KEPT . ';', [':owner' => $owner]);
        $rules = CleanerCronjob::purgeRules(TIMESTAMP, 7, 7, 7);
        $rule = $rules['expedition_reports'];

        // The general purge of old messages runs first and leaves them to their rule.
        self::$db->delete($rules['old_messages']['sql'], $rules['old_messages']['params']);
        self::$db->delete($rule['sql'], $rule['params']);

        $left = self::$db->select('SELECT message_id FROM %%MESSAGES%% WHERE message_owner = :owner AND message_type = 15
            ORDER BY message_id DESC;', [':owner' => $owner]);
        $this->assertSame(array_column($newestOld, 'message_id'), array_column($left, 'message_id'));

        // Recent reports stay, however many there are.
        for ($i = 0; $i < CleanerCronjob::EXPEDITION_REPORTS_KEPT + 3; $i++) {
            \PlayerUtil::sendMessage($owner, 0, 'test', 15, 'test', 'recent ' . $i, TIMESTAMP - 86400, null, 0, 1);
        }
        $count = "SELECT COUNT(*) AS n FROM %%MESSAGES%% WHERE message_owner = :owner AND message_type = 15 AND message_text LIKE 'recent %';";
        $before = self::$db->selectSingle($count, [':owner' => $owner], 'n');
        self::$db->delete($rule['sql'], $rule['params']);
        $this->assertSame($before, self::$db->selectSingle($count, [':owner' => $owner], 'n'));
    }

    private function stay(int $fleetId, array $ships, int $hours, int $elapsed): MissionCaseExpedition
    {
        $fleetArray = '';
        foreach ($ships as $shipId => $amount) {
            $fleetArray .= $shipId . ',' . $amount . ';';
        }
        $span = (int) round(3600 / \Config::get(1)->halt_speed);
        $start = TIMESTAMP - (int) round($elapsed * $span / 3600);
        $mission = new MissionCaseExpedition([
            'fleet_id' => $fleetId,
            'fleet_owner' => self::$player['id'],
            'fleet_universe' => 1,
            'fleet_mission' => 15,
            'fleet_mess' => FLEET_HOLD,
            'fleet_array' => $fleetArray,
            'fleet_amount' => array_sum($ships),
            'fleet_start_id' => 0,
            'fleet_start_galaxy' => self::$player['galaxy'],
            'fleet_start_system' => self::$player['system'],
            'fleet_start_planet' => self::$player['planet'],
            'fleet_start_type' => 1,
            'fleet_end_id' => 0,
            'fleet_end_galaxy' => self::$player['galaxy'],
            'fleet_end_system' => self::$player['system'],
            'fleet_end_planet' => 16,
            'fleet_end_type' => 1,
            'fleet_start_time' => $start,
            'fleet_end_stay' => $start + $hours * $span,
            'fleet_end_time' => $start + $hours * $span + 3600,
            'fleet_resource_metal' => 0,
            'fleet_resource_crystal' => 0,
            'fleet_resource_deuterium' => 0,
            'fleet_resource_darkmatter' => 0,
        ]);
        $mission->EndStayEvent();

        return $mission;
    }
}
