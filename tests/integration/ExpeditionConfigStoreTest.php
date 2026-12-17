<?php

namespace Risistar\Tests\Integration;

use ExpeditionConfig;
use ExpeditionRules;
use FleetFunctions;
use MissionCaseExpedition;

/**
 * ExpeditionConfig against the database: the upgrade, save / load / reset, and the mission and
 * fleet pages reading the admin settings at once. Each test rolls back what it wrote.
 */
class ExpeditionConfigStoreTest extends IntegrationTestCase
{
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
    }

    protected function tearDown(): void
    {
        if (self::$db !== null && self::$db->inTransaction()) {
            self::$db->rollBack();
        }
        ExpeditionConfig::clearCache();
    }

    public function testNoRowGivesTheDefaults(): void
    {
        self::$db->delete('DELETE FROM %%EXPEDITION_CONFIG%% WHERE universe = :universe;', [':universe' => 1]);

        $this->assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::load(1));
    }

    public function testSaveStoresSanitizedSettingsAndLoadReadsThemBack(): void
    {
        $saved = ExpeditionConfig::save(1, ['max_hold_hours' => '9', 'pirate_per_mille' => 2000, 'ransom_pct' => '35']);

        $this->assertSame(9, $saved['max_hold_hours']);
        // Clamped, so the hourly odds still fit in 1,000.
        $this->assertLessThanOrEqual(1000, $saved['black_hole_per_mille'] + $saved['incident_per_mille'] + $saved['pirate_per_mille']
            + $saved['minor_find_per_mille'] + $saved['flavour_per_mille']);
        $this->assertGreaterThan(0, $saved['pirate_per_mille']);
        $this->assertSame(35, $saved['ransom_pct']);

        ExpeditionConfig::clearCache();
        $this->assertSame($saved, ExpeditionConfig::load(1));
        $this->assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::load(2), 'other universes keep the defaults');

        $row = self::$db->selectSingle('SELECT settings, updated_at FROM %%EXPEDITION_CONFIG%% WHERE universe = 1;');
        $this->assertSame($saved, ExpeditionConfig::sanitize(json_decode($row['settings'], true)));
        $this->assertGreaterThan(0, (int) $row['updated_at']);

        // Saving again updates the same row.
        ExpeditionConfig::save(1, ['max_hold_hours' => 4]);
        ExpeditionConfig::clearCache();
        $this->assertSame(4, ExpeditionConfig::load(1)['max_hold_hours']);
        $this->assertSame(1, (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%EXPEDITION_CONFIG%% WHERE universe = 1;', [], 'n'));
    }

    public function testResetDropsTheRow(): void
    {
        ExpeditionConfig::save(1, ['max_hold_hours' => 12]);

        $this->assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::reset(1));
        $this->assertSame(0, (int) self::$db->selectSingle('SELECT COUNT(*) AS n FROM %%EXPEDITION_CONFIG%% WHERE universe = 1;', [], 'n'));
        ExpeditionConfig::clearCache();
        $this->assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::load(1));
    }

    public function testBrokenOrHandEditedRowsAreSanitized(): void
    {
        self::$db->replace(
            'REPLACE INTO %%EXPEDITION_CONFIG%% (universe, settings, updated_at) VALUES (1, :settings, 0);',
            [':settings' => 'not json']
        );
        $this->assertSame(ExpeditionConfig::defaults(), ExpeditionConfig::load(1));

        ExpeditionConfig::clearCache();
        self::$db->replace(
            'REPLACE INTO %%EXPEDITION_CONFIG%% (universe, settings, updated_at) VALUES (1, :settings, 0);',
            [':settings' => json_encode(['find_ships_pct' => 90, 'find_resources_pct' => 90, 'max_hold_hours' => -3])]
        );
        $settings = ExpeditionConfig::load(1);
        $this->assertSame(90, $settings['find_ships_pct']);
        $this->assertSame(10, $settings['find_resources_pct']);
        $this->assertSame(1, $settings['max_hold_hours']);
    }

    public function testFleetPagesOfferTheConfiguredHold(): void
    {
        $user = ['universe' => 1, $GLOBALS['resource'][140] => 4];
        $this->assertSame(6, FleetFunctions::getExpeditionMaxHoldHours($user), 'radar 4 holds 2 h + 4 h');

        ExpeditionConfig::save(1, ['max_hold_hours' => 3]);
        ExpeditionConfig::clearCache();
        $this->assertSame(3, FleetFunctions::getExpeditionMaxHoldHours($user));

        ExpeditionConfig::save(1, ['max_hold_hours' => 10]);
        ExpeditionConfig::clearCache();
        $user[$GLOBALS['resource'][140]] = 2;
        $this->assertSame(4, FleetFunctions::getExpeditionMaxHoldHours($user), 'the radar level still limits the hold');
    }

    public function testTheMissionPlaysWithTheStoredSettings(): void
    {
        // A sure black hole: every trip is lost in its first hour.
        ExpeditionConfig::save(1, ['black_hole_per_mille' => 1000]);
        ExpeditionConfig::clearCache();
        for ($try = 0; $try < 5; $try++) {
            $this->assertEquals(1, $this->runStay([203 => 1000], 3)->kill);
        }

        // Nothing ever happens and nothing is ever found: the fleet comes back as it left.
        ExpeditionConfig::save(1, [
            'black_hole_per_mille' => 0, 'incident_per_mille' => 0, 'pirate_per_mille' => 0,
            'minor_find_per_mille' => 0, 'flavour_per_mille' => 0, 'mines_per_mille' => 0, 'nebula_per_mille' => 0,
            'current_pct' => 0, 'tow_pct' => 0, 'convoy_pct' => 0,
            'find_ships_pct' => 0, 'find_resources_pct' => 0, 'big_find_pct' => 0, 'theft_chance_pct' => 0,
        ]);
        ExpeditionConfig::clearCache();
        for ($try = 0; $try < 5; $try++) {
            $mission = $this->runStay([203 => 1000], 3);
            $this->assertNotEquals(1, $mission->kill);
            $this->assertSame([203 => 1000], array_map('intval', FleetFunctions::unserialize($mission->_fleet['fleet_array'])));
            $this->assertEquals(0, $mission->_fleet['fleet_resource_metal'] + $mission->_fleet['fleet_resource_crystal'] + $mission->_fleet['fleet_resource_deuterium']);
        }
    }

    public function testFightFlagSurvivesBetweenHourlyTicks(): void
    {
        ExpeditionConfig::save(1, array_fill_keys(ExpeditionConfig::EVENTS, 0));
        $mission = $this->runStay([207 => 1000], 3, 1);
        $fleet = $mission->_fleet;
        $state = json_decode($fleet['fleet_expedition_state'], true);
        self::assertSame(1, $state['hour']);
        self::assertFalse($state['hadFight']);

        // Resume a won fight. testIncidentRiskIsPerTripAndOnlyCombatRaisesIt checks the flag at the fight.
        $state['hadFight'] = true;
        $fleet['fleet_expedition_state'] = json_encode($state);
        $tick = $mission->eventTime - TIMESTAMP;
        foreach (['fleet_start_time', 'fleet_end_stay', 'fleet_end_time'] as $key) {
            $fleet[$key] -= $tick;
        }
        $next = new MissionCaseExpedition($fleet);
        $next->EndStayEvent();
        $state = json_decode($next->_fleet['fleet_expedition_state'], true);
        self::assertSame(2, $state['hour']);
        self::assertTrue($state['hadFight']);
    }

    public function testWipedTransportersReturnWithTheCappedEscapeFleetAndDebris(): void
    {
        global $pricelist;
        ExpeditionConfig::save(1, array_fill_keys(ExpeditionConfig::EVENTS, 0));
        $engaged = [203 => 100];
        $mission = $this->runStay($engaged, 2, 0);
        $verdict = \Closure::bind(function () use ($engaged) {
            return $this->fight(1, $engaged, [255 => 100], 125);
        }, $mission, MissionCaseExpedition::class)();
        self::assertSame(ExpeditionRules::VERDICT_HOME, $verdict);
        self::assertNotEquals(1, $mission->kill);
        $returned = FleetFunctions::unserialize($mission->_fleet['fleet_array']);
        self::assertEquals(ExpeditionRules::escapeFleet($engaged, [], $pricelist), $returned);
        $load = $mission->_fleet['fleet_resource_metal'] + $mission->_fleet['fleet_resource_crystal'];
        self::assertGreaterThan(0, $load);
        self::assertLessThanOrEqual(ExpeditionRules::cargoCapacity($returned, $pricelist, []), $load);
    }

    private function runStay(array $ships, int $hours, ?int $elapsed = null): MissionCaseExpedition
    {
        $fleetArray = '';
        foreach ($ships as $shipId => $amount) {
            $fleetArray .= $shipId . ',' . $amount . ';';
        }
        $stay = (int) round($hours * 3600 / \Config::get(1)->halt_speed);
        $start = TIMESTAMP - (int) round($stay * ($elapsed ?? $hours) / $hours);
        $mission = new MissionCaseExpedition([
            'fleet_id' => 999999999,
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
            'fleet_end_stay' => $start + $stay,
            'fleet_end_time' => $start + $stay + 3600,
            'fleet_resource_metal' => 0,
            'fleet_resource_crystal' => 0,
            'fleet_resource_deuterium' => 0,
            'fleet_resource_darkmatter' => 0,
        ]);
        $mission->EndStayEvent();

        return $mission;
    }
}
